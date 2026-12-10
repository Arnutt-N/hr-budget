<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\CreateKpiDefinitionDto;
use App\Dtos\KpiDashboardQueryDto;
use App\Dtos\RecordKpiActualDto;
use App\Dtos\UpsertKpiTargetDto;
use App\Dtos\VerifyKpiActualDto;
use App\Repositories\KpiRepository;

/**
 * KPI module business logic: definitions CRUD, multi-owner targets, actuals
 * with the deterministic status rule, and the dashboard linking KPI targets
 * to budget execution via PlanVsActualService.
 *
 * RBAC ownership model (migrations 104/105):
 * - Visibility of a target = unrestricted scope, OR at least one owner
 *   organization inside the scope resolved for the operation's permission
 *   (kpi.view / kpi.manage / kpi.record_actual), OR the target has no owner
 *   rows at all (global indicator, readable by every kpi.view holder).
 * - A target mutation must keep every requested organization inside the
 *   kpi.manage scope. A caller without hasAll may not create a global
 *   (owner-less) target and may not alter one.
 *
 * Status rule for a newly recorded actual (documented here, computed in PHP
 * so the SQLite unit tests and MySQL behave identically):
 *   exceeded  when actual > target
 *   achieved  when actual >= target
 *   critical  when threshold_critical is set and actual < threshold_critical
 *   warning   when threshold_warning is set and actual < threshold_warning
 *   warning   as the default below-target state
 * achievement_rate = min(999.99, actual / target * 100), 0 when target <= 0.
 * A target with no actual reads as 'pending' (dashboard only).
 *
 * Permission checks themselves live in the controller guards; this service
 * enforces the organization scope for each operation.
 */
final class KpiService
{
    private const ACHIEVEMENT_CAP = 999.99;

    public function __construct(
        private readonly KpiRepository $repo = new KpiRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly PlanVsActualService $planVsActual = new PlanVsActualService(),
    ) {}

    /** @return array<int,array<string,mixed>> */
    public function sources(): array
    {
        return $this->repo->sources();
    }

    /** @return array<int,array<string,mixed>> */
    public function definitions(?int $fiscalYear, ?string $kpiLevel, ?int $kpiSourceId): array
    {
        return $this->repo->definitions($fiscalYear, $kpiLevel, $kpiSourceId);
    }

    /** @return array<string,mixed>|null */
    public function definition(int $id): ?array
    {
        return $this->repo->findDefinition($id);
    }

