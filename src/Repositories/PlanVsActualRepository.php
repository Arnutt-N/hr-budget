<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Read-only data access for the Plan-vs-Actual bridge.
 *
 * Plan side: one row per canonical grain (organization, plan, project,
 * activity, expense_type) summed from budget_line_items, keeping the
 * manual/computed source split. The actual side is read by
 * BudgetSnapshotRepository; PlanVsActualService merges both in PHP because
 * MySQL has no FULL OUTER JOIN and the merge stays unit-testable without one.
 *
 * The owner organization follows the same expression FiscalCodeReportService
 * uses: COALESCE(section_id, division_id, department_id, ministry_id). SQL
 * stays portable (MySQL 8 and the SQLite unit harness), so no MySQL-only
 * functions.
 */
final class PlanVsActualRepository
{
    private const ORG_EXPR = 'CAST(COALESCE(section_id, division_id, department_id, ministry_id) AS SIGNED)';

    /**
     * Plan-side rows for one fiscal year within the caller's org scope.
     *
     * @param array{sql:string,params:array<int,mixed>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function planRows(int $fiscalYear, ?array $scopeFilter = null): array
    {
        $sql = "SELECT plan_id,
                       project_id,
                       activity_id,
                       expense_type_id, "
               . self::ORG_EXPR . " AS organization_id,
                       COALESCE(SUM(allocated_pba), 0) AS plan_allocated_pba,
                       COALESCE(SUM(CASE WHEN source = 'computed' THEN allocated_pba ELSE 0 END), 0) AS plan_computed_pba,
                       COALESCE(SUM(CASE WHEN source = 'manual' THEN allocated_pba ELSE 0 END), 0) AS plan_manual_pba
                  FROM budget_line_items
                 WHERE fiscal_year = ?
                   AND deleted_at IS NULL";
        $params = [$fiscalYear];
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= \App\Services\AccessScopeResolver::activeOrgSql(self::ORG_EXPR);
        $sql .= " GROUP BY plan_id, project_id, activity_id, expense_type_id, organization_id
                  ORDER BY plan_id, project_id, activity_id, expense_type_id, organization_id";

        return Database::query($sql, $params);
    }

    /**
     * Display names/codes for the merged rows, in portable lookups keyed by id
     * (same approach as BudgetExecutionRepository::snapshotDisplayNames).
     *
     * @param list<int> $planIds
     * @param list<int> $projectIds
     * @param list<int> $activityIds
     * @param list<int> $expenseTypeIds
     * @param list<int> $organizationIds
     * @return array{
     *   plans: array<int,array{name:string,activity_code:?string}>,
     *   projects: array<int,array{name:string,fiscal_code:?string}>,
     *   activities: array<int,string>,
     *   expense_types: array<int,array{name:string,fiscal_code:?string}>,
     *   organizations: array<int,string>
     * }
     */
    public function displayNames(
        array $planIds,
        array $projectIds,
        array $activityIds,
        array $expenseTypeIds,
        array $organizationIds,
    ): array {
        $plans = [];
        foreach ($this->rowsById('plans', 'id, name_th, activity_code', $planIds) as $row) {
            $plans[(int) $row['id']] = [
                'name' => (string) $row['name_th'],
                'activity_code' => $row['activity_code'] === null ? null : (string) $row['activity_code'],
            ];
        }

        $projects = [];
        foreach ($this->rowsById('projects', 'id, name_th, fiscal_code', $projectIds) as $row) {
            $projects[(int) $row['id']] = [
                'name' => (string) $row['name_th'],
                'fiscal_code' => $row['fiscal_code'] === null ? null : (string) $row['fiscal_code'],
            ];
        }

        $activities = [];
        foreach ($this->rowsById('activities', 'id, name_th', $activityIds) as $row) {
            $activities[(int) $row['id']] = (string) $row['name_th'];
        }

        $expenseTypes = [];
        foreach ($this->rowsById('expense_types', 'id, name_th, fiscal_code', $expenseTypeIds) as $row) {
            $expenseTypes[(int) $row['id']] = [
                'name' => (string) $row['name_th'],
                'fiscal_code' => $row['fiscal_code'] === null ? null : (string) $row['fiscal_code'],
            ];
        }

        $organizations = [];
        foreach ($this->rowsById('organizations', 'id, name_th', $organizationIds) as $row) {
            $organizations[(int) $row['id']] = (string) $row['name_th'];
        }

        return [
            'plans' => $plans,
            'projects' => $projects,
            'activities' => $activities,
            'expense_types' => $expenseTypes,
            'organizations' => $organizations,
        ];
    }

    /**
     * Rows of one table for a set of ids (one query, portable IN list).
     * $table / $columns are internal constants, never user input.
     *
     * @param list<int> $ids
     * @return array<int,array<string,mixed>>
     */
    private function rowsById(string $table, string $columns, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        return Database::query("SELECT {$columns} FROM {$table} WHERE id IN ({$placeholders})", $ids);
    }
}
