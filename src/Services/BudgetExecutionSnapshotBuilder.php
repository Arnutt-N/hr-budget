<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetExecutionRepository;
use App\Repositories\BudgetSnapshotRepository;

/**
 * Snapshot branch of the budget-execution report: rebuilds the per-activity
 * breakdown (and the org chart) from cumulative activity_item snapshots, in
 * exactly the row shape BudgetExecutionRepository::breakdownRows() returns
 * for the tracking path. Extracted from BudgetExecutionService (HIGH-1) so
 * the tracking orchestration no longer carries the YTD/quarter-split rules.
 */
final class BudgetExecutionSnapshotBuilder
{
    private const ORG_CHART_LIMIT = 6;
    private const UNNAMED_LABEL = 'ไม่ระบุ';
    private const ORG_TOTAL_ACTIVITY_LABEL = 'ยอดรวมงบประมาณหน่วยงาน';

    public function __construct(
        private readonly BudgetExecutionRepository $repo = new BudgetExecutionRepository(),
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
        private readonly BudgetSnapshotRepository $snapshotRepo = new BudgetSnapshotRepository(),
    ) {}

    /**
     * Resolve which snapshot scope to read ('activity_item' first, then
     * 'org_total' fallback), or null when the tracking path should be used.
     *
     * Snapshots are used when rows exist and the caller did not force tracking, or
     * when an explicit as-of date pins the source (F6) while rows exist at any date.
     *
     * @param list<int>|null $orgIds
     */
    public function resolveScope(
        int $fiscalYear,
        ?array $orgIds,
        ?string $source,
        ?string $asOfDate,
        string $view = BudgetSnapshotViews::OWNER,
    ): ?string {
        if ($source === 'tracking') {
            return null;
        }

        foreach (['activity_item', 'org_total'] as $scope) {
            if ($this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source, $scope)) {
                return $scope;
            }
            if ($asOfDate !== null && $this->snapshotRepo->latestDate($fiscalYear, $orgIds, null, $scope) !== null) {
                return $scope;
            }
        }

