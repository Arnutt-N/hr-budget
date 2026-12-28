<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\CreateQuarterlyPlanDto;
use App\Repositories\QuarterlyPlanRepository;

/**
 * Quarterly spending plans (budget_quarterly_plans, migration 110) and the
 * plan-vs-disbursement merge.
 *
 * Reads are scoped to the caller's RBAC org subtree; an explicit foreign
 * org_id denies the whole read (null -> 403). Writes re-check the budget.edit
 * reach of both the existing row and the requested organization (BOLA).
 *
 * The vs-actual merge follows PlanVsActualService: the plan side is summed
 * from budget_quarterly_plans, the actual side is the snapshot quarterly delta
 * series from BudgetSnapshotService::monthlySeries(), and the two are merged
 * in PHP so MySQL and SQLite answer identically.
 */
final class QuarterlyPlanService
{
    /** Disbursement ratio below which a quarter is 'warning' (documented rule). */
    private const WARNING_RATIO = 0.8;

    public function __construct(
        private readonly QuarterlyPlanRepository $repo = new QuarterlyPlanRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
    ) {}

    /**
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds single org, multi-org list, or null for all in scope
     * @return array<int,array<string,mixed>>|null null = explicit org outside the caller's scope
     */
    public function list(
        array $user,
        int $fiscalYear,
        int|array|null $organizationIds = null,
        ?int $planId = null,
        bool $exactOrgs = false,
    ): ?array {
        $resolved = $this->resolver->resolveOrgFilterScope($user, $organizationIds, $exactOrgs);
        if ($resolved['denied']) {
            return null;
        }

        return $this->repo->list(
            $fiscalYear,
            null,
            $planId,
            AccessScopeResolver::idsFilter($resolved['effectiveOrgIds'], 'qp.organization_id'),
        );
    }

