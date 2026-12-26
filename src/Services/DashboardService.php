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

    public function __construct(
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
    ) {}

    /**
     * Aggregate budget figures for one fiscal year (Buddhist era).
     *
     * A year with org_total snapshots reports each organization's latest YTD
     * row (never a SUM across snapshot_date); otherwise the tracking sums are
     * unchanged from before. ?source=tracking forces the tracking path.
     *
     * @param list<int>|null $orgIds null = no filter; [] = deny all.
     * @return array{
     *   fiscal_year:int, allocated:float, allocated_pba:?float,
     *   allocated_received:float, transfer:float, total_budget:float,
     *   moved_allocate:float, moved_on_behalf:float, disbursed:float, pending:float, po:float, total_used:float,
     *   remaining:float, used_percent:float, used_percent_status:string,
     *   remaining_negative:bool, as_of_date:?string, data_source:string,
     *   grain:string
     * }
     */
    public function summary(int $fiscalYear, ?array $orgIds = null, ?string $source = null): array
    {
        if ($this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source)) {
            $snapshot = $this->snapshots->summary($fiscalYear, $orgIds);

            return array_merge($snapshot, [
                'grain' => 'org_total',
                'remaining_negative' => ((float) $snapshot['remaining']) < 0,
                'used_percent_status' => self::percentStatus(
                    (float) $snapshot['total_budget'],
                    (float) $snapshot['total_used'],
                ),
            ]);
        }

        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);
        $params = array_merge([$fiscalYear], $scopeParams);
        $row = Database::queryOne(
            "SELECT
                COALESCE(SUM(allocated), 0) AS allocated,
                COALESCE(SUM(transfer), 0)  AS transfer,
                COALESCE(SUM(disbursed), 0) AS disbursed,
                COALESCE(SUM(pending), 0)   AS pending,
                COALESCE(SUM(po), 0)        AS po
             FROM budget_trackings
             WHERE fiscal_year = ?{$scopeSql}" . AccessScopeResolver::activeOrgSql('organization_id', true),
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
            'grain' => 'tracking',
            'allocated'    => $allocated,
            // Key parity with the snapshot branch; tracking rows carry no
            // allocated_pba (งบตาม พ.ร.บ.).
            'allocated_pba' => null,
            'allocated_received' => $allocated,
            // Monthly tracking rows have no such column.
            'act_returned' => 0.0,
            'transfer'     => $transfer,
            'total_budget' => $totalBudget,
            'moved_allocate' => 0.0,
            'moved_on_behalf' => 0.0,
            'disbursed'    => $disbursed,
            'pending'      => $pending,
            'po'           => $po,
            'total_used'   => $totalUsed,
            'remaining'    => $remaining,
            'remaining_negative' => $remaining < 0,
            'used_percent' => round($usedPercent, 1),
            'used_percent_status' => self::percentStatus($totalBudget, $totalUsed),
            'as_of_date'   => null,
            'data_source'  => 'tracking',
        ];
    }

    /**
     * Monthly disbursed series with a cumulative series.
     *
     * A snapshot year returns deltas of the YTD rows plus the cumulative YTD
     * series; tracking months are left exactly as before and get a running
     * sum.
     *
     * @param list<int>|null $orgIds null means all organizations, [] means none.
     * @return array{
     *   fiscal_year:int, labels: list<string>, data: list<float>, unclassified_amount: float,
     *   unclassified_count: int, cumulative_data: list<float>,
     *   has_negative_adjustment?: bool, data_source: string, as_of_date: ?string, grain:string
     * }
     */
    public function monthlyExpenditure(int $fiscalYear, ?array $orgIds = null, ?string $source = null): array
    {
        if ($this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source)) {
            $series = $this->snapshots->monthlySeries($fiscalYear, $orgIds);

            return [
                'fiscal_year' => $fiscalYear,
                'grain' => 'org_total',
                'labels' => $series['labels'],
                'data' => $series['deltas'],
                // Unclassified rows live only in the tracking wizard; the
                // snapshot grain has no such bucket, but the SPA reads these.
                'unclassified_amount' => 0.0,
                'unclassified_count' => 0,
                'cumulative_data' => $series['cumulative'],
                'has_negative_adjustment' => $series['has_negative_adjustment'],
                'data_source' => 'snapshot',
                'as_of_date' => $series['as_of_date'],
            ];
        }

        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);
        $rows = Database::query(
            "SELECT record_month AS month, SUM(disbursed) AS total, COUNT(*) AS row_count
             FROM budget_trackings
             WHERE fiscal_year = ?{$scopeSql}" . AccessScopeResolver::activeOrgSql('organization_id', true) . "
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

        $cumulative = [];
        $running = 0.0;
        foreach (array_values($data) as $value) {
            $running += $value;
            $cumulative[] = round($running, 2);
        }

        return [
            'fiscal_year' => $fiscalYear,
            'grain' => 'tracking',
            'labels' => self::MONTH_LABELS,
            'data'   => array_values($data),
            'unclassified_amount' => $unclassifiedAmount,
            'unclassified_count' => $unclassifiedCount,
            'cumulative_data' => $cumulative,
            'data_source' => 'tracking',
            'as_of_date' => null,
        ];
    }

    private static function percentStatus(float $denominator, float $numerator): string
    {
        if ($denominator <= 0) {
            return 'unavailable';
        }

        return $numerator > 0 && ($numerator / $denominator * 100) < 0.01 ? 'below_threshold' : 'ok';
    }
}
