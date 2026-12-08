<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetExecutionRepository;
use App\Repositories\BudgetSnapshotRepository;
use App\Services\AccessScopeResolver;

/**
 * Budget-execution report orchestration for the SPA.
 *
 * Ports the legacy App\Controllers\BudgetExecutionController::index() logic into
 * the layered Repository → Service → Api Controller style. The repository runs
 * the SQL; this service groups rows by project, derives KPI figures, and shapes
 * the response (stats + project/activity breakdown + two ranked charts).
 *
 * Spending convention: total_used = disbursed + po + pending — the same
 * definition the SPA DashboardService already shows users, so this report's
 * headline numbers agree with the dashboard. Grand-total stats are summed from
 * the breakdown (not a separate query), so the header always equals Σ(rows).
 */
final class BudgetExecutionService
{
    private const CHART_TOP_PROJECTS = 5;
    private const ORG_CHART_LIMIT = 6;
    private const OTHERS_LABEL = 'อื่นๆ';
    private const UNNAMED_LABEL = 'ไม่ระบุ';
    // Unassigned activities (activity.project_id NULL / project deleted)
    // form one explicit group keyed by a sentinel id so they are not dropped.
    private const UNASSIGNED_PROJECT_ID = 0;
    private const UNASSIGNED_PROJECT_LABEL = 'ไม่ได้เชื่อมโปรเจกต์';

    /** Money + quarter columns accumulated from activity rows up to the project. */
    private const SUM_KEYS = [
        'allocated', 'allocated_pba', 'transfer', 'disbursed', 'po', 'pending', 'q1', 'q2', 'q3', 'q4',
    ];

