<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class DashboardService
{
    /** Thai month labels in fiscal-year order (Oct → Sep). */
    private const MONTH_LABELS = [
        'ต.ค.', 'พ.ย.', 'ธ.ค.', 'ม.ค.', 'ก.พ.', 'มี.ค.',
        'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.',
    ];

    private const FISCAL_START_MONTH = 10; // October

    /**
     * Aggregate budget figures for one fiscal year (Buddhist era).
     *
     * @param list<int>|null $orgIds null = no filter; [] = deny all.
     * @return array{
     *   fiscal_year:int, allocated:float, transfer:float, total_budget:float,
     *   disbursed:float, pending:float, po:float, total_used:float,
     *   remaining:float, used_percent:float
     * }
     */
    public function summary(int $fiscalYear, ?array $orgIds = null): array
    {
        [$scopeSql, $scopeParams] = $this->scopeFilter($orgIds);
        $params = array_merge([$fiscalYear], $scopeParams);
        $row = Database::queryOne(
            "SELECT
                COALESCE(SUM(allocated), 0) AS allocated,
                COALESCE(SUM(transfer), 0)  AS transfer,
                COALESCE(SUM(disbursed), 0) AS disbursed,
                COALESCE(SUM(pending), 0)   AS pending,
                COALESCE(SUM(po), 0)        AS po
             FROM budget_trackings
             WHERE fiscal_year = ?{$scopeSql}",
            $params
        ) ?? [];

        $allocated = (float) ($row['allocated'] ?? 0);
        $transfer  = (float) ($row['transfer'] ?? 0);
        $disbursed = (float) ($row['disbursed'] ?? 0);
        $pending   = (float) ($row['pending'] ?? 0);
        $po        = (float) ($row['po'] ?? 0);

        $totalBudget = $allocated + $transfer;
        $totalUsed   = $disbursed + $pending + $po;
        $remaining   = $totalBudget - $totalUsed;
        $usedPercent = $totalBudget > 0 ? ($totalUsed / $totalBudget) * 100 : 0.0;

        return [
            'fiscal_year'  => $fiscalYear,
            'allocated'    => $allocated,
            'transfer'     => $transfer,
            'total_budget' => $totalBudget,
            'disbursed'    => $disbursed,
            'pending'      => $pending,
            'po'           => $po,
            'total_used'   => $totalUsed,
            'remaining'    => $remaining,
            'used_percent' => round($usedPercent, 1),
        ];
    }

    /**
     * @param list<int>|null $orgIds null means all organizations, [] means none.
     * @return array{labels: list<string>, data: list<float>, unclassified_amount: float, unclassified_count: int}
     */
    public function monthlyExpenditure(int $fiscalYear, ?array $orgIds = null): array
    {
        [$scopeSql, $scopeParams] = $this->scopeFilter($orgIds);
        $rows = Database::query(
            "SELECT record_month AS month, SUM(disbursed) AS total, COUNT(*) AS row_count
             FROM budget_trackings
             WHERE fiscal_year = ?{$scopeSql}
             GROUP BY record_month",
            array_merge([$fiscalYear], $scopeParams)
        );

        $data = array_fill(0, 12, 0.0);
        $unclassifiedAmount = 0.0;
        $unclassifiedCount = 0;
        foreach ($rows as $r) {
            $month = (int) ($r['month'] ?? 0);
            if ($month < 1 || $month > 12) {
                $total = (float) ($r['total'] ?? 0);
                if ($total !== 0.0) {
                    $unclassifiedAmount += $total;
                    $unclassifiedCount += (int) ($r['row_count'] ?? 0);
                }
                continue;
            }
            $index = ($month - self::FISCAL_START_MONTH + 12) % 12;
            $data[$index] = (float) ($r['total'] ?? 0);
        }

        return [
            'labels' => self::MONTH_LABELS,
            'data'   => array_values($data),
            'unclassified_amount' => $unclassifiedAmount,
            'unclassified_count' => $unclassifiedCount,
        ];
    }
    /**
     * @param list<int>|null $orgIds
     * @return array{string, list<int>}
     */
    private function scopeFilter(?array $orgIds): array
    {
        if ($orgIds === null) {
            return ['', []];
        }
        if ($orgIds === []) {
            return [' AND 1=0', []];
        }
        return [
            ' AND organization_id IN (' . implode(',', array_fill(0, count($orgIds), '?')) . ')',
            array_map('intval', $orgIds),
        ];
    }

}
