<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetSnapshotRepository;
use App\Repositories\PlanVsActualRepository;

/**
 * Plan-vs-actual bridge between budget_line_items (plan) and
 * budget_monthly_snapshots (actual).
 *
 * Both sides are read separately and merged in PHP on the canonical grain
 * (fiscal_year, organization_id, plan_id, project_id, activity_id,
 * expense_type_id); MySQL has no FULL OUTER JOIN and the merge stays
 * unit-testable without one.
 *
 * A year with no activity_item snapshot rows reports granularity
 * 'org_only': the summary's actual figures come from latestOrgSummary (the
 * org_total grain) and the rows/hierarchy keep every plan grain with zero
 * actual, which is what unmatched_plan_count surfaces. In that mode the
 * summary actuals are org-level, so they intentionally do not equal the sum of
 * the zero-actual rows.
 *
 * Org scope is enforced through AccessScopeResolver on the plan side's owner
 * expression; a grant list is mirrored onto the snapshot table. An explicit
 * org id outside the caller's subtree denies the whole report (null -> 403).
 */
final class PlanVsActualService
{
    private const ORG_EXPR = 'CAST(COALESCE(section_id, division_id, department_id, ministry_id) AS SIGNED)';
    private const UNKNOWN = 'ไม่ระบุ';

    /** Money components summed from the plan and actual sides of a grain. */
    private const PLAN_KEYS = ['plan_allocated_pba', 'plan_computed_pba', 'plan_manual_pba'];
    private const ACTUAL_KEYS = [
        'allocated_received', 'act_returned', 'transfer', 'disbursed', 'po_commitment',
        'pending', 'remaining',
    ];
    private const MONEY_KEYS = [...self::PLAN_KEYS, ...self::ACTUAL_KEYS];

