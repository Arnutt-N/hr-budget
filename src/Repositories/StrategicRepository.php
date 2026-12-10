<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Read access for the strategic linkage and the expenditure-nature report
 * (migrations 106/107).
 *
 * budget_line_items carries the organization on the four hierarchy columns;
 * the owner is the first non-null of section/division/department/ministry,
 * the same expression PlanVsActualRepository uses. SQL stays portable
 * (MySQL 8 and the SQLite unit harness): the CAST type is accepted by both.
 */
final class StrategicRepository
{
    public const ORG_EXPR = 'CAST(COALESCE(section_id, division_id, department_id, ministry_id) AS SIGNED)';

    /** @return array<int,array<string,mixed>> */
    public function activeNodes(): array
    {
        return Database::query(
            'SELECT id, parent_id, node_type, code, name_th, sort_order, is_active
               FROM strategic_nodes
              WHERE is_active = 1
              ORDER BY node_type, sort_order, code'
        );
    }

    /**
     * Plan links within the caller's org scope, joined to the plan and the
     * strategy node display names.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function links(int $fiscalYear, ?int $organizationId, ?array $scopeFilter = null): array
    {
        $sql = "SELECT l.*,
                       p.name_th AS plan_name,
                       o.name_th AS org_name,
                       a.code AS allocation_code,
                       a.name_th AS allocation_name,
                       m.code AS master_plan_code,
                       m.name_th AS master_plan_name,
                       n.code AS national_strategy_code,
                       n.name_th AS national_strategy_name
                  FROM plan_strategic_links l
                  JOIN plans p ON p.id = l.plan_id
                  JOIN organizations o ON o.id = l.organization_id
                  JOIN strategic_nodes a ON a.id = l.allocation_strategy_id
             LEFT JOIN strategic_nodes m ON m.id = l.master_plan_id
             LEFT JOIN strategic_nodes n ON n.id = l.national_strategy_id
                 WHERE l.fiscal_year = ?";
        $params = [$fiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND l.organization_id = ?';
            $params[] = $organizationId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' ORDER BY l.organization_id, l.plan_id, l.allocation_strategy_id';

        return Database::query($sql, $params);
    }

    /**
     * Spending grouped by the resolved expenditure nature: the per-row
     * override wins over the expense type's default. The manual/computed split
     * mirrors the plan-vs-actual plan side.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function expenditureNature(int $fiscalYear, ?int $organizationId, ?array $scopeFilter = null): array
    {
        $nature = 'COALESCE(bli.expenditure_nature, et.expenditure_nature)';
        $sql = "SELECT {$nature} AS expenditure_nature,
                       COALESCE(SUM(bli.allocated_pba), 0) AS total_allocated,
                       COALESCE(SUM(CASE WHEN bli.source = 'manual' THEN bli.allocated_pba ELSE 0 END), 0) AS manual_allocated,
                       COALESCE(SUM(CASE WHEN bli.source = 'computed' THEN bli.allocated_pba ELSE 0 END), 0) AS computed_allocated,
                       COUNT(*) AS line_count
                  FROM budget_line_items bli
             LEFT JOIN expense_types et ON et.id = bli.expense_type_id
                 WHERE bli.fiscal_year = ? AND bli.deleted_at IS NULL";
        $params = [$fiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND ' . self::ORG_EXPR . ' = ?';
            $params[] = $organizationId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= " GROUP BY {$nature} ORDER BY {$nature}";

        return Database::query($sql, $params);
    }
}
