<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Read access for mtef_projections and non_budgetary_fund_plans
 * (migrations 107/108). Both are ETL-loaded report tables; the API is
 * read-only.
 *
 * grainKey() is the PHP mirror of migration 108's CONCAT_WS backfill and the
 * single source of truth for tests and any future writer: missing dimensions
 * collapse to -1 so two grains never share a key.
 */
final class MtefRepository
{
    public static function grainKey(
        int $baseFiscalYear,
        int $targetFiscalYear,
        int $organizationId,
        ?int $planId,
        ?int $projectId,
        ?int $expenseTypeId,
        string $budgetSource,
        string $projectionType,
    ): string {
        return implode('|', [
            $baseFiscalYear,
            $targetFiscalYear,
            $organizationId,
            $planId ?? -1,
            $projectId ?? -1,
            $expenseTypeId ?? -1,
            $budgetSource,
            $projectionType,
        ]);
    }

    /**
     * Projection totals grouped by target year, projection type and source.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function summary(int $baseFiscalYear, ?int $organizationId, ?array $scopeFilter = null): array
    {
        $sql = "SELECT target_fiscal_year,
                       projection_type,
                       budget_source,
                       COUNT(*) AS row_count,
                       COALESCE(SUM(amount), 0) AS total_amount
                  FROM mtef_projections
                 WHERE base_fiscal_year = ?";
        $params = [$baseFiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND organization_id = ?';
            $params[] = $organizationId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' GROUP BY target_fiscal_year, projection_type, budget_source
                  ORDER BY target_fiscal_year, projection_type, budget_source';

        return Database::query($sql, $params);
    }

    /**
     * One row per organization and target year, for the 12-department view.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function byAgency(int $baseFiscalYear, ?array $scopeFilter = null): array
    {
        $sql = "SELECT m.organization_id,
                       o.name_th AS org_name,
                       m.target_fiscal_year,
                       COALESCE(SUM(m.amount), 0) AS total_amount
                  FROM mtef_projections m
                  JOIN organizations o ON o.id = m.organization_id
                 WHERE m.base_fiscal_year = ?";
        $params = [$baseFiscalYear];
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' GROUP BY m.organization_id, o.name_th, m.target_fiscal_year
                  ORDER BY o.name_th, m.target_fiscal_year';

        return Database::query($sql, $params);
    }

    /**
     * Outside-budget fund status rows for one base year.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function fundPlans(int $baseFiscalYear, ?int $organizationId, ?array $scopeFilter = null): array
    {
        $sql = "SELECT f.*, o.name_th AS org_name
                  FROM non_budgetary_fund_plans f
                  JOIN organizations o ON o.id = f.organization_id
                 WHERE f.base_fiscal_year = ?";
        $params = [$baseFiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND f.organization_id = ?';
            $params[] = $organizationId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' ORDER BY f.organization_id, f.target_fiscal_year, f.fund_name, f.metric_category';

        return Database::query($sql, $params);
    }
}