    public function __construct(
        private readonly PlanVsActualRepository $repo = new PlanVsActualRepository(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
        private readonly BudgetSnapshotRepository $snapshotRepo = new BudgetSnapshotRepository(),
    ) {}

    /**
     * Flat report: summary cards plus one row per merged grain.
     *
     * @param int|list<int>|null $orgId
     * @param array<string,mixed>|null $user null = unrestricted (tests / legacy callers)
     * @return array<string,mixed>|null null = caller denied
     */
    public function summary(
        int $fiscalYear,
        int|array|null $orgId = null,
        ?array $user = null,
        ?string $asOfDate = null,
        ?int $planId = null,
    ): ?array {
        $report = $this->build($fiscalYear, $orgId, $planId, $user, $asOfDate);
        if ($report === null) {
            return null;
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $report['organization_id'],
            'organization_ids' => $report['organization_ids'],
            'organization_label' => $report['organization_label'],
            'grain' => $report['granularity'],
            'scope' => $report['scope'],
            'data_source' => $report['data_source'],
            'granularity' => $report['granularity'],
            'as_of_date' => $report['as_of_date'],
            'summary' => $report['summary'],
            'rows' => $report['rows'],
        ];
    }

    /**
     * Nested plan -> project -> activity -> expense_type tree for the SPA.
     *
     * @param int|list<int>|null $orgId
     * @param array<string,mixed>|null $user null = unrestricted (tests / legacy callers)
     * @return array<string,mixed>|null null = caller denied
     */
    public function hierarchy(
        int $fiscalYear,
        int|array|null $orgId = null,
        ?int $planId = null,
        ?array $user = null,
        ?string $asOfDate = null,
    ): ?array {
        $report = $this->build($fiscalYear, $orgId, $planId, $user, $asOfDate);
        if ($report === null) {
            return null;
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $report['organization_id'],
            'organization_ids' => $report['organization_ids'],
            'organization_label' => $report['organization_label'],
            'grain' => $report['granularity'],
            'plan_id' => $planId,
            'scope' => $report['scope'],
            'data_source' => $report['data_source'],
            'granularity' => $report['granularity'],
            'as_of_date' => $report['as_of_date'],
            'summary' => $report['summary'],
            'plans' => $this->tree($report['rows'], $report['granularity']),
        ];
    }

    /**
     * Read both silos, enforce scope, and merge them on the canonical grain.
     *
     * @param int|list<int>|null $orgId
     * @param array<string,mixed>|null $user
     * @return array<string,mixed>|null null = caller denied
     */
    private function build(
        int $fiscalYear,
        int|array|null $orgId,
        ?int $planId,
        ?array $user,
        ?string $asOfDate,
    ): ?array {
        $requestedIds = $this->normalizeOrgIds($orgId);
        $scope = $this->scopeResolver->resolveReportScope($user, null, self::ORG_EXPR);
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

        $planRows = $this->repo->planRows($fiscalYear, $scope['filter']);
        $snapshotOrgIds = $requestedIds ?? $scope['orgIds'];
        $actualRows = $this->snapshotRepo->hasSnapshots($fiscalYear, $snapshotOrgIds, 'activity_item')
            ? $this->snapshotRepo->latestActivityBreakdown(
                $fiscalYear,
                null,
                AccessScopeResolver::idsFilter($snapshotOrgIds),
                $asOfDate,
            )
            : [];

        if ($planId !== null) {
            $planRows = array_values(array_filter(
                $planRows,
                static fn (array $row): bool => (int) ($row['plan_id'] ?? 0) === $planId
            ));
            $actualRows = array_values(array_filter(
                $actualRows,
                static fn (array $row): bool => (int) ($row['plan_id'] ?? 0) === $planId
            ));
        }
        if ($requestedIds !== null) {
            // An explicit org selection narrows both sides even for an
            // unrestricted caller; the plan query itself only knows RBAC scope.
            $planRows = array_values(array_filter(
                $planRows,
                static fn (array $row): bool => in_array((int) ($row['organization_id'] ?? 0), $requestedIds, true)
            ));
        }

        $granularity = $actualRows === [] ? 'org_only' : 'activity';
        $organizationLabel = $this->organizationLabel($scope, $requestedIds);

        $merged = [];
        foreach ($planRows as $row) {
            $key = $this->grainKey($row['organization_id'], $row['plan_id'], $row['project_id'], $row['activity_id'], $row['expense_type_id']);
            $merged[$key] = $this->blankRow($row['organization_id'], $row['plan_id'], $row['project_id'], $row['activity_id'], $row['expense_type_id']);
            $merged[$key]['has_plan'] = true;
            $merged[$key]['plan_allocated_pba'] = (float) $row['plan_allocated_pba'];
            $merged[$key]['plan_computed_pba'] = (float) $row['plan_computed_pba'];
            $merged[$key]['plan_manual_pba'] = (float) $row['plan_manual_pba'];
        }
        foreach ($actualRows as $row) {
            $key = $this->grainKey($row['organization_id'], $row['plan_id'], $row['project_id'], $row['activity_id'], $row['expense_type_id']);
            $merged[$key] ??= $this->blankRow($row['organization_id'], $row['plan_id'], $row['project_id'], $row['activity_id'], $row['expense_type_id']);
            $merged[$key]['has_actual'] = true;
            $rowAsOf = (string) ($row['as_of_date'] ?? '');
            $prevAsOf = (string) ($merged[$key]['as_of_date'] ?? '');
            $merged[$key]['as_of_date'] = $rowAsOf > $prevAsOf ? $rowAsOf : ($prevAsOf !== '' ? $prevAsOf : null);
            foreach (self::ACTUAL_KEYS as $column) {
                $merged[$key][$column] = (float) $merged[$key][$column] + (float) ($row[$column] ?? 0);
            }
        }

        $rows = $this->decorateRows(array_values($merged), $granularity);

        if ($actualRows === [] && $planId !== null) {
            $asOf = null;
            $summary = $this->summaryFromRows($rows);
            $dataSource = 'none';
        } elseif ($actualRows === []) {
            $orgSummary = $this->snapshotRepo->latestOrgSummary($fiscalYear, $snapshotOrgIds, $asOfDate);
            $asOf = $orgSummary['as_of_date'] ?? null;
            $dataSource = $asOf !== null ? 'snapshot' : 'none';
            $summary = $this->summaryFromOrgSummary($rows, $orgSummary);
        } else {
            $asOf = null;
            foreach ($actualRows as $row) {
                $d = (string) ($row['as_of_date'] ?? '');
                if ($d !== '' && ($asOf === null || $d > $asOf)) {
                    $asOf = $d;
                }
            }
            $dataSource = 'snapshot';
            $summary = $this->summaryFromRows($rows);
        }

        return [
            'scope' => $scope['scope'],
            'organization_id' => $requestedIds !== null && count($requestedIds) === 1 ? $requestedIds[0] : null,
            'organization_ids' => $requestedIds,
            'organization_label' => $organizationLabel,
            'data_source' => $dataSource,
            'granularity' => $granularity,
            'as_of_date' => $asOf,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    /**
     * Attach display names/codes and the derived figures, then sort by plan
     * amount (desc) with the grain ids as the deterministic tiebreak.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function decorateRows(array $rows, string $granularity = 'activity'): array
    {
        $planIds = [];
        $projectIds = [];
        $activityIds = [];
        $expenseTypeIds = [];
        $organizationIds = [];
        foreach ($rows as $row) {
            if ($row['plan_id'] !== null) {
                $planIds[] = (int) $row['plan_id'];
            }
            if ($row['project_id'] !== null) {
                $projectIds[] = (int) $row['project_id'];
            }
            if ($row['activity_id'] !== null) {
                $activityIds[] = (int) $row['activity_id'];
            }
            if ($row['expense_type_id'] !== null) {
                $expenseTypeIds[] = (int) $row['expense_type_id'];
            }
            if ($row['organization_id'] !== null) {
                $organizationIds[] = (int) $row['organization_id'];
            }
        }

        $names = $this->repo->displayNames(
            array_values(array_unique($planIds)),
            array_values(array_unique($projectIds)),
            array_values(array_unique($activityIds)),
            array_values(array_unique($expenseTypeIds)),
            array_values(array_unique($organizationIds)),
        );

        $out = [];
        foreach ($rows as $row) {
            $row = $this->withNames($row, $names);
            $out[] = $this->withRowDerived($row, $granularity);
        }

        usort($out, static function (array $a, array $b): int {
            $byPlan = (float) $b['plan_allocated_pba'] <=> (float) $a['plan_allocated_pba'];
            if ($byPlan !== 0) {
                return $byPlan;
            }

            return [
                (int) ($a['organization_id'] ?? -1),
                (int) ($a['plan_id'] ?? -1),
                (int) ($a['project_id'] ?? -1),
                (int) ($a['activity_id'] ?? -1),
                (int) ($a['expense_type_id'] ?? -1),
            ] <=> [
                (int) ($b['organization_id'] ?? -1),
                (int) ($b['plan_id'] ?? -1),
                (int) ($b['project_id'] ?? -1),
                (int) ($b['activity_id'] ?? -1),
                (int) ($b['expense_type_id'] ?? -1),
            ];
        });

        return $out;
    }

    /**
     * @param array<string,mixed> $row
     * @param array{
     *   plans: array<int,array{name:string,activity_code:?string}>,
     *   projects: array<int,array{name:string,fiscal_code:?string}>,
     *   activities: array<int,string>,
     *   expense_types: array<int,array{name:string,fiscal_code:?string}>,
     *   organizations: array<int,string>
     * } $names
     * @return array<string,mixed>
     */
    private function withNames(array $row, array $names): array
    {
        $ok = $row['organization_id'];
        $pk = $row['plan_id'];
        $pj = $row['project_id'];
        $ak = $row['activity_id'];
        $ek = $row['expense_type_id'];

        $row['org_name'] = $ok !== null ? ($names['organizations'][$ok] ?? self::UNKNOWN) : self::UNKNOWN;
        $row['plan_name'] = $pk !== null ? ($names['plans'][$pk]['name'] ?? '') : '';
        $row['plan_activity_code'] = $pk !== null ? ($names['plans'][$pk]['activity_code'] ?? '') : '';
        $row['project_name'] = $pj !== null ? ($names['projects'][$pj]['name'] ?? '') : '';
        $row['project_fiscal_code'] = $pj !== null ? ($names['projects'][$pj]['fiscal_code'] ?? '') : '';
        $row['activity_name'] = $ak !== null ? ($names['activities'][$ak] ?? '') : '';
        $row['expense_type_name'] = $ek !== null ? ($names['expense_types'][$ek]['name'] ?? '') : '';
        $row['expense_type_fiscal_code'] = $ek !== null ? ($names['expense_types'][$ek]['fiscal_code'] ?? '') : '';

        return $row;
    }

    /** @param array<string,mixed> $money */
    private static function netBudget(array $money): float
    {
        return (float) $money['allocated_received'] + (float) $money['act_returned'] + (float) $money['transfer'];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function withRowDerived(array $row, string $granularity = 'activity'): array
    {
        $plan = (float) $row['plan_allocated_pba'];
        $net = self::netBudget($row);
        $used = (float) $row['disbursed'] + (float) $row['po_commitment'] + (float) $row['pending'];

        $row['actual_total_used'] = $used;
        $row['plan_vs_received_diff'] = (float) $row['allocated_received'] - $plan;
        $row['remaining_negative'] = ((float) $row['remaining']) < 0;
        if ($granularity === 'org_only') {
            // ponytail: org_total actuals must not become a per-activity rate; summary stays org-level.
            $row['rate_suppressed'] = true;
            $row['plan_execution_pct'] = 0.0;
            $row['net_execution_pct'] = 0.0;
            $row['plan_execution_pct_status'] = 'unavailable';
            $row['net_execution_pct_status'] = 'unavailable';
        } else {
            $row['rate_suppressed'] = false;
            $row['plan_execution_pct'] = $plan > 0 ? round((float) $row['disbursed'] / $plan * 100, 1) : 0.0;
            $row['net_execution_pct'] = $net > 0 ? round($used / $net * 100, 1) : 0.0;
            $row['plan_execution_pct_status'] = self::percentStatus($plan, (float) $row['disbursed']);
            $row['net_execution_pct_status'] = self::percentStatus($net, $used);
        }

        return $row;
    }

    private static function percentStatus(float $denominator, float $numerator): string
    {
        if ($denominator <= 0) {
            return 'unavailable';
        }

        return $numerator > 0 && ($numerator / $denominator * 100) < 0.01 ? 'below_threshold' : 'ok';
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
     * @param array<string,mixed> $scope
     * @param list<int>|null $requestedIds
     */
    private function organizationLabel(array $scope, ?array $requestedIds): string
    {
        if ($requestedIds === null) {
            return ($scope['scope'] ?? 'all') === 'all' ? 'ทุกหน่วยงาน' : 'เฉพาะหน่วยงานตามสิทธิ์';
        }
        if (count($requestedIds) === 1) {
            return 'หน่วยงานที่เลือก';
        }

        return 'หน่วยงานที่เลือก (' . count($requestedIds) . ' หน่วยงาน)';
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private function summaryFromRows(array $rows): array
    {
        $totals = array_fill_keys(self::MONEY_KEYS, 0.0);
        $unmatchedPlan = 0;
        $unmatchedActual = 0;
        foreach ($rows as $row) {
            foreach (self::MONEY_KEYS as $key) {
                $totals[$key] += (float) $row[$key];
            }
            if ($row['has_plan'] && !$row['has_actual']) {
                $unmatchedPlan++;
            }
            if ($row['has_actual'] && !$row['has_plan']) {
                $unmatchedActual++;
            }
        }

        return $this->summaryValues($totals, $unmatchedPlan, $unmatchedActual) + ['row_count' => count($rows)];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,float|string|null> $orgSummary
     * @return array<string,mixed>
     */
    private function summaryFromOrgSummary(array $rows, array $orgSummary): array
    {
        $totals = array_fill_keys(self::MONEY_KEYS, 0.0);
        foreach ($rows as $row) {
            foreach (self::PLAN_KEYS as $key) {
                $totals[$key] += (float) $row[$key];
            }
        }
        // A year whose line items carry no amounts yet still has its act budget in
        // the monthly report. Plan amounts win as soon as there are any.
        $reportPba = (float) ($orgSummary['allocated_pba'] ?? 0);
        $isPbaFromReport = $totals['plan_allocated_pba'] == 0.0 && $reportPba > 0;
        if ($isPbaFromReport) {
            $totals['plan_allocated_pba'] = $reportPba;
        }
        $totals['allocated_received'] = (float) ($orgSummary['allocated_received'] ?? 0);
        $totals['act_returned'] = (float) ($orgSummary['act_returned'] ?? 0);
        $totals['transfer'] = (float) ($orgSummary['transfer'] ?? 0);
        $totals['disbursed'] = (float) ($orgSummary['disbursed'] ?? 0);
        $totals['po_commitment'] = (float) ($orgSummary['po'] ?? 0);
        $totals['pending'] = (float) ($orgSummary['pending'] ?? 0);
        $totals['remaining'] = (float) ($orgSummary['remaining'] ?? 0);

        // Every plan grain is unmatched: no activity_item rows exist to pair.
        return array_merge($this->summaryValues($totals, count($rows), 0), [
            'plan_pba_source' => $isPbaFromReport ? 'report' : 'plan',
            'row_count' => count($rows),
        ]);
    }

    /**
     * @param array<string,float> $totals
     * @return array<string,mixed>
     */
    private function summaryValues(array $totals, int $unmatchedPlan, int $unmatchedActual): array
    {
        $plan = (float) $totals['plan_allocated_pba'];
        $net = self::netBudget($totals);
        $used = (float) $totals['disbursed'] + (float) $totals['po_commitment'] + (float) $totals['pending'];

        return array_merge($totals, [
            'actual_total_used' => $used,
            'plan_vs_received_diff' => (float) $totals['allocated_received'] - $plan,
            'remaining_negative' => ((float) $totals['remaining']) < 0,
            'plan_execution_pct' => $plan > 0 ? round((float) $totals['disbursed'] / $plan * 100, 1) : 0.0,
            'net_execution_pct' => $net > 0 ? round($used / $net * 100, 1) : 0.0,
            'plan_execution_pct_status' => self::percentStatus($plan, (float) $totals['disbursed']),
            'net_execution_pct_status' => self::percentStatus($net, $used),
            'plan_pba_source' => 'plan',
            'unmatched_plan_count' => $unmatchedPlan,
            'unmatched_actual_count' => $unmatchedActual,
        ]);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function tree(array $rows, string $granularity = 'activity'): array
    {
        $plans = [];
        foreach ($rows as $row) {
            $planKey = (int) ($row['plan_id'] ?? -1);
            $projectKey = (int) ($row['project_id'] ?? -1);
            $activityKey = (int) ($row['activity_id'] ?? -1);
            // The leaf keeps the full grain (organization included): two orgs
            // can own rows under the same expense type and neither may
            // overwrite the other.
            $expenseKey = $this->grainKey($row['organization_id'], $row['plan_id'], $row['project_id'], $row['activity_id'], $row['expense_type_id']);

            $plans[$planKey] ??= $this->node([
                'plan_id' => $row['plan_id'],
                'plan_name' => $row['plan_name'],
                'plan_activity_code' => $row['plan_activity_code'],
            ]);
            $this->addMoney($plans[$planKey], $row);

            $plans[$planKey]['projects'][$projectKey] ??= $this->node([
                'project_id' => $row['project_id'],
                'project_name' => $row['project_name'],
                'project_fiscal_code' => $row['project_fiscal_code'],
            ]);
            $this->addMoney($plans[$planKey]['projects'][$projectKey], $row);

            $plans[$planKey]['projects'][$projectKey]['activities'][$activityKey] ??= $this->node([
                'activity_id' => $row['activity_id'],
                'activity_name' => $row['activity_name'],
                'expense_types' => [],
            ]);
            $this->addMoney($plans[$planKey]['projects'][$projectKey]['activities'][$activityKey], $row);
            $plans[$planKey]['projects'][$projectKey]['activities'][$activityKey]['expense_types'][$expenseKey] = $row;
        }

        $out = [];
        foreach ($plans as $plan) {
            $planProjects = [];
            foreach ($plan['projects'] as $project) {
                $projectActivities = [];
                foreach ($project['activities'] as $activity) {
                    $activity['expense_types'] = $this->sortRows(array_values($activity['expense_types']));
                    $projectActivities[] = $this->withNodePercent($activity, $granularity);
                }
                $project['activities'] = $this->sortRows($projectActivities);
                $planProjects[] = $this->withNodePercent($project, $granularity);
            }
            $plan['projects'] = $this->sortRows($planProjects);
            $out[] = $this->withNodePercent($plan, $granularity);
        }

        return $this->sortRows($out);
    }

    /**
     * @param array<string,mixed> $identity
     * @return array<string,mixed>
     */
    private function node(array $identity): array
    {
        $node = $identity + ['has_plan' => false, 'has_actual' => false];
        foreach (self::MONEY_KEYS as $key) {
            $node[$key] = 0.0;
        }

        return $node;
    }

    /**
     * @param array<string,mixed> $node
     * @param array<string,mixed> $row
     */
    private function addMoney(array &$node, array $row): void
    {
        foreach (self::MONEY_KEYS as $key) {
            $node[$key] = (float) $node[$key] + (float) $row[$key];
        }
        $node['has_plan'] = $node['has_plan'] || (bool) $row['has_plan'];
        $node['has_actual'] = $node['has_actual'] || (bool) $row['has_actual'];
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    private function withNodePercent(array $node, string $granularity = 'activity'): array
    {
        $plan = (float) $node['plan_allocated_pba'];
        $net = self::netBudget($node);
        $used = (float) $node['disbursed'] + (float) $node['po_commitment'] + (float) $node['pending'];

        $node['actual_total_used'] = $used;
        $node['plan_vs_received_diff'] = (float) $node['allocated_received'] - $plan;
        $node['remaining_negative'] = ((float) $node['remaining']) < 0;
        if ($granularity === 'org_only') {
            $node['rate_suppressed'] = true;
            $node['plan_execution_pct'] = 0.0;
            $node['net_execution_pct'] = 0.0;
            $node['plan_execution_pct_status'] = 'unavailable';
            $node['net_execution_pct_status'] = 'unavailable';
        } else {
            $node['rate_suppressed'] = false;
            $node['plan_execution_pct'] = $plan > 0 ? round((float) $node['disbursed'] / $plan * 100, 1) : 0.0;
            $node['net_execution_pct'] = $net > 0 ? round($used / $net * 100, 1) : 0.0;
            $node['plan_execution_pct_status'] = self::percentStatus($plan, (float) $node['disbursed']);
            $node['net_execution_pct_status'] = self::percentStatus($net, $used);
        }

        return $node;
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     * @return array<int,array<string,mixed>>
     */
    private function sortRows(array $nodes): array
    {
        usort($nodes, static fn (array $a, array $b): int => (float) $b['plan_allocated_pba'] <=> (float) $a['plan_allocated_pba']);

        return $nodes;
    }

    /**
     * @return array<string,mixed>
     */
    private function blankRow(mixed $organizationId, mixed $planId, mixed $projectId, mixed $activityId, mixed $expenseTypeId): array
    {
        $row = [
            'organization_id' => $organizationId === null ? null : (int) $organizationId,
            'plan_id' => $planId === null ? null : (int) $planId,
            'project_id' => $projectId === null ? null : (int) $projectId,
            'activity_id' => $activityId === null ? null : (int) $activityId,
            'expense_type_id' => $expenseTypeId === null ? null : (int) $expenseTypeId,
            'org_name' => '',
            'plan_name' => '',
            'plan_activity_code' => '',
            'project_name' => '',
            'project_fiscal_code' => '',
            'activity_name' => '',
            'expense_type_name' => '',
            'expense_type_fiscal_code' => '',
            'has_plan' => false,
            'has_actual' => false,
            'as_of_date' => null,
        ];
        foreach (self::MONEY_KEYS as $key) {
            $row[$key] = 0.0;
        }

        return $row;
    }

    private function grainKey(mixed $organizationId, mixed $planId, mixed $projectId, mixed $activityId, mixed $expenseTypeId): string
    {
        return implode('|', array_map(
            static fn ($value): string => $value === null ? '-1' : (string) (int) $value,
            [$organizationId, $planId, $projectId, $activityId, $expenseTypeId]
        ));
    }

}