    public function __construct(
        private readonly BudgetExecutionRepository $repo = new BudgetExecutionRepository(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
        private readonly BudgetSnapshotRepository $snapshotRepo = new BudgetSnapshotRepository(),
    ) {}

    /**
     * Full execution report for one fiscal year (Buddhist era), optionally
     * scoped to a single organization.
     *
     * When `$user` is given the report is constrained to the caller's RBAC org
     * subtree (AccessScopeResolver::orgScopeFilter) and an explicit `$orgId`
     * outside that subtree denies the whole report; admins / 'all' grants see
     * everything. `$user = null` (legacy callers / tests) is unrestricted.
     *
     * A year with activity_item snapshots in scope is read from the latest
     * cumulative rows (quarter splits from quarter-end deltas); otherwise the
     * tracking chain is unchanged. ?source=tracking forces the tracking path.
     *
     * @return array|null null = caller denied (org outside scope / no scope)
     */
    public function report(
        int $fiscalYear,
        ?int $orgId,
        ?array $user = null,
        ?string $source = null,
        ?string $asOfDate = null,
    ): ?array {
        $scope = $this->scopeFor($user, $orgId);
        if ($scope['denied']) {
            return null;
        }
        $filter = $scope['filter'];

        $orgIds = $filter === null ? null : AccessScopeResolver::orgIdsFromFilter($filter);
        if ($orgId !== null) {
            // An explicit org narrows the snapshot lookup even for an
            // unrestricted caller.
            $orgIds = [$orgId];
        }
        // Only activity-grained snapshots can rebuild the per-activity shape;
        // a year with just org_total rows keeps the tracking path rather than
        // inventing an org-level report the SPA does not render.
        $useSnapshots = $this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source, 'activity_item');

        $rows = $useSnapshots
            ? $this->snapshotBreakdownRows($fiscalYear, $orgId, $this->snapshotScopeFilter($orgIds), $asOfDate)
            : $this->repo->breakdownRows($fiscalYear, $orgId, $filter);

        $grouped = [];
        foreach ($rows as $row) {
            $pid = $row['project_id'] === null
                ? self::UNASSIGNED_PROJECT_ID
                : (int) $row['project_id'];
            if (!isset($grouped[$pid])) {
                $grouped[$pid] = $this->newProject($pid, $row);
            }
            // The project row spans every organization under it; a single
            // org name would mislabel the combined total (H4).
            $grouped[$pid]['org_names'][(string) $row['org_name']] = true;
            $grouped[$pid]['organization_ids'][(int) $row['organization_id']] = true;

            $money = $this->moneyFrom($row);
            $grouped[$pid]['activities'][] = array_merge(
                [
                    'activity_id' => (int) $row['activity_id'],
                    'activity_name' => (string) $row['activity_name'],
                    'organization_id' => (int) $row['organization_id'],
                    'org_name' => (string) $row['org_name'],
                ],
                $money,
                $this->derive($money),
                // Tracking rows carry neither: the keys stay present (null)
                // so the SPA and the xlsx export read one shape.
                [
                    'allocated_pba' => $row['allocated_pba'] ?? null,
                    'as_of_date' => $row['as_of_date'] ?? null,
                ],
            );

            foreach (self::SUM_KEYS as $key) {
                $grouped[$pid][$key] += $money[$key];
            }
        }

        $projects = array_map([$this, 'finalizeProject'], array_values($grouped));
        usort($projects, static fn (array $a, array $b): int => $b['allocated'] <=> $a['allocated']);

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $orgId,
            'data_source' => $useSnapshots ? 'snapshot' : 'tracking',
            'as_of_date' => $useSnapshots
                ? $this->snapshotRepo->latestDate($fiscalYear, $orgIds, $asOfDate, 'activity_item')
                : null,
            'stats' => $this->grandTotals($projects),
            'projects' => $projects,
            'category_chart' => $this->categoryChart($projects),
            // Derived from the same rows as the table for a snapshot year, so
            // the chart can never disagree with (or empty out ahead of) it.
            'org_chart' => $useSnapshots ? $this->snapshotOrgChart($rows) : $this->orgChart($fiscalYear, $orgId, $filter),
        ];
    }

    /** Distinct fiscal years that have disbursement data, newest first. */
    public function availableYears(): array
    {
        return $this->repo->availableYears();
    }

    /**
     * Flat per-activity rows for the xlsx export. Denial propagates from
     * report() (null) so /export can never widen what /report hides.
     *
     * Tracking rows export '' for allocated_pba and as_of_date (no such
     * figures exist for monthly flows).
     *
     * @return array<int,array<string,mixed>>|null null = caller denied
     */
    public function exportRows(
        int $fiscalYear,
        ?int $orgId,
        ?array $user = null,
        ?string $source = null,
        ?string $asOfDate = null,
    ): ?array {
        $report = $this->report($fiscalYear, $orgId, $user, $source, $asOfDate);
        if ($report === null) {
            return null;
        }

        $rows = [];
        foreach ($report['projects'] as $project) {
            foreach ($project['activities'] as $activity) {
                $rows[] = [
                    // The activity's own organization: a project row can span
                    // several orgs, and the export must not reuse the first (H4).
                    'org_name' => $activity['org_name'],
                    'allocated_pba' => $activity['allocated_pba'] ?? '',
                    'as_of_date' => $activity['as_of_date'] ?? '',
                    'project_name' => $project['project_name'],
                    'activity_name' => $activity['activity_name'],
                    'allocated' => $activity['allocated'],
                    'transfer' => $activity['transfer'],
                    'net_budget' => $activity['net_budget'],
                    'disbursed' => $activity['disbursed'],
                    'po' => $activity['po'],
                    'pending' => $activity['pending'],
                    'total_used' => $activity['total_used'],
                    'balance' => $activity['balance'],
                    'used_percent' => $activity['used_percent'],
                ];
            }
        }

        return $rows;
    }

    /** @param array<string,mixed> $row */
    private function newProject(int $pid, array $row): array
    {
        $project = [
            'project_id' => $pid,
            'project_name' => $row['project_name'] !== null && $row['project_name'] !== ''
                ? (string) $row['project_name']
                : self::UNASSIGNED_PROJECT_LABEL,
            'org_names' => [],
            'organization_ids' => [],
            'activities' => [],
        ];
        foreach (self::SUM_KEYS as $key) {
            $project[$key] = 0.0;
        }

        return $project;
    }

    /** @param array<string,mixed> $project */
    private function finalizeProject(array $project): array
    {
        $money = [];
        foreach (self::SUM_KEYS as $key) {
            $money[$key] = (float) $project[$key];
        }
        $orgNames = array_keys($project['org_names']);
        $orgIds = array_keys($project['organization_ids']);

        return array_merge(
            [
                'project_id' => $project['project_id'],
                'project_name' => $project['project_name'],
                // One org keeps its name; several orgs are stated explicitly so
                // the combined total is never labeled with a single one (H4).
                'org_name' => count($orgNames) === 1
                    ? $orgNames[0]
                    : implode(', ', $orgNames),
                'organization_id' => count($orgIds) === 1 ? (int) $orgIds[0] : null,
            ],
            $money,
            $this->derive($money),
            ['activities' => $project['activities']],
        );
    }

    /** @param array<string,mixed> $row */
    private function moneyFrom(array $row): array
    {
        return [
            'allocated' => (float) $row['allocated'],
            'allocated_pba' => (float) ($row['allocated_pba'] ?? 0),
            'transfer' => (float) $row['transfer'],
            'disbursed' => (float) $row['disbursed'],
            'po' => (float) $row['po'],
            'pending' => (float) $row['pending'],
            'q1' => (float) $row['q1'],
            'q2' => (float) $row['q2'],
            'q3' => (float) $row['q3'],
            'q4' => (float) $row['q4'],
        ];
    }

    /**
     * Derive net budget / used / balance / used% from raw money components.
     *
     * @param array<string,float> $m
     * @return array{net_budget:float,total_used:float,balance:float,used_percent:float}
     */
    private function derive(array $m): array
    {
        $net = $m['allocated'] + $m['transfer'];
        $used = $m['disbursed'] + $m['po'] + $m['pending'];

        return [
            'net_budget' => $net,
            'total_used' => $used,
            'balance' => $net - $used,
            'used_percent' => $net > 0 ? round($used / $net * 100, 1) : 0.0,
        ];
    }

    /** @param array<int,array<string,mixed>> $projects */
    private function grandTotals(array $projects): array
    {
        $allocated = $allocatedPba = $transfer = $disbursed = $po = $pending = 0.0;
        foreach ($projects as $p) {
            $allocated += $p['allocated'];
            $allocatedPba += $p['allocated_pba'];
            $transfer += $p['transfer'];
            $disbursed += $p['disbursed'];
            $po += $p['po'];
            $pending += $p['pending'];
        }

        $net = $allocated + $transfer;
        $used = $disbursed + $po + $pending;

        return [
            'allocated' => $allocated,
            'allocated_pba' => $allocatedPba,
            'transfer' => $transfer,
            'total_budget' => $net,
            'disbursed' => $disbursed,
            'pending' => $pending,
            'po' => $po,
            'total_used' => $used,
            'remaining' => $net - $used,
            'used_percent' => $net > 0 ? round($used / $net * 100, 1) : 0.0,
        ];
    }

    /**
     * Top-N projects by allocated + an "อื่นๆ" bucket for the remainder.
     * Expects $projects already sorted by allocated DESC.
     *
     * @param array<int,array<string,mixed>> $projects
     * @return array{labels:list<string>,values:list<float>}
     */
    private function categoryChart(array $projects): array
    {
        $top = array_slice($projects, 0, self::CHART_TOP_PROJECTS);
        $rest = array_slice($projects, self::CHART_TOP_PROJECTS);

        $labels = array_map(
            static fn (array $p): string => $p['project_name'] !== '' ? $p['project_name'] : self::UNNAMED_LABEL,
            $top,
        );
        $values = array_map(static fn (array $p): float => (float) $p['allocated'], $top);

        $othersSum = array_reduce($rest, static fn (float $c, array $p): float => $c + (float) $p['allocated'], 0.0);
        if ($othersSum > 0) {
            $labels[] = self::OTHERS_LABEL;
            $values[] = $othersSum;
        }

        return ['labels' => array_values($labels), 'values' => array_values($values)];
    }

    /**
     * Org-scope fragment for budget_monthly_snapshots.
     *
     * scopeFor() builds its fragment with the tracking query's `ds.` alias,
     * which does not exist on the snapshot table; passing it through would
     * raise "no such column: ds.organization_id" for every scoped user.
     *
     * @param list<int>|null $orgIds
     * @return array{sql:string,params:array<int,mixed>}|null
     */
    private function snapshotScopeFilter(?array $orgIds): ?array
    {
        if ($orgIds === null) {
            return null;
        }
        if ($orgIds === []) {
            return ['sql' => '1=0', 'params' => []];
        }

        return [
            'sql' => 'organization_id IN (' . implode(',', array_fill(0, count($orgIds), '?')) . ')',
            'params' => array_map('intval', $orgIds),
        ];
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
     * @param array{sql:string,params:array<int,mixed>}|null $filter
     * @return array<int,array<string,mixed>>
     */
    private function snapshotBreakdownRows(int $fiscalYear, ?int $orgId, ?array $filter, ?string $asOfDate): array
    {
        $latest = $this->snapshotRepo->latestActivityBreakdown($fiscalYear, $orgId, $filter, $asOfDate);
        if ($latest === []) {
            return [];
        }

        $names = $this->repo->snapshotDisplayNames(
            array_map(static fn (array $r): int => (int) ($r['organization_id'] ?? 0), $latest),
            array_map(static fn (array $r): int => (int) ($r['activity_id'] ?? 0), $latest),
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
                    'transfer' => 0.0,
                    'disbursed' => 0.0,
                    'po' => 0.0,
                    'pending' => 0.0,
                    'as_of_date' => (string) $row['as_of_date'],
                ];
            }
            $aggregated[$grain]['allocated_pba'] += (float) $row['allocated_pba'];
            $aggregated[$grain]['allocated'] += (float) $row['allocated_received'];
            $aggregated[$grain]['transfer'] += (float) $row['transfer'];
            $aggregated[$grain]['disbursed'] += (float) $row['disbursed'];
            $aggregated[$grain]['po'] += (float) $row['po_commitment'];
            $aggregated[$grain]['pending'] += (float) $row['pending'];
            if ((string) $row['as_of_date'] > $aggregated[$grain]['as_of_date']) {
                $aggregated[$grain]['as_of_date'] = (string) $row['as_of_date'];
            }
        }

        $quarters = $this->snapshotQuarterSplits(
            $this->snapshotRepo->activityRows($fiscalYear, $orgId, $filter, $asOfDate),
            $names,
        );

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
            $month = $this->monthOf((string) $row['snapshot_date']);
            if ($month === null) {
                continue;
            }
            [$grain] = $this->reportGrain($row, $names);
            $lowerGrain = implode('|', [
                $row['plan_id'] ?? -1,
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
                        $ytd += (float) $latest['disbursed'];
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
    private function snapshotOrgChart(array $rows): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $key = (int) $row['organization_id'];
            $totals[$key]['name'] = (string) $row['org_name'];
            $totals[$key]['allocated'] = ($totals[$key]['allocated'] ?? 0.0) + (float) $row['allocated'];
        }
        uasort($totals, static fn (array $a, array $b): int => $b['allocated'] <=> $a['allocated']);
        $top = array_slice($totals, 0, self::ORG_CHART_LIMIT);

        return [
            'labels' => array_values(array_map(static fn (array $r): string => $r['name'], $top)),
            'values' => array_values(array_map(static fn (array $r): float => (float) $r['allocated'], $top)),
        ];
    }

    /** Integer calendar month of a YYYY-MM-DD string, or null. */
    private function monthOf(string $date): ?int
    {
        if (preg_match('/^\d{4}-(\d{2})-\d{2}$/', $date, $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * Resolve the caller's report scope: denied (org outside granted subtree,
     * or '1=0' no-scope-at-all), unrestricted (admin / 'all' grant → no filter),
     * or a filter fragment constraining queries to the granted org ids.
     *
     * @param array<string,mixed>|null $user
     * @return array{denied:bool, filter:?array{sql:string,params:array<int,mixed>}}
     */
    private function scopeFor(?array $user, ?int $orgId): array
    {
        if ($user === null) {
            return ['denied' => false, 'filter' => null];
        }

        $filter = $this->scopeResolver->orgScopeFilter($user, 'ds.organization_id');
        if ($filter['sql'] === '1=0') {
            return ['denied' => true, 'filter' => null];
        }
        if ($filter['sql'] === '1=1') {
            return ['denied' => false, 'filter' => null];
        }
        if ($orgId !== null && !in_array($orgId, array_map(static fn ($v) => (int) $v, $filter['params']), true)) {
            return ['denied' => true, 'filter' => null];
        }

        return ['denied' => false, 'filter' => $filter];
    }

    /** @return array{labels:list<string>,values:list<float>} */
    private function orgChart(int $fiscalYear, ?int $orgId, ?array $filter): array
    {
        $rows = $this->repo->orgTotals($fiscalYear, $orgId, self::ORG_CHART_LIMIT, $filter);

        return [
            'labels' => array_map(static fn (array $r): string => (string) $r['name'], $rows),
            'values' => array_map(static fn (array $r): float => (float) $r['allocated'], $rows),
        ];
    }
}
