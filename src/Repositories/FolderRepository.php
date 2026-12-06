<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\TreeBuilder;

/**
 * Document-vault folder data access. Ports the legacy App\Models\Folder
 * queries into the layered repository style used by the /api/v1 layer.
 */
final class FolderRepository
{
    public function findById(int $id): ?array
    {
        return Database::queryOne(
            "SELECT f.*, u.name as created_by_name
             FROM folders f
             LEFT JOIN users u ON f.created_by = u.id
             WHERE f.id = ?",
            [$id]
        );
    }

    public function findRoots(int $fiscalYear): array
    {
        $rows = Database::query(
            "SELECT f.*, u.name as created_by_name
             FROM folders f
             LEFT JOIN users u ON f.created_by = u.id
             WHERE f.fiscal_year = ? AND f.parent_id IS NULL
             ORDER BY f.is_system DESC, f.name ASC",
            [$fiscalYear]
        );
        return $this->attachCounts($rows);
    }

    public function findChildren(int $parentId): array
    {
        $rows = Database::query(
            "SELECT f.*, u.name as created_by_name
             FROM folders f
             LEFT JOIN users u ON f.created_by = u.id
             WHERE f.parent_id = ?
             ORDER BY f.is_system DESC, f.name ASC",
            [$parentId]
        );
        return $this->attachCounts($rows);
    }

    /**
     * Batch-load subfolder_count and file_count for only the returned folder ids
     * instead of aggregating the entire folders/files tables.
     *
     * @param array<int,array<string,mixed>> $folders
     * @return array<int,array<string,mixed>>
     */
    private function attachCounts(array $folders): array
    {
        if ($folders === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(
            static fn (array $r): int => (int) $r['id'],
            $folders
        )));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $subCounts = [];
        foreach (Database::query(
            "SELECT parent_id, COUNT(*) AS cnt FROM folders WHERE parent_id IN ({$placeholders}) GROUP BY parent_id",
            $ids
        ) as $row) {
            $subCounts[(int) $row['parent_id']] = (int) $row['cnt'];
        }

        $fileCounts = [];
        foreach (Database::query(
            "SELECT folder_id, COUNT(*) AS cnt FROM files WHERE folder_id IN ({$placeholders}) GROUP BY folder_id",
            $ids
        ) as $row) {
            $fileCounts[(int) $row['folder_id']] = (int) $row['cnt'];
        }

        foreach ($folders as &$folder) {
            $fid = (int) $folder['id'];
            $folder['subfolder_count'] = $subCounts[$fid] ?? 0;
            $folder['file_count'] = $fileCounts[$fid] ?? 0;
        }
        unset($folder);

