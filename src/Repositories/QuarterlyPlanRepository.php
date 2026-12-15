<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Data access for budget_quarterly_plans (migration 110).
 *
 * SQL stays portable between MySQL 8 and the SQLite unit harness: the scope
 * filter is a plain IN list built by AccessScopeResolver::idsFilter().
 */
final class QuarterlyPlanRepository
{
    use ReferencesExistence;

    /**
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function list(
        int $fiscalYear,
        ?int $organizationId,
        ?int $planId,
        ?array $scopeFilter = null,
    ): array {
        $sql = "SELECT qp.*, o.name_th AS org_name, p.name_th AS plan_name
                  FROM budget_quarterly_plans qp
                  JOIN organizations o ON o.id = qp.organization_id
             LEFT JOIN plans p ON p.id = qp.plan_id
                 WHERE qp.fiscal_year = ?";
        $params = [$fiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND qp.organization_id = ?';
            $params[] = $organizationId;
        }
        if ($planId !== null) {
            $sql .= ' AND qp.plan_id = ?';
            $params[] = $planId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' ORDER BY qp.organization_id, qp.plan_id, qp.project_id, qp.activity_id, qp.id';

        return Database::query($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return Database::queryOne('SELECT * FROM budget_quarterly_plans WHERE id = ?', [$id]);
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        return Database::insert('budget_quarterly_plans', $data);
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        if ($data !== []) {
            Database::update('budget_quarterly_plans', $data, 'id = ?', [$id]);
        }
    }

    public function delete(int $id): void
    {
        Database::delete('budget_quarterly_plans', 'id = ?', [$id]);
    }

    /**
     * Plan-side quarter totals within a scope.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array{q1:float,q2:float,q3:float,q4:float,total:float}
     */
    public function quarterlyTotals(int $fiscalYear, ?array $scopeFilter = null): array
    {
        $sql = "SELECT COALESCE(SUM(q1_amount), 0) AS q1,
                       COALESCE(SUM(q2_amount), 0) AS q2,
                       COALESCE(SUM(q3_amount), 0) AS q3,
                       COALESCE(SUM(q4_amount), 0) AS q4,
                       COALESCE(SUM(total_amount), 0) AS total
                  FROM budget_quarterly_plans
                 WHERE fiscal_year = ?";
        $params = [$fiscalYear];
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $row = Database::queryOne($sql, $params) ?? [];

        return [
            'q1' => (float) ($row['q1'] ?? 0),
            'q2' => (float) ($row['q2'] ?? 0),
            'q3' => (float) ($row['q3'] ?? 0),
            'q4' => (float) ($row['q4'] ?? 0),
            'total' => (float) ($row['total'] ?? 0),
        ];
    }

    /**
     * Monthly tracking flows for the F3 fallback in QuarterlyPlanService:
     * disbursed sum and budget stock (allocated+transfer) per record_month.
     *
     * @param list<int>|null $orgIds
     * @return array<int,array<string,mixed>>
     */
    public function trackingMonthlyTotals(int $fiscalYear, ?array $orgIds): array
    {
        [$scopeSql, $scopeParams] = \App\Services\AccessScopeResolver::appendFilter($orgIds);
        $sql = "SELECT record_month AS month,
                       COALESCE(SUM(disbursed), 0) AS disbursed,
                       COALESCE(SUM(COALESCE(allocated, 0) + COALESCE(transfer, 0)), 0) AS budget
                  FROM budget_trackings
                 WHERE fiscal_year = ?{$scopeSql}" . \App\Services\AccessScopeResolver::activeOrgSql('organization_id', true) . "
                 GROUP BY record_month";

        return Database::query($sql, array_merge([$fiscalYear], $scopeParams));
    }

    public function organizationExists(int $id): bool
    {
        return Database::queryOne('SELECT id FROM organizations WHERE id = ?', [$id]) !== null;
    }
}
