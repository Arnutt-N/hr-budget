<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * FK existence probes shared by the budget-document repositories (F4):
 * a bad plan/project/activity/expense-type id reads as a 422 at the
 * service layer instead of a 500 from the FK constraint.
 */
trait ReferencesExistence
{
    public function referencesExist(?int $planId, ?int $projectId, ?int $activityId, ?int $expenseTypeId): bool
    {
        return $this->existsIn('plans', $planId)
            && $this->existsIn('projects', $projectId)
            && $this->existsIn('activities', $activityId)
            && $this->existsIn('expense_types', $expenseTypeId);
    }

    public function provinceDistrictExist(?int $provinceId, ?int $districtId): bool
    {
        return $this->existsIn('provinces', $provinceId)
            && $this->existsIn('districts', $districtId);
    }

    /**
     * Batch form of existsIn(): which of the given ids exist in $table,
     * as an id => true map in one query. Null/0 ids are skipped.
     *
     * @param list<int> $ids
     * @return array<int,true>
     */
    public function existingIds(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $found = [];
        foreach (Database::query("SELECT id FROM {$table} WHERE id IN ({$placeholders})", $ids) as $row) {
            $found[(int) $row['id']] = true;
        }

        return $found;
    }

    private function existsIn(string $table, ?int $id): bool
    {
        return $id === null || Database::queryOne("SELECT id FROM {$table} WHERE id = ?", [$id]) !== null;
    }
}