        return $folders;
    }

    /**
     * Return (id, is_system) for $rootId and all descendants in one recursive CTE,
     * falling back to cycle-safe BFS if the engine rejects the CTE.
     *
     * @return array<int,array{id:int,is_system:int}>
     */
    public function findSubtreeNodes(int $rootId): array
    {
        $sql = "
            WITH RECURSIVE subtree (id, is_system, depth) AS (
                SELECT id, is_system, 0
                FROM folders
                WHERE id = ?
                UNION ALL
                SELECT f.id, f.is_system, s.depth + 1
                FROM folders f
                INNER JOIN subtree s ON f.parent_id = s.id
                WHERE s.depth < 50
            )
            SELECT DISTINCT id, is_system FROM subtree
        ";

        try {
            $rows = Database::query($sql, [$rootId]);
            return array_map(
                static fn (array $r): array => [
                    'id' => (int) $r['id'],
                    'is_system' => (int) ($r['is_system'] ?? 0),
                ],
                $rows
            );
        } catch (\Throwable) {
            $root = $this->findById($rootId);
            if ($root === null) {
                return [];
            }
            $nodes = [['id' => $rootId, 'is_system' => (int) ($root['is_system'] ?? 0)]];
            $seen = [$rootId => true];
            $queue = [$rootId];
            while ($queue !== []) {
                $current = array_shift($queue);
                $children = Database::query(
                    "SELECT id, is_system FROM folders WHERE parent_id = ?",
                    [$current]
                );
                foreach ($children as $child) {
                    $cid = (int) $child['id'];
                    if (isset($seen[$cid])) {
                        continue;
                    }
                    $seen[$cid] = true;
                    $nodes[] = ['id' => $cid, 'is_system' => (int) ($child['is_system'] ?? 0)];
                    $queue[] = $cid;
                }
            }
            return $nodes;
        }
    }

    /**
     * True when some folder's parent is in $ids but the folder itself is not.
     * That pattern only occurs when a depth-limited traversal was truncated
     * (a normal subtree is closed under parent) (M6).
     *
     * @param array<int,int> $ids
     */
    public function hasChildrenOutside(array $ids): bool
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return false;
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $row = Database::queryOne(
            "SELECT 1 FROM folders
             WHERE parent_id IN ({$placeholders}) AND id NOT IN ({$placeholders})
             LIMIT 1",
            array_merge($ids, $ids)
        );

        return $row !== null;
    }

    public function findTree(int $fiscalYear): array
    {        $all = Database::query(
            "SELECT * FROM folders WHERE fiscal_year = ? ORDER BY is_system DESC, name ASC",
            [$fiscalYear]
        );

        return $this->buildTree($all, null);
    }

    /** Recursive nest of a flat folder list (cycle-safe, mirrors legacy Folder::buildTree). */
    private function buildTree(array $folders, ?int $parentId, array $visited = []): array
    {
        return TreeBuilder::build($folders, $parentId, $visited, true);
    }

    /**
     * Breadcrumb root→current via recursive CTE, with an iterative fallback
     * for engines/connections where the CTE is unavailable.
     */
    public function breadcrumb(int $id): array
    {
        $sql = "
            WITH RECURSIVE folder_path (id, name, parent_id, fiscal_year, depth) AS (
                SELECT id, name, parent_id, fiscal_year, 0
                FROM folders
                WHERE id = ?
                UNION ALL
                SELECT f.id, f.name, f.parent_id, f.fiscal_year, fp.depth + 1
                FROM folders f
                INNER JOIN folder_path fp ON f.id = fp.parent_id
                WHERE fp.depth < 50
            )
            SELECT * FROM folder_path ORDER BY depth DESC
        ";

        try {
            return Database::query($sql, [$id]);
        } catch (\Throwable $e) {
            $path = [];
            $visited = [];
            $current = $this->findById($id);
            while ($current) {
                $currId = (int) ($current['id'] ?? 0);
                if ($currId > 0 && isset($visited[$currId])) {
                    break;
                }
                if ($currId > 0) {
                    $visited[$currId] = true;
                }
                array_unshift($path, $current);
                $current = !empty($current['parent_id'])
                    ? $this->findById((int) $current['parent_id'])
                    : null;
            }

            return $path;
        }
    }

    public function availableYears(): array
    {
        return Database::query(
            "SELECT DISTINCT fiscal_year FROM folders
             WHERE fiscal_year IS NOT NULL
             ORDER BY fiscal_year DESC"
        );
    }

    /**
     * Top-level budget categories used to scaffold a fiscal year's vault
     * (งบบุคลากร, งบดำเนินงาน, …). Ports the legacy
     * App\Models\BudgetCategory::getTopLevelCategories() query: the named root
     * (code GOVT_PERSONNEL_EXP, level 0) → its active children, with a level-1
     * fallback when that root row is absent.
     */
    public function topLevelCategories(): array
    {
        $root = Database::queryOne(
            "SELECT id FROM budget_categories WHERE code = ? AND level = 0",
            ['GOVT_PERSONNEL_EXP']
        );

        if ($root === null) {
            return Database::query(
                "SELECT * FROM budget_categories
                 WHERE level = 1 AND is_active = 1
                 ORDER BY sort_order ASC, id ASC"
            );
        }

        return Database::query(
            "SELECT * FROM budget_categories
             WHERE parent_id = ? AND is_active = 1
             ORDER BY sort_order ASC, id ASC",
            [(int) $root['id']]
        );
    }

    /** Existing root (system) folder for a (year, category) pair, or null. */
    public function findRootByCategory(int $fiscalYear, int $categoryId): ?array
    {
        return Database::queryOne(
            "SELECT id FROM folders
             WHERE fiscal_year = ? AND budget_category_id = ? AND parent_id IS NULL",
            [$fiscalYear, $categoryId]
        );
    }

    /**
     * Current read of the same key: FOR UPDATE bypasses the transaction's
     * REPEATABLE READ snapshot, so after a duplicate-key race the winner's row
     * is visible (M5). SQLite ignores FOR UPDATE and reads current data.
     */
    public function findRootByCategoryForUpdate(int $fiscalYear, int $categoryId): ?array
    {
        return Database::queryOne(
            "SELECT id FROM folders
             WHERE fiscal_year = ? AND budget_category_id = ? AND parent_id IS NULL
             FOR UPDATE",
            [$fiscalYear, $categoryId]
        );
    }

    public function create(array $data): int
    {
        // Build a human-readable folder_path (parent path / name, or year / name).
        $path = $data['name'];
        if (!empty($data['parent_id'])) {
            $parent = $this->findById((int) $data['parent_id']);
            if ($parent !== null && !empty($parent['folder_path'])) {
                $path = $parent['folder_path'] . '/' . $data['name'];
            }
        } elseif (!empty($data['fiscal_year'])) {
            $path = $data['fiscal_year'] . '/' . $data['name'];
        }

        $systemRootKey = null;
        if (($data['is_system'] ?? 0) === 1
            && ($data['parent_id'] ?? null) === null
            && !empty($data['fiscal_year'])) {
            $systemRootKey = (int) $data['fiscal_year'] . ':' . (int) ($data['budget_category_id'] ?? 0);
        }

        return Database::insert('folders', [
            'name' => $data['name'],
            'fiscal_year' => $data['fiscal_year'] ?? null,
            'budget_category_id' => $data['budget_category_id'] ?? null,
            'parent_id' => $data['parent_id'] ?? null,
            'folder_path' => $path,
            'description' => $data['description'] ?? null,
            'is_system' => $data['is_system'] ?? 0,
            'created_by' => $data['created_by'],
            'system_root_key' => $systemRootKey,
        ]);
    }

    public function delete(int $id): int
    {
        return Database::delete('folders', 'id = ?', [$id]);
    }
}