    /** @param array<string,mixed> $user @return array{ok:bool,id?:int,error?:string} */
    public function create(array $user, CreateQuarterlyPlanDto $dto): array
    {
        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null && !in_array($dto->organizationId, $reach, true)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        if (!$this->repo->organizationExists($dto->organizationId)) {
            return ['ok' => false, 'error' => 'organization_not_found'];
        }
        if (!$this->repo->referencesExist($dto->planId, $dto->projectId, $dto->activityId, $dto->expenseTypeId)) {
            return ['ok' => false, 'error' => 'reference_not_found'];
        }

        $actorId = $this->actorId($user);
        $id = $this->repo->create($this->rowData($dto, $user) + [
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        return ['ok' => true, 'id' => $id];
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function update(array $user, int $id, CreateQuarterlyPlanDto $dto): array
    {
        $row = $this->repo->find($id);
        if ($row === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null) {
            $rowOrg = (int) ($row['organization_id'] ?? 0);
            if (!in_array($rowOrg, $reach, true) || !in_array($dto->organizationId, $reach, true)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
        }
        if (!$this->repo->organizationExists($dto->organizationId)) {
            return ['ok' => false, 'error' => 'organization_not_found'];
        }
        if (!$this->repo->referencesExist($dto->planId, $dto->projectId, $dto->activityId, $dto->expenseTypeId)) {
            return ['ok' => false, 'error' => 'reference_not_found'];
        }

        $this->repo->update($id, $this->rowData($dto, $user));

        return ['ok' => true];
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function delete(array $user, int $id): array
    {
        $row = $this->repo->find($id);
        if ($row === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null && !in_array((int) ($row['organization_id'] ?? 0), $reach, true)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $this->repo->delete($id);

        return ['ok' => true];
    }

    /**
     * Quarterly plan vs actual disbursement for one fiscal year.
     *
     * Status rule (deliberately simple, documented here and used for both the
     * per-quarter rows and the total):
     *   on_track  actual >= plan, or plan <= 0 (nothing to chase)
     *   warning   actual >= 80% of plan
     *   behind    otherwise
     *
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds single org, multi-org list, or null for all in scope
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function vsActual(array $user, int $fiscalYear, int|array|null $organizationIds = null, bool $exactOrgs = false): ?array
    {
        $orgIds = $this->resolver->readOrgIds($user);
        $requestedIds = is_int($organizationIds) ? [$organizationIds] : $organizationIds;
        if ($requestedIds !== null && $requestedIds !== []) {
            foreach ($requestedIds as $id) {
                if (!AccessScopeResolver::allowsOrg($orgIds, $id)) {
                    return null;
                }
            }
            if ($exactOrgs) {
                $snapshotOrgIds = $requestedIds;
            } else {
                $snapshotOrgIds = $this->resolver->expandDescendants($requestedIds);
                if ($orgIds !== null) {
                    $snapshotOrgIds = array_values(array_intersect($snapshotOrgIds, $orgIds));
                }
            }
            $planScope = AccessScopeResolver::idsFilter($snapshotOrgIds);
        } else {
            $snapshotOrgIds = $orgIds;
            $planScope = AccessScopeResolver::idsFilter($orgIds);
        }

        $plan = $this->repo->quarterlyTotals($fiscalYear, $planScope);
        $series = $this->snapshots->monthlySeries($fiscalYear, $snapshotOrgIds);
        if (($series['data_source'] ?? null) === 'tracking') {
            // F3: no org_total snapshots for this year/scope — fall back to
            // monthly tracking flows instead of reporting zero actuals.
            $series = $this->trackingQuarterlySeries($fiscalYear, $snapshotOrgIds);
        }

        $actuals = [];
        foreach ($series['quarterly'] as $entry) {
            $actuals[(int) $entry['quarter']] = $entry;
        }

        $planByQuarter = [
            1 => (float) $plan['q1'],
            2 => (float) $plan['q2'],
            3 => (float) $plan['q3'],
            4 => (float) $plan['q4'],
        ];

        $quarters = [];
        $planTotal = 0.0;
        $actualTotal = 0.0;
        foreach ($planByQuarter as $quarter => $planAmount) {
            $actual = $actuals[$quarter] ?? [];
            $actualAmount = (float) ($actual['disbursed'] ?? 0);
            $planTotal += $planAmount;
            $actualTotal += $actualAmount;
            $quarters[] = [
                'quarter' => $quarter,
                'label' => (string) ($actual['label'] ?? 'ไตรมาส ' . $quarter),
                'plan_amount' => $planAmount,
                'actual_disbursed' => $actualAmount,
                'budget' => (float) ($actual['budget'] ?? 0),
                'execution_pct' => $this->percent($actualAmount, $planAmount),
                'status' => $this->status($planAmount, $actualAmount),
            ];
        }

        $singleOrgId = is_int($organizationIds)
            ? $organizationIds
            : (is_array($organizationIds) && count($organizationIds) === 1 ? $organizationIds[0] : null);

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $singleOrgId,
            'organization_ids' => $requestedIds,
            'data_source' => (string) ($series['data_source'] ?? 'tracking'),
            'as_of_date' => $series['as_of_date'] ?? null,
            'quarters' => $quarters,
            'totals' => [
                'plan_amount' => $planTotal,
                'actual_disbursed' => $actualTotal,
                'execution_pct' => $this->percent($actualTotal, $planTotal),
                'status' => $this->status($planTotal, $actualTotal),
            ],
        ];
    }

    /**
     * Quarterly actuals from budget_trackings monthly flows (F3 fallback
     * when the year has no org_total snapshots). Months bucket into fiscal
     * quarters (Oct-Dec = Q1, ...); budget stock is allocated+transfer as
     * recorded in the tracking rows of that quarter.
     *
     * @param list<int>|null $orgIds
     * @return array<string,mixed>
     */
    private function trackingQuarterlySeries(int $fiscalYear, ?array $orgIds): array
    {
        $rows = $this->repo->trackingMonthlyTotals($fiscalYear, $orgIds);

        $labels = [
            1 => 'ไตรมาส 1 (ต.ค.–ธ.ค.)',
            2 => 'ไตรมาส 2 (ม.ค.–มี.ค.)',
            3 => 'ไตรมาส 3 (เม.ย.–มิ.ย.)',
            4 => 'ไตรมาส 4 (ก.ค.–ก.ย.)',
        ];
        $byQuarter = [];
        foreach ($rows as $row) {
            $month = (int) ($row['month'] ?? 0);
            if ($month < 1 || $month > 12) {
                continue;
            }
            $quarter = intdiv(($month - 10 + 12) % 12, 3) + 1;
            $byQuarter[$quarter]['disbursed'] = ($byQuarter[$quarter]['disbursed'] ?? 0.0) + (float) ($row['disbursed'] ?? 0);
            $byQuarter[$quarter]['budget'] = ($byQuarter[$quarter]['budget'] ?? 0.0) + (float) ($row['budget'] ?? 0);
        }

        $quarterly = [];
        for ($q = 1; $q <= 4; $q++) {
            $quarterly[] = [
                'quarter' => $q,
                'label' => $labels[$q],
                'disbursed' => $byQuarter[$q]['disbursed'] ?? 0.0,
                'budget' => $byQuarter[$q]['budget'] ?? 0.0,
            ];
        }

        return [
            'quarterly' => $quarterly,
            'data_source' => 'tracking',
            'as_of_date' => null,
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    private function rowData(CreateQuarterlyPlanDto $dto, array $user): array
    {
        return array_merge([
            'fiscal_year' => $dto->fiscalYear,
            'organization_id' => $dto->organizationId,
            'plan_id' => $dto->planId,
            'project_id' => $dto->projectId,
            'activity_id' => $dto->activityId,
            'expense_type_id' => $dto->expenseTypeId,
        ], $dto->quarterData(), [
            'source_doc_ref' => $dto->sourceDocRef,
            'updated_by' => $this->actorId($user),
        ]);
    }

    private function status(float $plan, float $actual): string
    {
        if ($plan <= 0.0 || $actual >= $plan) {
            return 'on_track';
        }

        return $actual >= self::WARNING_RATIO * $plan ? 'warning' : 'behind';
    }

    private function percent(float $actual, float $plan): float
    {
        return $plan > 0.0 ? round($actual / $plan * 100, 1) : 0.0;
    }

    /** @param array<string,mixed> $user */
    private function actorId(array $user): ?int
    {
        $id = (int) ($user['id'] ?? 0);

        return $id > 0 ? $id : null;
    }
}
