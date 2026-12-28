<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetExecutionRepository;
use App\Repositories\ReportSettingRepository;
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
        'allocated', 'allocated_pba', 'act_returned', 'transfer', 'disbursed', 'po', 'pending',
        'q1', 'q2', 'q3', 'q4',
    ];

    private const DEFAULT_VIEW_SETTING = 'budget_view';

    public function __construct(
        private readonly BudgetExecutionRepository $repo = new BudgetExecutionRepository(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
        private readonly BudgetExecutionSnapshotBuilder $snapshotBuilder = new BudgetExecutionSnapshotBuilder(),
        private readonly ReportSettingRepository $settings = new ReportSettingRepository(),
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
     * $view (BudgetSnapshotViews) decides where money moved between units is shown.
     * It only matters for a year whose reports have such rows; null means the
     * default an admin has set.
     *
     * @param int|list<int>|null $orgId
     * @return array|null null = caller denied (org outside scope / no scope)
     */
    public function report(
        int $fiscalYear,
        int|array|null $orgId,
        ?array $user = null,
        ?string $source = null,
        ?string $asOfDate = null,
        ?string $view = null,
    ): ?array {
        $requestedIds = $this->normalizeOrgIds($orgId);
        $scope = $this->scopeResolver->resolveReportScope($user, null, 'ds.organization_id');
        if ($scope['denied']) {
            return null;
        }
        if ($requestedIds !== null && $scope['orgIds'] !== null) {
            foreach ($requestedIds as $id) {
                if (!in_array($id, $scope['orgIds'], true)) {
                    return null;
                }
            }
        }
        $filter = $scope['filter'];
        $orgIds = $requestedIds ?? $scope['orgIds'];

        $canSwitchView = $this->snapshotBuilder->canSwitchView($fiscalYear, $orgIds, $source);
        $defaultView = $canSwitchView ? $this->defaultView() : null;
        $view = $defaultView === null
            ? BudgetSnapshotViews::OWNER
            : $view ?? $this->initialView($fiscalYear, $orgIds, $defaultView);

        // Prefer activity_item snapshots; fall back to org_total snapshots when
        // no activity_item rows exist; otherwise use the tracking path.
        // F6: an explicit as_of_date pins the source to snapshots (the
        // builder decides; before the first snapshot its rows are empty).
        $snapshotScope = $this->snapshotBuilder->resolveScope($fiscalYear, $orgIds, $source, $asOfDate, $view);
        $useSnapshots = $snapshotScope !== null;

        $rows = $snapshotScope !== null
            ? $this->snapshotBuilder->breakdownRows($fiscalYear, $orgIds, $asOfDate, $snapshotScope, $view)
            : $this->repo->breakdownRows($fiscalYear, $requestedIds, $filter);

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
        // A unit that only spends transferred money was allocated nothing itself.
        $rankKey = $view === BudgetSnapshotViews::SPENDER ? 'net_budget' : 'allocated';
        usort($projects, static fn (array $a, array $b): int => $b[$rankKey] <=> $a[$rankKey]);

        if ($requestedIds === null) {
            $organizationLabel = $scope['orgIds'] === null ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์';
        } elseif (count($requestedIds) === 1) {
            $organizationLabel = $this->organizationLabel($projects, $requestedIds[0]);
        } else {
            $organizationLabel = 'หน่วยงานที่เลือก (' . count($requestedIds) . ' หน่วยงาน)';
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $requestedIds !== null && count($requestedIds) === 1 ? $requestedIds[0] : null,
            'organization_ids' => $requestedIds,
            'organization_label' => $organizationLabel,
            'grain' => $snapshotScope ?? 'activity',
            'data_source' => $useSnapshots ? 'snapshot' : 'tracking',
            'as_of_date' => $this->reportDate($rows, $snapshotScope, $fiscalYear, $orgIds, $asOfDate),
            'view' => $view,
            'can_switch_view' => $canSwitchView,
            'default_view' => $defaultView,
            'stats' => $this->grandTotals($projects),
            'projects' => $projects,
            'category_chart' => $this->categoryChart($projects, $rankKey),
            // Derived from the same rows as the table for a snapshot year, so
            // the chart can never disagree with (or empty out ahead of) it.
            'org_chart' => $useSnapshots ? $this->snapshotBuilder->orgChart($rows, $view) : $this->orgChart($fiscalYear, $requestedIds, $filter),
        ];
    }

    /** The view the report opens with; an unknown stored value falls back to the owner. */
    public function defaultView(): string
    {
        $stored = $this->settings->get(self::DEFAULT_VIEW_SETTING);

        return in_array($stored, BudgetSnapshotViews::ALL, true) ? (string) $stored : BudgetSnapshotViews::OWNER;
    }

    public function setDefaultView(string $view, int $userId): void
    {
        if (!in_array($view, BudgetSnapshotViews::ALL, true)) {
            throw new \InvalidArgumentException('Unknown budget view');
        }
        $this->settings->set(self::DEFAULT_VIEW_SETTING, $view, $userId);
    }

    /**
     * Units that own no budget (provincial offices) would open an empty report in the
     * owner view, so they start with the spender view.
     *
     * @param list<int>|null $orgIds
     */
    private function initialView(int $fiscalYear, ?array $orgIds, string $defaultView): string
    {
        return $this->snapshotBuilder->ownsBudget($fiscalYear, $orgIds)
            ? $defaultView
            : BudgetSnapshotViews::SPENDER;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param list<int>|null $orgIds
     */
    private function reportDate(array $rows, ?string $scope, int $fiscalYear, ?array $orgIds, ?string $asOfDate): ?string
    {
        if ($scope === null) {
            return null;
        }
        if ($scope === 'org_total' && $rows !== []) {
            return (string) max(array_column($rows, 'as_of_date'));
        }

        return $this->snapshotBuilder->latestDate($fiscalYear, $orgIds, $asOfDate, $scope);
    }

    /** Distinct fiscal years that have disbursement data, newest first. */
    public function availableYears(): array
    {
        return $this->repo->availableYears();
    }

    /**
     * Flat per-activity rows for the xlsx export, plus the report's data
     * source and close-of-period date so the file can state its provenance.
     * Denial propagates from report() (null) so /export can never widen what
     * /report hides.
     *
     * Tracking rows export '' for allocated_pba and as_of_date (no such
     * figures exist for monthly flows).
     *
     * @param int|list<int>|null $orgId
     * @return array{rows:array<int,array<string,mixed>>,data_source:string,as_of_date:?string,view:?string}|null
     *         null = caller denied; view null = the year has only one view
     */
    public function exportReport(
        int $fiscalYear,
        int|array|null $orgId,
        ?array $user = null,
        ?string $source = null,
        ?string $asOfDate = null,
        ?string $view = null,
    ): ?array {
        $report = $this->report($fiscalYear, $orgId, $user, $source, $asOfDate, $view);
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
                    'act_returned' => $activity['act_returned'],
                    'transfer' => $activity['transfer'],
                    'net_budget' => $activity['net_budget'],
                    'disbursed' => $activity['disbursed'],
                    'po' => $activity['po'],
                    'pending' => $activity['pending'],
                    'total_used' => $activity['total_used'],
                    'balance' => $activity['balance'],
                    'balance_negative' => $activity['balance_negative'],
                    'remaining_negative' => $activity['remaining_negative'],
                    'used_percent' => $activity['used_percent'],
                    'used_percent_status' => $activity['used_percent_status'],
                ];
            }
        }

        return [
            'rows' => $rows,
            'data_source' => (string) $report['data_source'],
            'as_of_date' => $report['as_of_date'],
            'view' => $report['can_switch_view'] ? (string) $report['view'] : null,
        ];
    }

    /**
     * @param int|list<int>|null $orgId
     * @return array<int,array<string,mixed>>|null null = caller denied
     */
    public function exportRows(
        int $fiscalYear,
        int|array|null $orgId,
        ?array $user = null,
        ?string $source = null,
        ?string $asOfDate = null,
    ): ?array {
        $report = $this->exportReport($fiscalYear, $orgId, $user, $source, $asOfDate);

        return $report === null ? null : $report['rows'];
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
            // Tracking rows have no such column.
            'act_returned' => (float) ($row['act_returned'] ?? 0),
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
     * @return array{net_budget:float,total_used:float,balance:float,used_percent:float,used_percent_status:string,balance_negative:bool,remaining_negative:bool}
     */
    private function derive(array $m): array
    {
        $net = $m['allocated'] + $m['act_returned'] + $m['transfer'];
        $used = $m['disbursed'] + $m['po'] + $m['pending'];
        $balance = $net - $used;

        return [
            'net_budget' => $net,
            'total_used' => $used,
            'balance' => $balance,
            'remaining_negative' => $balance < 0,
            'balance_negative' => $balance < 0,
            'used_percent' => $net > 0 ? round($used / $net * 100, 1) : 0.0,
            'used_percent_status' => self::percentStatus($net, $used),
        ];
    }

    private static function percentStatus(float $denominator, float $numerator): string
    {
        if ($denominator <= 0) {
            return 'unavailable';
        }

        return $numerator > 0 && ($numerator / $denominator * 100) < 0.01 ? 'below_threshold' : 'ok';
    }

    /** @param array<int,array<string,mixed>> $projects */
    private function organizationLabel(array $projects, int $orgId): string
    {
        foreach ($projects as $project) {
            foreach ($project['activities'] as $activity) {
                if ((int) $activity['organization_id'] === $orgId && (string) $activity['org_name'] !== '') {
                    return (string) $activity['org_name'];
                }
            }
            if ($project['organization_id'] === $orgId && (string) $project['org_name'] !== '') {
                return (string) $project['org_name'];
            }
        }

        return 'หน่วยงานที่เลือก';
    }

    /** @param array<int,array<string,mixed>> $projects */
    private function grandTotals(array $projects): array
    {
        // Rounded because summing floats leaves dust: transfers that cancel out must
        // read 0, not -0.00.
        $money = [];
        foreach (['allocated', 'allocated_pba', 'act_returned', 'transfer', 'disbursed', 'pending', 'po'] as $key) {
            $money[$key] = round(array_sum(array_column($projects, $key)), 2) + 0.0;
        }
        $derived = $this->derive($money);

        return $money + [
            'total_budget' => $derived['net_budget'],
            'total_used' => $derived['total_used'],
            'remaining' => $derived['balance'],
            'remaining_negative' => $derived['remaining_negative'],
            'used_percent' => $derived['used_percent'],
            'used_percent_status' => $derived['used_percent_status'],
        ];
    }

    /**
     * Top-N projects by $rankKey + an "อื่นๆ" bucket for the remainder.
     * Expects $projects already sorted by $rankKey DESC.
     *
     * @param array<int,array<string,mixed>> $projects
     * @return array{labels:list<string>,values:list<float>}
     */
    private function categoryChart(array $projects, string $rankKey): array
    {
        $top = array_slice($projects, 0, self::CHART_TOP_PROJECTS);
        $rest = array_slice($projects, self::CHART_TOP_PROJECTS);

        $labels = array_map(
            static fn (array $p): string => $p['project_name'] !== '' ? $p['project_name'] : self::UNNAMED_LABEL,
            $top,
        );
        $values = array_map(static fn (array $p): float => (float) $p[$rankKey], $top);

        $othersSum = array_reduce($rest, static fn (float $c, array $p): float => $c + (float) $p[$rankKey], 0.0);
        if ($othersSum > 0) {
            $labels[] = self::OTHERS_LABEL;
            $values[] = $othersSum;
        }

        return ['labels' => array_values($labels), 'values' => array_values($values)];
    }

    /**
     * @param int|list<int>|null $orgId
     * @return list<int>|null
     */
    private function normalizeOrgIds(int|array|null $orgId): ?array
    {
        if (is_array($orgId)) {
            $ids = array_values(array_unique(array_map('intval', $orgId)));
            return $ids === [] ? null : $ids;
        }

        return $orgId !== null ? [$orgId] : null;
    }

    /**
     * @param int|list<int>|null $orgId
     * @return array{labels:list<string>,values:list<float>}
     */
    private function orgChart(int $fiscalYear, int|array|null $orgId, ?array $filter): array
    {
        $rows = $this->repo->orgTotals($fiscalYear, $orgId, self::ORG_CHART_LIMIT, $filter);

        return [
            'labels' => array_map(static fn (array $r): string => (string) $r['name'], $rows),
            'values' => array_map(static fn (array $r): float => (float) $r['allocated'], $rows),
        ];
    }
}
