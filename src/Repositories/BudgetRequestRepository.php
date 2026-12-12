<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class BudgetRequestRepository
{
    public function findAll(array $filters, int $limit, int $offset): array
    {
        $sql = "SELECT br.*, u.name as created_by_name, o.name_th as org_name
                FROM budget_requests br
                LEFT JOIN users u ON br.created_by = u.id
                LEFT JOIN organizations o ON br.org_id = o.id
                WHERE 1=1";

        $params = $this->applyFilters($sql, $filters);

        $sql .= " ORDER BY br.created_at DESC, br.id DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        return Database::query($sql, $params);
    }

    public function count(array $filters): int
    {
        $sql = "SELECT COUNT(*) as total FROM budget_requests br WHERE 1=1";
        $params = $this->applyFilters($sql, $filters);

        $result = Database::query($sql, $params);
        return (int) ($result[0]['total'] ?? 0);
    }

    public function findById(int $id): ?array
    {
        $sql = "SELECT br.*, u.name as created_by_name, o.name_th as org_name
                FROM budget_requests br
                LEFT JOIN users u ON br.created_by = u.id
                LEFT JOIN organizations o ON br.org_id = o.id
                WHERE br.id = ?";

        $result = Database::query($sql, [$id]);
        return $result[0] ?? null;
    }

    public function insert(array $data): int
    {
        return Database::insert('budget_requests', $data);
    }

    public function update(int $id, array $data): bool
    {
        $allowed = ['fiscal_year', 'request_title', 'request_status', 'total_amount',
            'submitted_at', 'approved_at', 'rejected_at', 'rejected_reason', 'org_id',
            'revision', 'idempotency_key', 'content_hash'];

        $updateData = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (empty($updateData)) {
            return false;
        }

        return Database::update('budget_requests', $updateData, 'id = ?', [$id]) > 0;
    }

    public function delete(int $id): bool
    {
        return Database::delete('budget_requests', 'id = ?', [$id]) > 0;
    }

    /**
     * Atomic status transition: UPDATE only if current status matches expected.
     * Returns true if exactly 1 row was affected (transition succeeded).
     */
    public function updateWhereStatus(int $id, string $expectedStatus, array $data): bool
    {
        $allowed = ['request_status', 'total_amount', 'submitted_at', 'approved_at',
            'rejected_at', 'rejected_reason', 'current_level', 'request_title',
            'fiscal_year', 'org_id', 'revision', 'idempotency_key', 'content_hash'];

        $updateData = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (empty($updateData)) {
            return false;
        }

        // Lock the row so a concurrent transition cannot slip between the
        // status check and the UPDATE (TOCTOU). Callers always run inside a
        // transaction; SQLite (tests) has no FOR UPDATE and serialises writes
        // itself.
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $matches = Database::queryOne(
            'SELECT id FROM budget_requests WHERE id = ? AND request_status = ?' . $lock,
            [$id, $expectedStatus]
        );
        if ($matches === null) {
            return false;
        }

        Database::update(
            'budget_requests',
            $updateData,
            'id = ? AND request_status = ?',
            [$id, $expectedStatus],
        );

        // MySQL reports changed rows by default, so rowCount() would be 0 for
        // an update whose values already matched. The row is locked and still
        // matched the expected status, so the transition succeeded.
        return true;
    }

    /**
     * Optimistic-lock header+items save (PR-09 P1): bump revision and apply
     * $data only when the stored revision still matches $expectedRevision.
     * Returns false when another tab saved first (stale revision -> 409).
     * Mirrors DisbursementRecordRepository::markSaved().
     *
     * @param array<string,mixed> $data
     */
    public function updateWhereRevision(int $id, string $expectedStatus, int $expectedRevision, array $data): bool
    {
        $allowed = ['request_status', 'total_amount', 'submitted_at', 'approved_at',
            'rejected_at', 'rejected_reason', 'current_level', 'request_title',
            'fiscal_year', 'org_id', 'revision', 'idempotency_key', 'content_hash'];

        $updateData = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        // Revision always advances by exactly one from the expected value.
        $updateData['revision'] = $expectedRevision + 1;

        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $matches = Database::queryOne(
            'SELECT id FROM budget_requests WHERE id = ? AND request_status = ? AND revision = ?' . $lock,
            [$id, $expectedStatus, $expectedRevision]
        );
        if ($matches === null) {
            return false;
        }

        Database::update(
            'budget_requests',
            $updateData,
            'id = ? AND request_status = ? AND revision = ?',
            [$id, $expectedStatus, $expectedRevision],
        );

        return true;
    }

    /**
     * Same (created_by, idempotency_key) replay lookup (PR-09 P1).
     * Returns the stored row (id + content_hash) or null.
     */
    public function findByIdempotencyKey(int $userId, string $key): ?array
    {
        return Database::queryOne(
            'SELECT id, content_hash FROM budget_requests WHERE created_by = ? AND idempotency_key = ?',
            [$userId, $key]
        );
    }

    /** Atomic delete: only when the request still has the expected status. */
    public function deleteWhereStatus(int $id, string $expectedStatus): bool
    {
        return Database::delete(
            'budget_requests',
            'id = ? AND request_status = ?',
            [$id, $expectedStatus],
        ) > 0;
    }

    /**
     * @param-out string $sql
     */
    private function applyFilters(string &$sql, array $filters): array
    {
        $params = [];

        if (isset($filters['fiscal_year'])) {
            $sql .= " AND br.fiscal_year = ?";
            $params[] = $filters['fiscal_year'];
        }

        if (isset($filters['status'])) {
            $sql .= " AND br.request_status = ?";
            $params[] = $filters['status'];
        }

        if (isset($filters['created_by'])) {
            $sql .= " AND br.created_by = ?";
            $params[] = $filters['created_by'];
        }

        // RBAC additive scope: a request is visible if the viewer created it OR
        // it belongs to an organization within the viewer's granted subtree.
        if (isset($filters['owner_or_orgs'])) {
            $orgIds = array_values($filters['owner_or_orgs']['org_ids']);
            $placeholders = implode(',', array_fill(0, count($orgIds), '?'));
            $sql .= " AND (br.created_by = ? OR br.org_id IN ($placeholders))";
            $params[] = $filters['owner_or_orgs']['user_id'];
            foreach ($orgIds as $orgId) {
                $params[] = $orgId;
            }
        }

        if (!empty($filters['search'])) {
            $sql .= " AND br.request_title LIKE ?";
            $params[] = "%" . $filters['search'] . "%";
        }

        if (isset($filters['date_from'])) {
            $sql .= " AND br.created_at >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }

        if (isset($filters['date_to'])) {
            $sql .= " AND br.created_at <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        return $params;
    }
}