    /** @param array<string,mixed> $user @return array{ok:bool,id?:int,error?:string} */
    public function createDefinition(array $user, CreateKpiDefinitionDto $dto): array
    {
        // Definitions are global catalog objects (no owner org). A scoped
        // kpi.manage grant must not create ministry-wide definitions; only a
        // full-scope caller (super admin / hasAll) may.
        if ($this->visibleOrgIds($user, 'kpi.manage') !== null) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        if (!$this->repo->sourceExists($dto->kpiSourceId)) {
            return ['ok' => false, 'error' => 'source_not_found'];
        }
        if ($this->repo->definitionCodeExists($dto->kpiSourceId, $dto->code, $dto->fiscalYear)) {
            return ['ok' => false, 'error' => 'duplicate_code'];
        }

        $actorId = $this->actorId($user);
        $id = $this->repo->createDefinition($this->definitionData($dto) + [
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        return ['ok' => true, 'id' => $id];
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function updateDefinition(array $user, int $id, CreateKpiDefinitionDto $dto): array
    {
        if ($this->repo->findDefinition($id) === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($this->visibleOrgIds($user, 'kpi.manage') !== null) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        if (!$this->repo->sourceExists($dto->kpiSourceId)) {
            return ['ok' => false, 'error' => 'source_not_found'];
        }
        if ($this->repo->definitionCodeExists($dto->kpiSourceId, $dto->code, $dto->fiscalYear, $id)) {
            return ['ok' => false, 'error' => 'duplicate_code'];
        }

        $this->repo->updateDefinition($id, $this->definitionData($dto) + ['updated_by' => $this->actorId($user)]);

        return ['ok' => true];
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function deleteDefinition(array $user, int $id): array
    {
        if ($this->repo->findDefinition($id) === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($this->visibleOrgIds($user, 'kpi.manage') !== null) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        $this->repo->softDeleteDefinition($id, $this->actorId($user));

        return ['ok' => true];
    }

    /**
     * @param array<string,mixed> $user
     * @param array{fiscal_year?:int,kpi_definition_id?:int,kpi_level?:string,period_type?:string,period_value?:int,org_id?:int} $filters
     * @return array<int,array<string,mixed>>
     */
    public function targets(array $user, array $filters): array
    {
        return $this->repo->targets($filters, $this->visibleOrgIds($user, 'kpi.view'));
    }

    /** @param array<string,mixed> $user @return array<string,mixed>|null */
    public function target(array $user, int $id): ?array
    {
        $target = $this->repo->findTarget($id);
        if ($target === null || !$this->repo->isTargetVisible($id, $this->visibleOrgIds($user, 'kpi.view'))) {
            return null;
        }
        $target['owners'] = $this->repo->ownersForTargets([$id])[$id] ?? [];
        $target['latest_actual'] = $this->repo->latestActualsForTargets([$id])[$id] ?? null;

        return $target;
    }

    /** @param array<string,mixed> $user @return array{ok:bool,id?:int,error?:string} */
    public function createTarget(array $user, UpsertKpiTargetDto $dto): array
    {
        if (!$this->repo->definitionExists($dto->kpiDefinitionId)) {
            return ['ok' => false, 'error' => 'definition_not_found'];
        }

        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.manage');
        $requestOrgIds = $this->requestOrgIds($dto);
        if ($visibleOrgIds !== null) {
            if ($requestOrgIds === []) {
                return ['ok' => false, 'error' => 'organization_required'];
            }
            if (array_diff($requestOrgIds, $visibleOrgIds) !== []) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
        }

        $data = $this->targetData($dto, $user);
        $data['created_by'] = $this->actorId($user);
        Database::beginTransaction();
        try {
            $id = $this->repo->createTarget($data);
            $this->repo->replaceTargetOrganizations($id, $dto->organizations);
            Database::commit();

            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[KpiService::createTarget] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function updateTarget(array $user, int $id, UpsertKpiTargetDto $dto): array
    {
        $target = $this->repo->findTarget($id);
        if ($target === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.manage');
        if ($visibleOrgIds !== null) {
            if (!$this->repo->isTargetVisible($id, $visibleOrgIds)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
            if (!$this->repo->targetHasOwnerRows($id)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
            $requestOrgIds = $this->requestOrgIds($dto);
            if ($requestOrgIds === []) {
                return ['ok' => false, 'error' => 'organization_required'];
            }
            if (array_diff($requestOrgIds, $visibleOrgIds) !== []) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
        }
        if (!$this->repo->definitionExists($dto->kpiDefinitionId)) {
            return ['ok' => false, 'error' => 'definition_not_found'];
        }

        $data = $this->targetData($dto, $user);
        Database::beginTransaction();
        try {
            $this->repo->updateTarget($id, $data);
            $this->repo->replaceTargetOrganizations($id, $dto->organizations);
            Database::commit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[KpiService::updateTarget] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function deleteTarget(array $user, int $id): array
    {
        if ($this->repo->findTarget($id) === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.manage');
        if ($visibleOrgIds !== null) {
            if (!$this->repo->isTargetVisible($id, $visibleOrgIds)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
            // Same rule updateTarget enforces: a global (owner-less) target is
            // readable by every kpi.view holder, so visibility alone cannot
            // authorize mutations. Only a full-scope caller may delete one;
            // otherwise any scoped manager could delete every global indicator.
            if (!$this->repo->targetHasOwnerRows($id)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
        }

        Database::beginTransaction();
        try {
            $this->repo->deleteTarget($id);
            Database::commit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[KpiService::deleteTarget] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /**
     * @param array<string,mixed> $user
     * @return array<int,array<string,mixed>>|null null = explicit target denied or missing
     */
    public function actuals(array $user, ?int $targetId, ?int $fiscalYear): ?array
    {
        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.view');
        if ($targetId !== null
            && ($this->repo->findTarget($targetId) === null || !$this->repo->isTargetVisible($targetId, $visibleOrgIds))) {
            return null;
        }

        $filters = [];
        if ($targetId !== null) {
            $filters['kpi_target_id'] = $targetId;
        }
        if ($fiscalYear !== null) {
            $filters['fiscal_year'] = $fiscalYear;
        }

        return $this->repo->actuals($filters, $visibleOrgIds);
    }

    /** @param array<string,mixed> $user @return array{ok:bool,id?:int,error?:string} */
    public function recordActual(array $user, RecordKpiActualDto $dto): array
    {
        $target = $this->repo->findTarget($dto->kpiTargetId);
        if ($target === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $recordScope = $this->visibleOrgIds($user, 'kpi.record_actual');
        if (!$this->repo->isTargetVisible($dto->kpiTargetId, $recordScope)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        // Global targets are visible to every kpi.view holder, so visibility
        // alone cannot authorize mutation (same rule as updateTarget).
        if ($recordScope !== null && !$this->repo->targetHasOwnerRows($dto->kpiTargetId)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $actualValue = (float) $dto->actualValue;
        $targetValue = (float) $target['target_value'];
        $achievementRate = $targetValue > 0
            ? min(self::ACHIEVEMENT_CAP, round($actualValue / $targetValue * 100, 2))
            : 0.0;
        $variance = round($actualValue - $targetValue, 2);
        $status = $this->determineStatus($actualValue, $targetValue, $target);

        $data = [
            'kpi_target_id' => $dto->kpiTargetId,
            'actual_value' => $dto->actualValue,
            'recorded_date' => $dto->recordedDate,
            'achievement_rate' => $achievementRate,
            'variance' => $variance,
            'status' => $status,
            'supporting_data' => $dto->supportingData === null
                ? null
                : json_encode($dto->supportingData, JSON_UNESCAPED_UNICODE),
            'source_reference' => $dto->sourceReference,
            'remarks' => $dto->remarks,
            'created_by' => $this->actorId($user),
        ];

        Database::beginTransaction();
        try {
            $id = $this->repo->createActual($data);
            // MySQL trigger 051 overwrites the inserted derived columns with
            // its own rule; this second write pins the documented PHP rule and
            // does not re-trigger the recalculation (actual_value unchanged).
            $this->repo->syncActualDerived($id, $achievementRate, $variance, $status);
            Database::commit();

            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[KpiService::recordActual] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function verifyActual(array $user, int $id, VerifyKpiActualDto $dto): array
    {
        $actual = $this->repo->findActual($id);
        if ($actual === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.manage');
        if (!$this->repo->isTargetVisible((int) $actual['kpi_target_id'], $visibleOrgIds)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        if ($visibleOrgIds !== null && !$this->repo->targetHasOwnerRows((int) $actual['kpi_target_id'])) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $verified = $dto->verified === true;
        $this->repo->updateActualVerification($id, [
            'verified_by' => $verified ? $this->actorId($user) : null,
            'verified_at' => $verified ? date('Y-m-d H:i:s') : null,
            'verification_notes' => $dto->verificationNotes,
        ]);

        return ['ok' => true];
    }

    /**
     * Dashboard payload: visible targets of the requested year/level/period,
     * their owners, latest actual, and the linked budget execution percentage.
     *
     * Period scope is minimal by design: ?quarter= selects quarterly targets
     * with that period_value; otherwise yearly targets are shown.
     *
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null null = explicit org outside the caller's kpi.view scope
     */
    public function dashboard(array $user, KpiDashboardQueryDto $dto): ?array
    {
        $visibleOrgIds = $this->visibleOrgIds($user, 'kpi.view');
        $orgId = $dto->orgId();
        if ($orgId !== null && $visibleOrgIds !== null && !in_array($orgId, $visibleOrgIds, true)) {
            return null;
        }

        $filters = ['fiscal_year' => $dto->fiscalYear];
        if ($dto->kpiLevel() !== null) {
            $filters['kpi_level'] = $dto->kpiLevel();
        }
        if ($dto->quarter() !== null) {
            $filters['period_type'] = 'quarterly';
            $filters['period_value'] = $dto->quarter();
        } else {
            $filters['period_type'] = 'yearly';
        }
        if ($orgId !== null) {
            $filters['org_id'] = $orgId;
        }

        $targets = $this->repo->targets($filters, $visibleOrgIds);
        $targetIds = array_map(static fn (array $target): int => (int) $target['id'], $targets);
        $owners = $this->repo->ownersForTargets($targetIds);
        $latestActuals = $this->repo->latestActualsForTargets($targetIds);

        $planReport = $this->planVsActual->summary($dto->fiscalYear, $orgId, $user);
        if ($planReport === null) {
            return null;
        }
        $planRows = $planReport['rows'] ?? [];

        $rows = [];
        $summary = ['on_track' => 0, 'warning' => 0, 'critical' => 0, 'pending' => 0, 'exceeded' => 0];
        foreach ($targets as $target) {
            $targetId = (int) $target['id'];
            $targetOwners = $owners[$targetId] ?? [];
            $actual = $latestActuals[$targetId] ?? null;
            $status = (string) ($actual['status'] ?? 'pending');
            $bucket = $status === 'achieved' ? 'on_track' : $status;
            if (isset($summary[$bucket])) {
                $summary[$bucket]++;
            } else {
                $summary['pending']++;
            }

            $rows[] = array_merge($target, [
                'owners' => $targetOwners,
                'latest_actual' => $actual,
                'achievement_rate' => $actual === null ? null : (float) $actual['achievement_rate'],
                'variance' => $actual === null ? null : (float) $actual['variance'],
                'status' => $status,
                'budget_execution_pct' => $this->budgetExecutionPct($target, $targetOwners, $planRows),
            ]);
        }

        return [
            'fiscal_year' => $dto->fiscalYear,
            'scope' => $visibleOrgIds === null ? 'all' : 'subtree',
            'kpi_level' => $dto->kpiLevel(),
            'quarter' => $dto->quarter(),
            'org_id' => $orgId,
            'data_source' => $planReport['data_source'],
            'as_of_date' => $planReport['as_of_date'],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Percent of budget execution for a target's plan grain, read from the
     * PlanVsActual summary rows. Matching is on the target's non-null grain
     * ids (fiscal year is already fixed). Null when the target has no grain
     * or the summary has no row for it; when several rows share the grain,
     * an owner organization's row wins, otherwise the first.
     *
     * @param array<string,mixed> $target
     * @param list<array<string,mixed>> $owners
     * @param array<int,array<string,mixed>> $planRows
     */
    private function budgetExecutionPct(array $target, array $owners, array $planRows): ?float
    {
        if ($target['plan_id'] === null && $target['project_id'] === null && $target['activity_id'] === null) {
            return null;
        }

        $matches = array_values(array_filter(
            $planRows,
            fn (array $row): bool => $this->sameGrainId($row['plan_id'] ?? null, $target['plan_id'])
                && $this->sameGrainId($row['project_id'] ?? null, $target['project_id'])
                && $this->sameGrainId($row['activity_id'] ?? null, $target['activity_id'])
        ));
        if ($matches === []) {
            return null;
        }

        $ownerIds = array_map(static fn (array $owner): int => (int) $owner['organization_id'], $owners);
        foreach ($matches as $row) {
            if (in_array((int) ($row['organization_id'] ?? 0), $ownerIds, true)) {
                return round((float) $row['net_execution_pct'], 1);
            }
        }

        return round((float) $matches[0]['net_execution_pct'], 1);
    }

    private function sameGrainId(mixed $rowValue, mixed $targetValue): bool
    {
        if ($targetValue === null) {
            return $rowValue === null;
        }

        return $rowValue !== null && (int) $rowValue === (int) $targetValue;
    }

    /**
     * Resolve the caller's reach for one permission. null = unrestricted
     * (legacy admin or a scope=all grant for that permission).
     *
     * @param array<string,mixed> $user
     * @return list<int>|null
     */
    private function visibleOrgIds(array $user, string $permission): ?array
    {
        $scope = $this->resolver->resolve($user);
        if ($scope['isSuperAdmin']) {
            return null;
        }
        $permissionScope = $this->resolver->resolveForPermission((int) ($user['id'] ?? 0), $permission);
        if ($permissionScope['hasAll']) {
            return null;
        }

        return array_map('intval', $permissionScope['orgIds']);
    }

    /** @param list<array{organization_id:int,ownership_role:string,sub_target_value:?string,sub_target_note:?string}> $owners */
    private function legacyOwnerId(array $owners): ?int
    {
        $leads = array_values(array_filter(
            $owners,
            static fn (array $owner): bool => ($owner['ownership_role'] ?? '') === 'lead'
        ));

        return count($leads) === 1 ? (int) $leads[0]['organization_id'] : null;
    }

    /** @param UpsertKpiTargetDto $dto @return list<int> */
    private function requestOrgIds(UpsertKpiTargetDto $dto): array
    {
        return array_map(
            static fn (array $owner): int => (int) $owner['organization_id'],
            $dto->organizations
        );
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    private function targetData(UpsertKpiTargetDto $dto, array $user): array
    {
        $data = [
            'kpi_definition_id' => $dto->kpiDefinitionId,
            'budget_line_item_id' => $dto->budgetLineItemId,
            'budget_type_id' => $dto->budgetTypeId,
            'plan_id' => $dto->planId,
            'project_id' => $dto->projectId,
            'activity_id' => $dto->activityId,
            'organization_id' => $this->legacyOwnerId($dto->organizations),
            'fiscal_year' => $dto->fiscalYear,
            'period_type' => $dto->periodType,
            'period_value' => $dto->periodValue,
            'period_start_date' => $dto->periodStartDate,
            'period_end_date' => $dto->periodEndDate,
            'target_value' => $dto->targetValue,
            'threshold_warning' => $dto->thresholdWarning,
            'threshold_critical' => $dto->thresholdCritical,
            'notes' => $dto->notes,
            'is_active' => $dto->isActive ? 1 : 0,
            'updated_by' => $this->actorId($user),
        ];

        return $data;
    }

    /** @return array<string,mixed> */
    private function definitionData(CreateKpiDefinitionDto $dto): array
    {
        return [
            'kpi_source_id' => $dto->kpiSourceId,
            'code' => $dto->code,
            'name_th' => $dto->nameTh,
            'name_en' => $dto->nameEn,
            'description' => $dto->description,
            'metric_type' => $dto->metricType,
            'calculation_method' => $dto->calculationMethod,
            'unit' => $dto->unit,
            'has_target' => $dto->hasTarget ? 1 : 0,
            'target_type' => $dto->targetType,
            'display_format' => $dto->displayFormat,
            'color_good' => $dto->colorGood,
            'color_warning' => $dto->colorWarning,
            'color_bad' => $dto->colorBad,
            'icon' => $dto->icon,
            'fiscal_year' => $dto->fiscalYear,
            'sort_order' => $dto->sortOrder,
            'is_active' => $dto->isActive ? 1 : 0,
            'kpi_level' => $dto->kpiLevel,
            'indicator_category' => $dto->indicatorCategory,
            'service_goal_text' => $dto->serviceGoalText,
        ];
    }

    /** @param array<string,mixed> $target */
    private function determineStatus(float $actualValue, float $targetValue, array $target): string
    {
        if ($actualValue > $targetValue) {
            return 'exceeded';
        }
        if ($actualValue >= $targetValue) {
            return 'achieved';
        }
        if ($target['threshold_critical'] !== null && $actualValue < (float) $target['threshold_critical']) {
            return 'critical';
        }
        if ($target['threshold_warning'] !== null && $actualValue < (float) $target['threshold_warning']) {
            return 'warning';
        }

        return 'warning';
    }

    /** @param array<string,mixed> $user */
    private function actorId(array $user): ?int
    {
        $id = (int) ($user['id'] ?? 0);

        return $id > 0 ? $id : null;
    }
}
