<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class UserRepository
{
    public function findAll(int $limit = 100, int $offset = 0): array
    {
        return Database::query(
            "SELECT id, email, name, role, is_active, department, created_at, updated_at, last_login_at
             FROM users ORDER BY id LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
    }

    public function count(): int
    {
        $result = Database::query("SELECT COUNT(*) as total FROM users");
        return (int) ($result[0]['total'] ?? 0);
    }

    public function findAllNonAdmin(int $limit = 100, int $offset = 0): array
    {
        return Database::query(
            "SELECT id, email, name, role, is_active, department, created_at, updated_at, last_login_at
             FROM users WHERE role != 'admin' ORDER BY id LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
    }

    public function countNonAdmin(): int
    {
        $result = Database::query("SELECT COUNT(*) as total FROM users WHERE role != 'admin'");
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * List non-admin users within the given organization subtree (plus the actor).
     * Users holding grants outside $orgIds are excluded so one org_admin cannot
     * view or tamper with multi-org / global users.
     *
     * @param array<int,int> $orgIds
     */
    public function findAllForScope(array $orgIds, int $actorId, int $limit = 100, int $offset = 0): array
    {
        [$whereSql, $params] = $this->scopeWhere($orgIds, $actorId);
        $params[] = $limit;
        $params[] = $offset;
        return Database::query(
            "SELECT u.id, u.email, u.name, u.role, u.is_active, u.department, u.created_at, u.updated_at, u.last_login_at
             FROM users u
             WHERE {$whereSql}
             ORDER BY u.id LIMIT ? OFFSET ?",
            $params
        );
    }

    /** @param array<int,int> $orgIds */
    public function countForScope(array $orgIds, int $actorId): int
    {
        [$whereSql, $params] = $this->scopeWhere($orgIds, $actorId);
        $result = Database::query("SELECT COUNT(*) as total FROM users u WHERE {$whereSql}", $params);
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * @param array<int,int> $orgIds
     * @return array{0:string,1:array<int,int>}
     */
    private function scopeWhere(array $orgIds, int $actorId): array
    {
        $orgIds = array_values(array_unique(array_map('intval', $orgIds)));
        if ($orgIds === []) {
            return ["u.role != 'admin' AND u.id = ?", [$actorId]];
        }

        $placeholders = implode(',', array_fill(0, count($orgIds), '?'));
        $sql = "u.role != 'admin' AND (
            u.id = ?
            OR (
                EXISTS (
                    SELECT 1 FROM user_access_grants g
                    WHERE g.user_id = u.id AND g.scope_type = 'organization' AND g.scope_ref_id IN ({$placeholders})
                )
                AND NOT EXISTS (
                    SELECT 1 FROM user_access_grants g2
                    WHERE g2.user_id = u.id AND (g2.scope_type != 'organization' OR g2.scope_ref_id IS NULL OR g2.scope_ref_id NOT IN ({$placeholders}))
                )
            )
        )";
        return [$sql, array_merge([$actorId], $orgIds, $orgIds)];
    }

    public function findById(int $id): ?array
    {
        $row = Database::queryOne("SELECT * FROM users WHERE id = ?", [$id]);
        if ($row !== null) {
            unset($row['password']);
        }
        return $row;
    }

    public function findByEmail(string $email): ?array
    {
        return Database::queryOne(
            "SELECT id, email, name, role, is_active, department, created_at, updated_at, last_login_at FROM users WHERE email = ?",
            [$email]
        );
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $result = Database::queryOne("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $excludeId]);
        } else {
            $result = Database::queryOne("SELECT id FROM users WHERE email = ?", [$email]);
        }
        return $result !== null;
    }

    public function insert(array $data): int
    {
        return Database::insert('users', $data);
    }

    public function update(int $id, array $data): bool
    {
        $allowed = ['email', 'password', 'name', 'role', 'is_active', 'department'];
        $updateData = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        if (empty($updateData)) {
            return false;
        }
        return Database::update('users', $updateData, 'id = ?', [$id]) > 0;
    }

    public function delete(int $id): bool
    {
        return Database::delete('users', 'id = ?', [$id]) > 0;
    }
}
