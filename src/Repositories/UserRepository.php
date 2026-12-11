<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class UserRepository
{
    private const SAFE_COLUMNS = 'id, email, name, role, is_active, department, created_at, updated_at, last_login_at';

    public function findAll(int $limit = 100, int $offset = 0): array
    {
        return Database::query(
            "SELECT " . self::SAFE_COLUMNS . " FROM users ORDER BY id LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
    }

    public function count(): int
    {
        $result = Database::query("SELECT COUNT(*) as total FROM users");
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * Non-admin users the actor can manage. $orgIds is the actor's user.manage
     * organization subtree, or null for an all-organization reach. A user is
     * listed only when every active grant sits inside $orgIds and no active grant
     * carries a system role or a permission outside $actorPerms. Each permission
     * maps to its own organization reach, with null representing all organizations.
     *
     * @param array<int,int>|null $orgIds
     * @param array<string,array<int,int>|null> $actorPerms
     */
    public function findManageable(?array $orgIds, int $actorId, array $actorPerms, int $limit = 100, int $offset = 0): array
    {
        [$whereSql, $params] = $this->manageableWhere($orgIds, $actorId, $actorPerms);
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

    /**
     * @param array<int,int>|null $orgIds
     * @param array<string,array<int,int>|null> $actorPerms
     */
    public function countManageable(?array $orgIds, int $actorId, array $actorPerms): int
    {
        [$whereSql, $params] = $this->manageableWhere($orgIds, $actorId, $actorPerms);
        $result = Database::query("SELECT COUNT(*) as total FROM users u WHERE {$whereSql}", $params);
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * @param array<int,int>|null $orgIds
     * @param array<string,array<int,int>|null> $actorPerms
     * @return array{0:string,1:array<int,int|string>}
     */
    private function manageableWhere(?array $orgIds, int $actorId, array $actorPerms): array
    {
        $allowedPermissions = [];
        $permissionParams = [];
        foreach ($actorPerms as $permission => $permissionOrgs) {
            if ($permissionOrgs === null) {
                $allowedPermissions[] = "(p4.code = ? AND g4.scope_type IN ('all', 'organization'))";
                $permissionParams[] = $permission;
            } elseif ($permissionOrgs !== []) {
                $permissionOrgs = array_values(array_unique(array_map('intval', $permissionOrgs)));
                $placeholders = implode(',', array_fill(0, count($permissionOrgs), '?'));
                $allowedPermissions[] = "(p4.code = ? AND g4.scope_type = 'organization' AND g4.scope_ref_id IN ({$placeholders}))";
                $permissionParams[] = $permission;
                array_push($permissionParams, ...$permissionOrgs);
            }
        }
        $outsidePerm = $allowedPermissions === [] ? '1 = 1' : 'NOT COALESCE((' . implode(' OR ', $allowedPermissions) . '), 0)';

        $guards = "NOT EXISTS (
                    SELECT 1 FROM user_access_grants g3
                    JOIN roles r3 ON r3.id = g3.role_id AND r3.is_active = 1
                    WHERE g3.user_id = u.id AND g3.is_active = 1 AND r3.is_system = 1
                )
                AND NOT EXISTS (
                    SELECT 1 FROM user_access_grants g4
                    JOIN roles r4 ON r4.id = g4.role_id AND r4.is_active = 1
                    JOIN role_permissions rp4 ON rp4.role_id = r4.id
                    JOIN permissions p4 ON p4.id = rp4.permission_id
                    WHERE g4.user_id = u.id AND g4.is_active = 1 AND {$outsidePerm}
                )";

        if ($orgIds === null) {
            return [
                "u.role != 'admin' AND (u.id = ? OR (
                    NOT EXISTS (
                        SELECT 1 FROM user_access_grants g2
                        JOIN roles r2 ON r2.id = g2.role_id AND r2.is_active = 1
                        WHERE g2.user_id = u.id AND g2.is_active = 1
                          AND g2.scope_type NOT IN ('organization', 'all')
                    ) AND {$guards}))",
                array_merge([$actorId], $permissionParams),
            ];
        }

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
                    JOIN roles r ON r.id = g.role_id AND r.is_active = 1
                    WHERE g.user_id = u.id AND g.is_active = 1
                      AND g.scope_type = 'organization' AND g.scope_ref_id IN ({$placeholders})
                )
                AND NOT EXISTS (
                    SELECT 1 FROM user_access_grants g2
                    JOIN roles r2 ON r2.id = g2.role_id AND r2.is_active = 1
                    WHERE g2.user_id = u.id AND g2.is_active = 1
                      AND (g2.scope_type != 'organization' OR g2.scope_ref_id IS NULL OR g2.scope_ref_id NOT IN ({$placeholders}))
                )
                AND {$guards}
            )
        )";
        return [$sql, array_merge([$actorId], $orgIds, $orgIds, $permissionParams)];
    }

    public function findById(int $id): ?array
    {
        return Database::queryOne("SELECT " . self::SAFE_COLUMNS . " FROM users WHERE id = ?", [$id]);
    }

    public function findByEmail(string $email): ?array
    {
        return Database::queryOne(
            "SELECT " . self::SAFE_COLUMNS . " FROM users WHERE email = ?",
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
            return $this->findById($id) !== null;
        }
        $affected = Database::update('users', $updateData, 'id = ?', [$id]);
        return $affected > 0 || $this->findById($id) !== null;
    }

    public function delete(int $id): bool
    {
        return Database::delete('users', 'id = ?', [$id]) > 0;
    }
}