        // A provincial office owns no budget, so it has no org_total row; what it
        // spends is still in the org-level reports.
        return $view === BudgetSnapshotViews::SPENDER && $this->snapshotRepo->hasRecipients($fiscalYear, $orgIds)
            ? 'org_total'
            : null;
    }

    /**
     * Whether the owner and spender views of this year differ for the caller.
     *
     * @param list<int>|null $orgIds
     */
    public function canSwitchView(int $fiscalYear, ?array $orgIds, ?string $source): bool
    {
        return $source !== 'tracking'
            && !$this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source, 'activity_item')
            && $this->snapshotRepo->hasRecipients($fiscalYear, $orgIds);
    }

    /** @param list<int>|null $orgIds */
    public function ownsBudget(int $fiscalYear, ?array $orgIds): bool
    {
        return $this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, null);
    }

    /**
     * Latest snapshot date in scope at/before $asOfDate,
     * or null when the year has no snapshot rows there.
     *
     * @param list<int>|null $orgIds
     */
    public function latestDate(int $fiscalYear, ?array $orgIds, ?string $asOfDate, string $scope = 'activity_item'): ?string
    {
        return $this->snapshotRepo->latestDate($fiscalYear, $orgIds, $asOfDate, $scope);
    }

    /**
     * Activity-grained report rows for a snapshot year, shaped exactly like
     * BudgetExecutionRepository::breakdownRows(): one row per
     * (project, activity, organization).
     *
     * Latest YTD totals come from the per-expense-grain latest rows; quarter
     * splits come from the year's history, summed the same way one level down
     * and then run through BudgetSnapshotService's quarter-end rule.
     *
     * @param list<int>|null $orgIds
     * @return array<int,array<string,mixed>>
     */
    public function breakdownRows(
        int $fiscalYear,
        ?array $orgIds,
        ?string $asOfDate,
        string $scope = 'activity_item',
        string $view = BudgetSnapshotViews::OWNER,
    ): array {
        if ($scope === 'org_total') {
            return $this->orgTotalBreakdownRows($fiscalYear, $orgIds, $asOfDate, $view);
        }

        // P1: one full-year scan feeds both the latest-grain aggregation and
        // the quarter splits (previously activityRows ran twice).
        $history = $this->snapshotRepo->activityRows(
            $fiscalYear,
            null,
            AccessScopeResolver::idsFilter($orgIds),
            $asOfDate,
        );
        if ($history === []) {
            return [];
        }
        $latest = $this->latestPerGrain($history);

        $names = $this->repo->snapshotDisplayNames(
            array_map(static fn (array $r): int => (int) ($r['organization_id'] ?? 0), $latest),
            array_map(static fn (array $r): int => (int) ($r['activity_id'] ?? 0), $latest),
            array_map(static fn (array $r): int => (int) ($r['project_id'] ?? 0), $latest),
        );

        $aggregated = [];
        foreach ($latest as $row) {
            [$grain, $projectId, $activityId] = $this->reportGrain($row, $names);
            if (!isset($aggregated[$grain])) {
                $aggregated[$grain] = [
                    'organization_id' => (int) ($row['organization_id'] ?? 0),
                    'project_id' => $projectId,
                    'activity_id' => $activityId,
                    'allocated_pba' => 0.0,
                    'allocated' => 0.0,
                    'act_returned' => 0.0,
                    'transfer' => 0.0,
                    'disbursed' => 0.0,
                    'po' => 0.0,
                    'pending' => 0.0,
                    'as_of_date' => (string) $row['as_of_date'],
                ];
            }
            $aggregated[$grain]['allocated_pba'] += (float) $row['allocated_pba'];
            $aggregated[$grain]['allocated'] += (float) $row['allocated_received'];
            $aggregated[$grain]['act_returned'] += (float) $row['act_returned'];
            $aggregated[$grain]['transfer'] += (float) $row['transfer'];
            $aggregated[$grain]['disbursed'] += (float) $row['disbursed'];
            $aggregated[$grain]['po'] += (float) $row['po_commitment'];
            $aggregated[$grain]['pending'] += (float) $row['pending'];
            if ((string) $row['as_of_date'] > $aggregated[$grain]['as_of_date']) {
                $aggregated[$grain]['as_of_date'] = (string) $row['as_of_date'];
            }
        }

        $quarters = $this->snapshotQuarterSplits($history, $names);

        $rows = [];
        foreach ($aggregated as $grain => $amounts) {
            $split = $quarters[$grain] ?? [0.0, 0.0, 0.0, 0.0];
            $rows[] = [
                'project_id' => $amounts['project_id'],
                'project_name' => $amounts['project_id'] === null
                    ? null
                    : ($names['projects'][$amounts['project_id']] ?? null),
                'activity_id' => $amounts['activity_id'],
                'activity_name' => $names['activities'][$amounts['activity_id']]['name'] ?? self::UNNAMED_LABEL,
                'organization_id' => $amounts['organization_id'],
                'org_name' => $names['organizations'][$amounts['organization_id']] ?? self::UNNAMED_LABEL,
                'allocated' => $amounts['allocated'],
                'act_returned' => $amounts['act_returned'],
                'transfer' => $amounts['transfer'],
                'disbursed' => $amounts['disbursed'],
                'po' => $amounts['po'],
                'pending' => $amounts['pending'],
                'q1' => $split[0],
                'q2' => $split[1],
                'q3' => $split[2],
                'q4' => $split[3],
                'allocated_pba' => $amounts['allocated_pba'],
                'as_of_date' => $amounts['as_of_date'],
            ];
        }

        return $rows;
    }

    /**
     * Org-level fallback rows when a year has org_total snapshots and no
     * activity_item snapshots. Each organization becomes one synthetic
     * project group (negative project_id) with one activity row.
     *
     * @param list<int>|null $orgIds
     * @return array<int,array<string,mixed>>
     */
    private function orgTotalBreakdownRows(int $fiscalYear, ?array $orgIds, ?string $asOfDate, string $view): array
    {
        $units = BudgetSnapshotViews::build($this->snapshotRepo->orgLevelRows($fiscalYear, $asOfDate), $view, $orgIds);
        if ($units === []) {
            return [];
        }
        $names = $this->repo->snapshotDisplayNames(array_keys($units), [], [])['organizations']
            + BudgetSnapshotViews::PSEUDO_UNIT_LABELS;

        $rows = [];
        foreach ($units as $unitId => $unit) {
            $split = [];
            $previous = 0.0;
            foreach ($this->snapshots->quarterEndValues($unit['ytd_by_month']) as $end) {
                $split[] = round($end - $previous, 2);
                $previous = $end;
            }

            $amounts = $unit['amounts'];
            $orgName = $names[$unitId] ?? self::UNNAMED_LABEL;
            $rows[] = [
                'project_id' => -$unitId,
                'project_name' => $orgName,
                'activity_id' => $unitId,
                'activity_name' => self::ORG_TOTAL_ACTIVITY_LABEL,
                'organization_id' => $unitId,
                'org_name' => $orgName,
                'allocated' => $amounts['allocated_received'],
                'act_returned' => $amounts['act_returned'],
                'transfer' => $amounts['transfer'],
                'disbursed' => $amounts['disbursed'],
                'po' => $amounts['po_commitment'],
                'pending' => $amounts['pending'],
                'q1' => $split[0],
                'q2' => $split[1],
                'q3' => $split[2],
                'q4' => $split[3],
                'allocated_pba' => $amounts['allocated_pba'],
                'as_of_date' => $unit['as_of_date'],
            ];
        }

        return $rows;
    }

    /**
     * Latest row per read grain (organization|plan|activity/project|activity|
     * expense_type|expense_item) — the same reduction
     * BudgetSnapshotRepository::latestActivityBreakdown applies, kept here so
     * breakdownRows scans the year once (P1).
     *
     * @param array<int,array<string,mixed>> $history
     * @return array<int,array<string,mixed>>
     */
    private function latestPerGrain(array $history): array
    {
        $latest = [];
        foreach ($history as $row) {
            $grain = BudgetSnapshotRepository::activityReadGrainKey($row);
            if (!isset($latest[$grain]) || (string) $row['snapshot_date'] > (string) $latest[$grain]['snapshot_date']) {
                $latest[$grain] = $row;
            }
        }

        // Mirror latestActivityBreakdown's output shape (as_of_date alias).
        $out = [];
        foreach ($latest as $row) {
            $row['as_of_date'] = (string) $row['snapshot_date'];
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Report grain (organization|project|activity) for one snapshot row. The
     * project follows the activity's catalog link, mirroring the tracking
     * path's LEFT JOIN projects ON activities.project_id.
     *
     * @param array<string,mixed> $row
     * @param array{organizations:array<int,string>,activities:array<int,array{name:string,project_id:?int}>,projects:array<int,string>} $names
     * @return array{0:string,1:?int,2:int}
     */
    private function reportGrain(array $row, array $names): array
    {
        $organizationId = (int) ($row['organization_id'] ?? 0);
        $activityId = (int) ($row['activity_id'] ?? 0);
        $projectId = $names['activities'][$activityId]['project_id'] ?? null;
        if ($projectId === null && $row['project_id'] !== null) {
            $projectId = (int) $row['project_id'];
        }

        return [$organizationId . '|' . ($projectId ?? -1) . '|' . $activityId, $projectId, $activityId];
    }

    /**
     * Quarter-end disbursed deltas per report grain. Each lower
     * (plan/expense) grain contributes its latest YTD row carried forward —
     * the same rule BudgetSnapshotRepository::monthlyOrgSeries() applies one
     * level up — and the deltas come from BudgetSnapshotService's quarter-end
     * rule. Without the carry-forward a lower grain with no row in a month
     * drops out of that month's stock and makes the next quarter's delta go
     * negative (or shrink), breaking q1..q4 == disbursed.
     *
     * @param array<int,array<string,mixed>> $history
     * @param array{organizations:array<int,string>,activities:array<int,array{name:string,project_id:?int}>,projects:array<int,string>} $names
     * @return array<string,list<float>> grain => [q1..q4]
     */
    private function snapshotQuarterSplits(array $history, array $names): array
    {
        // per report grain: per lower grain: month => latest row for the month
        $perGrain = [];
        foreach ($history as $row) {
            $month = BudgetSnapshotRepository::monthOf((string) $row['snapshot_date']);
            if ($month === null) {
                continue;
            }
            [$grain] = $this->reportGrain($row, $names);
            $lowerGrain = implode('|', [
                $row['plan_id'] ?? -1,
                $row['activity_id'] === null ? ($row['project_id'] ?? -1) : -1,
                $row['activity_id'] ?? -1,
                $row['expense_type_id'] ?? -1,
                $row['expense_item_id'] ?? -1,
            ]);
            $current = $perGrain[$grain][$lowerGrain][$month] ?? null;
            if ($current === null || (string) $row['snapshot_date'] > (string) $current['snapshot_date']) {
                $perGrain[$grain][$lowerGrain][$month] = $row;
            }
        }

        $splits = [];
        foreach ($perGrain as $grain => $lowerGrains) {
            // Fiscal months present anywhere in this grain, in Oct..Sep order.
            $months = [];
            foreach ($lowerGrains as $byMonth) {
                foreach (array_keys($byMonth) as $month) {
                    $months[$month] = ($month - 10 + 12) % 12;
                }
            }
            asort($months);

            $ytdByMonth = [];
            foreach ($months as $month => $index) {
                $ytd = 0.0;
                foreach ($lowerGrains as $byMonth) {
                    $latest = null;
                    $latestIndex = -1;
                    foreach ($byMonth as $lowerMonth => $row) {
                        $lowerIndex = ($lowerMonth - 10 + 12) % 12;
                        if ($lowerIndex <= $index && $lowerIndex > $latestIndex) {
                            $latest = $row;
                            $latestIndex = $lowerIndex;
                        }
                    }
                    if ($latest !== null) {
                        $ytd = (float) bcadd(
                            number_format($ytd, 2, '.', ''),
                            number_format((float) ($latest['disbursed'] ?? 0), 2, '.', ''),
                            2
                        );
                    }
                }
                $ytdByMonth[(int) $month] = $ytd;
            }

            $ends = $this->snapshots->quarterEndValues($ytdByMonth);
            $splits[$grain] = [];
            $previous = 0.0;
            foreach ($ends as $end) {
                $splits[$grain][] = round($end - $previous, 2);
                $previous = $end;
            }
        }

        return $splits;
    }

    /**
     * Org chart for a snapshot year, derived from the report rows so the
     * chart always agrees with the table (tracking years use orgTotals()).
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array{labels:list<string>,values:list<float>}
     */
    public function orgChart(array $rows, string $view = BudgetSnapshotViews::OWNER): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $key = (int) $row['organization_id'];
            $totals[$key]['name'] = (string) $row['org_name'];
            // A unit that only spends transferred money was allocated nothing itself.
            $amount = (float) $row['allocated'] + ($view === BudgetSnapshotViews::SPENDER
                ? (float) $row['act_returned'] + (float) $row['transfer']
                : 0.0);
            $totals[$key]['allocated'] = ($totals[$key]['allocated'] ?? 0.0) + $amount;
        }
        uasort($totals, static fn (array $a, array $b): int => $b['allocated'] <=> $a['allocated']);
        $top = array_slice($totals, 0, self::ORG_CHART_LIMIT);

        return [
            'labels' => array_values(array_map(static fn (array $r): string => $r['name'], $top)),
            'values' => array_values(array_map(static fn (array $r): float => (float) $r['allocated'], $top)),
        ];
    }

}
