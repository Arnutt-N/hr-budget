<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AnalyticsRepository;
use App\Repositories\BudgetSnapshotRepository;

/**
 * Read-only analytics aggregations for the SPA /analytics page.
 *
 *  - comparison()        budget vs disbursed by year | quarter | month
 *  - forecast()          flat forecast (allocated/12) vs actual disbursed,
 *                        with running-sum cumulatives
 *  - requestVsApproved() requested vs approved totals + approval rate + org breakdown
 *
 * RBAC (design v2 §10, decided SCOPED): every method takes the authenticated
 * $user and builds an org-scope fragment via AccessScopeResolver::orgScopeFilter
 * which is injected into each query's WHERE BEFORE aggregation. budget_trackings
 * scopes on `organization_id`; budget_requests on `org_id`. The returned payload
 * carries a `scope` flag ('all' for admin/has-all, 'subtree' otherwise) so the
 * SPA can show a "scoped to your organization" disclaimer.
 *
 * Business rules live here (not in SQL) so a future approved_amount column can
 * be swapped in one place: forecast = total_allocated / MONTHS_PER_YEAR,
 * cumulative = running sum, approval rate = approved / requested * 100.
 *
 * SQL is kept driver-portable (no MySQL-only functions) so the service is
 * unit-testable against SQLite in-memory like DashboardService.
 */
final class AnalyticsService
{
    private const MONTHS_PER_YEAR = 12;

    private const TRACKINGS_ORG_COLUMN = 'bt.organization_id';
    private const REQUESTS_ORG_COLUMN = 'br.org_id';

    /** Thai month labels in fiscal-year order (Oct → Sep). */
    private const MONTH_LABELS = [
        'ต.ค.', 'พ.ย.', 'ธ.ค.', 'ม.ค.', 'ก.พ.', 'มี.ค.',
        'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.',
    ];

    private const QUARTER_LABELS = ['ไตรมาส 1', 'ไตรมาส 2', 'ไตรมาส 3', 'ไตรมาส 4'];

    private const FISCAL_START_MONTH = 10; // October

    private const YEAR_ROW_LIMIT = 5;

