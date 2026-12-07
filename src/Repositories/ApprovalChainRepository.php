<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Data access for the multi-step approval chain: level config + the request's
 * approval state + the per-level action history.
 */
class ApprovalChainRepository
{
    /** @return array<int,array> active levels, ordered */
    public function levels(): array
    {
        return Database::query(
            "SELECT * FROM approval_levels WHERE is_active = 1 ORDER BY level"
        );
    }

    public function levelByNumber(int $level): ?array
    {
        return Database::queryOne(
            "SELECT * FROM approval_levels WHERE level = ? AND is_active = 1",
            [$level]
        );
    }

    public function maxLevel(): int
    {
        $row = Database::queryOne("SELECT MAX(level) AS m FROM approval_levels WHERE is_active = 1");
        return (int) ($row['m'] ?? 0);
    }

    /** Lowest active level number (submission starts here). */
    public function minLevel(): int
    {
        $row = Database::queryOne("SELECT MIN(level) AS m FROM approval_levels WHERE is_active = 1");
        return (int) ($row['m'] ?? 0);
    }

    /**
     * Next active level strictly above the given one, or null when the chain
     * has no further step (inactive levels are gaps, not steps) (M3).
     */
    public function nextLevelAfter(int $level): ?int
    {
        $row = Database::queryOne(
            "SELECT MIN(level) AS m FROM approval_levels WHERE is_active = 1 AND level > ?",
            [$level]
        );
        return $row !== null && $row['m'] !== null ? (int) $row['m'] : null;
    }

    /**
     * Active grants carrying a level's role code, with scope info, so the
     * caller can apply AccessScopeResolver's subtree rule (M3).
     *
     * @return array<int,array{user_id:int,scope_type:string,scope_ref_id:?int}>
     */
    public function grantsForRoleCode(string $roleCode): array
    {
        $rows = Database::query(
            "SELECT g.user_id, g.scope_type, g.scope_ref_id
             FROM user_access_grants g
             JOIN roles r ON r.id = g.role_id
             WHERE g.is_active = 1 AND r.is_active = 1 AND r.code = ?
             ORDER BY g.user_id",
            [$roleCode]
        );

        return array_map(static fn (array $r): array => [
            'user_id' => (int) $r['user_id'],
            'scope_type' => (string) ($r['scope_type'] ?? ''),
            'scope_ref_id' => $r['scope_ref_id'] !== null ? (int) $r['scope_ref_id'] : null,
        ], $rows);
    }

    public function findRequest(int $id): ?array
    {
        return Database::queryOne("SELECT * FROM budget_requests WHERE id = ?", [$id]);
    }

    public function updateRequestAtLevel(int $id, int $expectedLevel, array $data): bool
    {
        $allowed = ['request_status', 'current_level', 'approved_at', 'rejected_at', 'rejected_reason'];
        $clean = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $clean[$f] = $data[$f];
            }
        }
        if ($clean === []) {
            return false;
        }
        // rowCount() counts CHANGED rows on MySQL, MATCHED rows on SQLite.
        return Database::update(
            'budget_requests',
            $clean,
            'id = ? AND current_level = ?',
            [$id, $expectedLevel]
        ) > 0;
    }

    public function recordAction(array $data): int
    {
        return Database::insert('budget_request_approvals', $data);
    }

    /** @return array<int,array> action history (with level) */
    public function historyFor(int $requestId): array
    {
        return Database::query(
            "SELECT * FROM budget_request_approvals WHERE budget_request_id = ? ORDER BY id",
            [$requestId]
        );
    }
}
