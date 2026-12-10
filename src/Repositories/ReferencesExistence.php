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

    private function existsIn(string $table, ?int $id): bool
    {
        return $id === null || Database::queryOne("SELECT id FROM {$table} WHERE id = ?", [$id]) !== null;
    }
}