    public function __construct(
        private readonly AnalyticsRepository $repo = new AnalyticsRepository(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
        private readonly BudgetSnapshotRepository $snapshotRepo = new BudgetSnapshotRepository(),
        private readonly BudgetSnapshotService $snapshotService = new BudgetSnapshotService(),
    ) {}

    /**
     * Budget vs disbursed, dimensioned by year | quarter | month.
     *
     * A fiscal year with org_total snapshots is read from the latest YTD rows
     * (a stock per month/quarter, deltas for disbursed); years without them
     * keep the tracking sums. ?source=tracking forces the tracking path.
     *
     * @param array<string,mixed> $user
     * @return array{
     *   fiscal_year:int, organization_label:string, grain:string,
     *   dimension:string, scope:string, rows: array<int,array<string,mixed>>,
     *   data_source:string, as_of_date:?string
     * }
     */
    public function comparison(array $user, int $fiscalYear, string $dimension, ?string $source = null): array
    {
        $scope = $this->trackingsScope($user);
        $orgIds = AccessScopeResolver::orgIdsFromFilter($scope['filter']);
        $useSnapshots = $dimension === 'year'
            ? false
            : $this->snapshotService->shouldUseSnapshots($fiscalYear, $orgIds, $source);

        $rows = match ($dimension) {
            'quarter' => $this->quarterRows($fiscalYear, $scope['filter'], $orgIds, $useSnapshots),
            'month'   => $this->monthRows($fiscalYear, $scope['filter'], $orgIds, $useSnapshots),
            default   => $this->yearRows($scope['filter'], $orgIds, $source),
        };

        if ($dimension === 'year') {
            $sources = array_unique(array_filter(array_map(
                static fn (array $r): ?string => isset($r['data_source']) ? (string) $r['data_source'] : null,
                $rows
            )));
            $dataSource = count($sources) > 1 ? 'mixed' : ($sources[0] ?? 'tracking');
            $asOfDate = null;
            foreach ($rows as $r) {
                $d = isset($r['as_of_date']) ? (string) $r['as_of_date'] : '';
                if ($d !== '' && ($asOfDate === null || $d > $asOfDate)) {
                    $asOfDate = $d;
                }
            }
        } else {
            $dataSource = $useSnapshots ? 'snapshot' : 'tracking';
            $asOfDate = $useSnapshots ? $this->snapshotRepo->latestDate($fiscalYear, $orgIds) : null;
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_label' => $scope['label'] === 'all' ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์',
            'grain' => $dataSource === 'snapshot' || $dataSource === 'mixed' ? 'org_total' : 'tracking',
            'dimension' => $dimension,
            'scope' => $scope['label'],
            'rows' => $rows,
            'data_source' => $dataSource,
            'as_of_date' => $asOfDate,
        ];
    }

    /**
     * Flat forecast (total allocated / 12) vs actual disbursed per month, both
     * with running-sum cumulatives, in fiscal-month order (Oct → Sep).
     *
     * Snapshot years forecast against the latest YTD net budget and read the
     * cumulative straight from the YTD series; tracking years keep the 12-row
     * sums.
     *
     * @param array<string,mixed> $user
     * @return array{
     *   fiscal_year:int, organization_label:string, grain:string,
     *   scope:string, total_allocated:float, labels: list<string>,
     *   forecast_monthly: list<float>, actual_monthly: list<float>,
     *   forecast_cumulative: list<float>, actual_cumulative: list<float>,
     *   data_source:string, as_of_date:?string
     * }
     */
    public function forecast(array $user, int $fiscalYear, ?string $source = null): array
    {
        $scope = $this->trackingsScope($user);
        $orgIds = AccessScopeResolver::orgIdsFromFilter($scope['filter']);

        if ($this->snapshotService->shouldUseSnapshots($fiscalYear, $orgIds, $source)) {
            $summary = $this->snapshotService->summary($fiscalYear, $orgIds);
            $series = $this->snapshotService->monthlySeries($fiscalYear, $orgIds);

            $totalAllocated = (float) $summary['total_budget'];
            $forecastMonthly = array_fill(
                0,
                self::MONTHS_PER_YEAR,
                round($totalAllocated / self::MONTHS_PER_YEAR, 2)
            );

            return [
                'fiscal_year' => $fiscalYear,
                'organization_label' => $scope['label'] === 'all' ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์',
                'grain' => 'org_total',
                'scope' => $scope['label'],
                'total_allocated' => $totalAllocated,
                'labels' => self::MONTH_LABELS,
                'forecast_monthly' => $forecastMonthly,
                'actual_monthly' => $series['deltas'],
                'forecast_cumulative' => $this->runningSum($forecastMonthly),
                'actual_cumulative' => $series['cumulative'],
                'data_source' => 'snapshot',
                'as_of_date' => $summary['as_of_date'],
            ];
        }

        $data = $this->repo->yearAllocatedAndMonthlyDisbursed($fiscalYear, $scope['filter']);
        $totalAllocated = (float) ($data['total_allocated'] ?? 0);

        $monthlyForecast = $totalAllocated / self::MONTHS_PER_YEAR;
        $forecastMonthly = array_fill(0, self::MONTHS_PER_YEAR, round($monthlyForecast, 2));

        $actualMonthly = $this->bucketByFiscalMonth($data['monthly'], 'disbursed');

        return [
            'fiscal_year' => $fiscalYear,
            'organization_label' => $scope['label'] === 'all' ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์',
            'grain' => 'tracking',
            'scope' => $scope['label'],
            'total_allocated' => $totalAllocated,
            'labels' => self::MONTH_LABELS,
            'forecast_monthly' => $forecastMonthly,
            'actual_monthly' => $actualMonthly,
            'forecast_cumulative' => $this->runningSum($forecastMonthly),
            'actual_cumulative' => $this->runningSum($actualMonthly),
            'data_source' => 'tracking',
            'as_of_date' => null,
        ];
    }

    /**
     * Requested vs approved totals for one year + approval rate + org breakdown.
     *
     * @param array<string,mixed> $user
     * @return array{
     *   scope:string, fiscal_year:int, organization_label:string, grain:string,
     *   data_source:string, as_of_date:null,
     *   requested:float, approved:float, approval_rate:float,
     *   approval_rate_status:string,
     *   by_org: array<int,array{org_name:string, requested:float, approved:float}>
     * }
     */
    public function requestVsApproved(array $user, int $fiscalYear): array
    {
        $scope = $this->requestsScope($user);

        $totals = $this->repo->requestVsApprovedTotals($fiscalYear, $scope['filter']);
        $requested = (float) ($totals['requested'] ?? 0);
        $approved = (float) ($totals['approved'] ?? 0);

        $byOrg = array_map(
            static fn (array $row): array => [
                'org_name' => (string) ($row['org_name'] ?? 'ไม่ระบุ'),
                'requested' => (float) ($row['requested'] ?? 0),
                'approved' => (float) ($row['approved'] ?? 0),
            ],
            $this->repo->requestVsApprovedByOrg($fiscalYear, $scope['filter'])
        );

        return [
            'scope' => $scope['label'],
            'fiscal_year' => $fiscalYear,
            'organization_label' => $scope['label'] === 'all' ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์',
            'grain' => 'request',
            'data_source' => 'tracking',
            'as_of_date' => null,
            'requested' => $requested,
            'approved' => $approved,
            'approval_rate' => $requested > 0 ? round($approved / $requested * 100, 1) : 0.0,
            'approval_rate_status' => self::percentStatus($requested, $approved),
            'by_org' => $byOrg,
        ];
    }

    // ---- dimension builders ------------------------------------------------

    /**
     * Years from trackings, plus (unless tracking is forced) years that only
     * have snapshots. A year with snapshots in scope reports the latest YTD
     * stock; the merged list keeps the newest 5 years.
     *
     * @param array{sql:string, params:array<int,mixed>} $filter
     * @param list<int>|null $orgIds
     * @return array<int,array{fiscal_year:int, budget:float, disbursed:float, data_source:string, as_of_date:?string}>
     */
    private function yearRows(array $filter, ?array $orgIds, ?string $source): array
    {
        $trackingByYear = [];
        foreach ($this->repo->yearlyComparison($filter, null) as $row) {
            $trackingByYear[(int) $row['fiscal_year']] = $row;
        }

        $years = array_keys($trackingByYear);
        if ($source !== 'tracking') {
            $years = array_merge($years, $this->snapshotRepo->availableFiscalYears($orgIds));
        }
        $years = array_values(array_unique(array_map('intval', $years)));
        rsort($years);
        $years = array_slice($years, 0, self::YEAR_ROW_LIMIT);

        $rows = [];
        foreach ($years as $year) {
            if ($this->snapshotService->shouldUseSnapshots($year, $orgIds, $source)) {
                $summary = $this->snapshotService->summary($year, $orgIds);
                $rows[] = [
                    'fiscal_year' => $year,
                    'budget' => (float) $summary['total_budget'],
                    'disbursed' => (float) $summary['disbursed'],
                    'data_source' => 'snapshot',
                    'as_of_date' => $summary['as_of_date'],
                ];
                continue;
            }
            if (!isset($trackingByYear[$year])) {
                continue;
            }
            $rows[] = [
                'fiscal_year' => $year,
                'budget' => (float) $trackingByYear[$year]['budget'],
                'disbursed' => (float) $trackingByYear[$year]['disbursed'],
                'data_source' => 'tracking',
                'as_of_date' => null,
            ];
        }

        return $rows;
    }

    /**
     * Quarter budget is the net stock at the quarter's last available
     * snapshot; quarter disbursed is the YTD delta (BudgetSnapshotService's
     * quarter-end rule). Tracking path unchanged.
     *
     * @param array{sql:string, params:array<int,mixed>} $filter
     * @param list<int>|null $orgIds
     * @return array<int,array{label:string, budget:float, disbursed:float}>
     */
    private function quarterRows(int $fiscalYear, array $filter, ?array $orgIds, bool $useSnapshots): array
    {
        $rows = [];

        if ($useSnapshots) {
            $series = $this->snapshotService->monthlySeries($fiscalYear, $orgIds);
            foreach ($series['quarterly'] as $index => $quarter) {
                $rows[] = [
                    'label' => self::QUARTER_LABELS[$index],
                    'budget' => (float) $quarter['budget'],
                    'disbursed' => (float) $quarter['disbursed'],
                ];
            }

            return $rows;
        }

        $row = $this->repo->quarterlyComparison($fiscalYear, $filter);
        for ($q = 1; $q <= 4; $q++) {
            $rows[] = [
                'label' => self::QUARTER_LABELS[$q - 1],
                'budget' => (float) ($row["budget_q{$q}"] ?? 0),
                'disbursed' => (float) ($row["disbursed_q{$q}"] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * 12 buckets in fiscal-month order (Oct → Sep), filling missing months.
     * Snapshot months pair the disbursed delta with the month's net budget
     * stock; tracking months keep the summed flows.
     *
     * @param array{sql:string, params:array<int,mixed>} $filter
     * @param list<int>|null $orgIds
     * @return array<int,array{label:string, budget:float, disbursed:float}>
     */
    private function monthRows(int $fiscalYear, array $filter, ?array $orgIds, bool $useSnapshots): array
    {
        if ($useSnapshots) {
            $series = $this->snapshotService->monthlySeries($fiscalYear, $orgIds);
            $rows = [];
            for ($i = 0; $i < self::MONTHS_PER_YEAR; $i++) {
                $rows[] = [
                    'label' => self::MONTH_LABELS[$i],
                    'budget' => (float) $series['cumulative_budget'][$i],
                    'disbursed' => (float) $series['deltas'][$i],
                ];
            }

            return $rows;
        }

        $monthly = $this->repo->monthlyComparison($fiscalYear, $filter);
        $budget = $this->bucketByFiscalMonth($monthly, 'budget');
        $disbursed = $this->bucketByFiscalMonth($monthly, 'disbursed');

        $rows = [];
        for ($i = 0; $i < self::MONTHS_PER_YEAR; $i++) {
            $rows[] = [
                'label' => self::MONTH_LABELS[$i],
                'budget' => $budget[$i],
                'disbursed' => $disbursed[$i],
            ];
        }

        return $rows;
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * Fold record_month-keyed rows into 12 floats ordered Oct→Sep.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return list<float>
     */
    private function bucketByFiscalMonth(array $rows, string $valueKey): array
    {
        $data = array_fill(0, self::MONTHS_PER_YEAR, 0.0);
        foreach ($rows as $row) {
            $month = isset($row['record_month']) ? (int) $row['record_month'] : 0;
            if ($month < 1 || $month > 12) {
                continue; // NULL / malformed month bucket — excluded
            }
            $index = ($month - self::FISCAL_START_MONTH + 12) % 12;
            $data[$index] += (float) ($row[$valueKey] ?? 0);
        }

        return $data;
    }

    private static function percentStatus(float $denominator, float $numerator): string
    {
        if ($denominator <= 0) {
            return 'unavailable';
        }

        return $numerator > 0 && ($numerator / $denominator * 100) < 0.01 ? 'below_threshold' : 'ok';
    }

    /**
     * @param list<float> $series
     * @return list<float>
     */
    private function runningSum(array $series): array
    {
        $cumulative = [];
        $running = 0.0;
        foreach ($series as $value) {
            $running += $value;
            $cumulative[] = round($running, 2);
        }

        return $cumulative;
    }

    /**
     * Build the org-scope fragment for budget_trackings (organization_id) and
     * the 'all' vs 'subtree' label the SPA shows.
     *
     * @param array<string,mixed> $user
     * @return array{filter: array{sql:string, params:array<int,mixed>}, label:string}
     */
    private function trackingsScope(array $user): array
    {
        return $this->buildScope($user, self::TRACKINGS_ORG_COLUMN);
    }

    /**
     * @param array<string,mixed> $user
     * @return array{filter: array{sql:string, params:array<int,mixed>}, label:string}
     */
    private function requestsScope(array $user): array
    {
        return $this->buildScope($user, self::REQUESTS_ORG_COLUMN);
    }

    /**
     * @param array<string,mixed> $user
     * @return array{filter: array{sql:string, params:array<int,mixed>}, label:string}
     */
    private function buildScope(array $user, string $column): array
    {
        $filter = $this->scopeResolver->orgScopeFilter($user, $column);

        // '1=1' = admin / has-all → unrestricted ('all'); anything else (an
        // IN(...) subtree clause OR the deny-all '1=0') is a scoped view.
        $label = $filter['sql'] === '1=1' ? 'all' : 'subtree';

        return ['filter' => $filter, 'label' => $label];
    }
}
