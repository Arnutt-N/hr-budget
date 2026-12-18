<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\AccessScopeResolver;

final class FiscalCodeReportService
{
    // Division (กอง) owns the row; rows missing it fall up to department then
    // ministry. section_id is deliberately not used. When all three are NULL
    // the expression is NULL, which never matches a scoped IN list (fail-closed).
    private const ALLOCATION_ORG_EXPR = 'CAST(COALESCE(bli.division_id, bli.department_id, bli.ministry_id) AS SIGNED)';

    public function __construct(
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
    ) {}

    /** @param array<string,mixed> $user @return list<array<string,mixed>> */
    public function byExpenseCategory(array $user, int $fiscalYear): array
    {
        $scope = $this->scopeResolver->orgScopeFilter($user, self::ALLOCATION_ORG_EXPR);

        return Database::query(
            "SELECT e.id AS expense_type_id,
                    COALESCE(NULLIF(e.fiscal_code, ''), '(unmapped)') AS code,
                    COALESCE(NULLIF(e.name_th, ''), '(ไม่ระบุชื่อ)') AS name_th,
                    COUNT(bc.id) AS count,
                    COALESCE(MAX(a.allocated_pba), 0) AS allocated_pba,
                    COALESCE(MAX(a.net_budget), 0) AS net_budget
               FROM expense_types e
               LEFT JOIN budget_categories bc
                 ON bc.expense_cat_code = e.fiscal_code
                AND LENGTH(bc.fiscal_code) = 20
                AND bc.is_active = 1
               LEFT JOIN (
                    SELECT expense_type_id,
                           SUM(COALESCE(allocated_pba, 0)) AS allocated_pba,
                           SUM(COALESCE(allocated_received, 0)
                               + COALESCE(transfer_in, 0)
                               - COALESCE(transfer_out, 0)) AS net_budget
                      FROM budget_line_items bli
                     WHERE bli.fiscal_year = ?
                       AND bli.deleted_at IS NULL
                       AND {$scope['sql']}
                     GROUP BY bli.expense_type_id
                ) a ON a.expense_type_id = e.id
              WHERE e.is_active = 1
              GROUP BY e.id,
                       COALESCE(NULLIF(e.fiscal_code, ''), '(unmapped)'),
                       COALESCE(NULLIF(e.name_th, ''), '(ไม่ระบุชื่อ)')
              ORDER BY code, e.id",
            array_merge([$fiscalYear], $scope['params'])
        );
    }

    /** @return list<array<string,mixed>> */
    public function byActivity(int $fiscalYear): array
    {
        return Database::query(
            "SELECT p.activity_code AS activity_code,
                    MAX(p.name_th) AS name_th,
                    COUNT(*) AS count
               FROM plans p
              WHERE p.fiscal_year = ?
                AND LENGTH(p.activity_code) = 17
                AND p.deleted_at IS NULL
              GROUP BY p.activity_code
              ORDER BY p.activity_code",
            [$fiscalYear]
        );
    }

    /** @return list<array<string,mixed>> */
    public function byParentRollup(): array
    {
        return Database::query(
            "SELECT child.fiscal_code_parent AS parent_code,
                    parent.name_th AS name_th,
                    COUNT(*) AS count
               FROM budget_categories child
               LEFT JOIN budget_categories parent
                 ON parent.fiscal_code = child.fiscal_code_parent AND parent.is_active = 1
              WHERE LENGTH(child.fiscal_code) = 20
                AND child.fiscal_code_parent <> ''
                AND child.is_active = 1
              GROUP BY child.fiscal_code_parent, parent.name_th
              ORDER BY parent_code"
        );
    }

    /** @return list<array<string,mixed>> */
    public function byAgency(): array
    {
        return Database::query(
            "SELECT SUBSTR(child.fiscal_code, 1, 5) AS agency_code,
                    COALESCE(d.name_th, o.name_th) AS name_th,
                    COUNT(*) AS count
               FROM budget_categories child
               LEFT JOIN divisions d
                 ON d.code = SUBSTR(child.fiscal_code, 1, 5) AND d.is_active = 1
               LEFT JOIN organizations o
                 ON o.code = 'MOJ-OPS' AND SUBSTR(child.fiscal_code, 1, 5) = '16002'
              WHERE LENGTH(child.fiscal_code) = 20
                AND child.expense_cat_code IS NOT NULL
                AND child.is_active = 1
              GROUP BY SUBSTR(child.fiscal_code, 1, 5), COALESCE(d.name_th, o.name_th)
              ORDER BY agency_code"
        );
    }
}
