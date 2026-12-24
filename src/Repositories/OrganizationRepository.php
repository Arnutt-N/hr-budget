<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class OrganizationRepository
{
    /** @param list<string> $orgTypes */
    public function findAll(int $limit = 100, int $offset = 0, array $orgTypes = []): array
    {
        [$where, $params] = $this->whereClause($orgTypes);
        return Database::query(
            "SELECT * FROM organizations {$where} ORDER BY level, sort_order, id LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );
    }

    /**
     * @param array<int,int> $ids
     * @param list<string> $orgTypes
     * @return array<int,array<string,mixed>>
     */
    public function findByIds(array $ids, int $limit = 100, int $offset = 0, array $orgTypes = []): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        [$where, $params] = $this->whereClause($orgTypes, $ids);
        return Database::query(
            "SELECT * FROM organizations {$where} ORDER BY level, sort_order, id LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );
    }

    /**
     * @param list<string> $orgTypes
     * @param list<int>|null $ids
     */
    public function count(array $orgTypes = [], ?array $ids = null): int
    {
        if ($ids !== null) {
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if ($ids === []) {
                return 0;
            }
        }
        [$where, $params] = $this->whereClause($orgTypes, $ids);
        $result = Database::query("SELECT COUNT(*) as total FROM organizations {$where}", $params);
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * @param list<string> $orgTypes
     * @param list<int>|null $ids
     * @return array{0: string, 1: list<mixed>}
     */
    private function whereClause(array $orgTypes, ?array $ids = null): array
    {
        $clauses = [];
        $params = [];
        if ($ids !== null) {
            $clauses[] = 'id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = $ids;
        }
        if ($orgTypes !== []) {
            $clauses[] = 'org_type IN (' . implode(',', array_fill(0, count($orgTypes), '?')) . ')';
            $params = [...$params, ...array_values($orgTypes)];
        }
        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses), $params];
    }

    public function findById(int $id): ?array
    {
        return Database::queryOne("SELECT * FROM organizations WHERE id = ?", [$id]);
    }

    public function findByCode(string $code): ?array
    {
        return Database::queryOne("SELECT * FROM organizations WHERE code = ?", [$code]);
    }

    /** Flat list for dropdowns */
    public function getForSelect(): array
    {
        return Database::query(
            "SELECT id, code, name_th, abbreviation, org_type, parent_id, level
             FROM organizations WHERE is_active = 1 ORDER BY level, sort_order, id"
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function findByParentId(int $parentId): array
    {
        return Database::query(
            "SELECT * FROM organizations WHERE parent_id = ?",
            [$parentId]
        );
    }

    /**
     * Whether any record outside the tree points at this organization. Several
     * of these foreign keys are ON DELETE SET NULL or CASCADE, so MySQL alone
     * would silently detach or drop budget data instead of refusing the delete.
     */
    public function isReferenced(int $id): bool
    {
        $foreignKeys = Database::query(
            "SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'organizations'
               AND TABLE_NAME <> 'organizations'"
        );
        // Organization ids stored without a foreign key.
        $checks = [
            'SELECT 1 FROM budget_line_items WHERE ? IN (ministry_id, department_id, division_id, section_id) LIMIT 1',
            "SELECT 1 FROM user_access_grants WHERE scope_type = 'organization' AND scope_ref_id = ? LIMIT 1",
        ];
        foreach ($foreignKeys as $key) {
            $checks[] = "SELECT 1 FROM `{$key['table_name']}` WHERE `{$key['column_name']}` = ? LIMIT 1";
        }
        foreach ($checks as $sql) {
            if (Database::queryOne($sql, [$id]) !== null) {
                return true;
            }
        }

        return false;
    }

    public function insert(array $data): int
    {
        return Database::insert('organizations', $data);
    }

    public function update(int $id, array $data): bool
    {
        $allowed = ['parent_id', 'code', 'name_th', 'abbreviation', 'budget_allocated',
            'level', 'org_type', 'province_code', 'region', 'contact_phone',
            'contact_email', 'address', 'sort_order', 'is_active'];
        $updateData = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }
        if (empty($updateData)) {
            return false;
        }
        return Database::update('organizations', $updateData, 'id = ?', [$id]) > 0;
    }

    public function delete(int $id): bool
    {
        return Database::delete('organizations', 'id = ?', [$id]) > 0;
    }
}
