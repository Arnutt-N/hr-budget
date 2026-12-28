<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\UpsertCommitmentDto;
use App\Repositories\CommitmentRepository;

/**
 * Multi-year commitments (migration 109): CRUD with soft delete and the
 * per-year schedule sync.
 *
 * Reads are scoped to the caller's RBAC org subtree; an explicit foreign
 * org_id denies the read (null -> 403). Writes re-check the budget.edit reach
 * of both the existing row and the requested organization (BOLA), then write
 * the parent and its schedules in one transaction.
 */
final class CommitmentService
{
    public function __construct(
        private readonly CommitmentRepository $repo = new CommitmentRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds
     * @return array<int,array<string,mixed>>|null null = explicit org outside the caller's scope
     */
    public function list(
        array $user,
        int $fiscalYear,
        int|array|null $organizationIds = null,
        ?string $status = null,
        ?string $budgetSource = null,
        ?int $provinceId = null,
        bool $exactOrgs = false,
    ): ?array {
        $resolved = $this->resolver->resolveOrgFilterScope($user, $organizationIds, $exactOrgs);
        if ($resolved['denied']) {
            return null;
        }

        return $this->repo->list(
            $fiscalYear,
            null,
            $status,
            $budgetSource,
            $provinceId,
            AccessScopeResolver::idsFilter($resolved['effectiveOrgIds'], 'c.organization_id'),
        );
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null null = missing or outside the caller's scope
     */
    public function show(array $user, int $id): ?array
    {
        $commitment = $this->repo->find($id);
        if ($commitment === null) {
            return null;
        }
        $orgIds = $this->resolver->readOrgIds($user);
        if (!AccessScopeResolver::allowsOrg($orgIds, (int) $commitment['organization_id'])) {
            return null;
        }
        $commitment['schedules'] = $this->repo->schedules($id);

        return $commitment;
    }

    /** @param array<string,mixed> $user @return array{ok:bool,id?:int,error?:string} */
    public function create(array $user, UpsertCommitmentDto $dto): array
    {
        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null && !in_array($dto->organizationId, $reach, true)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }
        if (!$this->repo->organizationExists($dto->organizationId)) {
            return ['ok' => false, 'error' => 'organization_not_found'];
        }
        if (!$this->repo->referencesExist($dto->planId, $dto->projectId, $dto->activityId, $dto->expenseTypeId)
            || !$this->repo->provinceDistrictExist($dto->provinceId, $dto->districtId)) {
            return ['ok' => false, 'error' => 'reference_not_found'];
        }

        Database::beginTransaction();
        try {
            $id = $this->repo->create($dto->commitmentData());
            $this->repo->replaceSchedules($id, $dto->scheduleData());
            Database::commit();

            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[CommitmentService::create] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function update(array $user, int $id, UpsertCommitmentDto $dto): array
    {
        $commitment = $this->repo->find($id);
        if ($commitment === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null) {
            $rowOrg = (int) ($commitment['organization_id'] ?? 0);
            if (!in_array($rowOrg, $reach, true) || !in_array($dto->organizationId, $reach, true)) {
                return ['ok' => false, 'error' => 'forbidden'];
            }
        }
        if (!$this->repo->organizationExists($dto->organizationId)) {
            return ['ok' => false, 'error' => 'organization_not_found'];
        }
        if (!$this->repo->referencesExist($dto->planId, $dto->projectId, $dto->activityId, $dto->expenseTypeId)
            || !$this->repo->provinceDistrictExist($dto->provinceId, $dto->districtId)) {
            return ['ok' => false, 'error' => 'reference_not_found'];
        }

        Database::beginTransaction();
        try {
            $this->repo->update($id, $dto->commitmentData());
            $this->repo->replaceSchedules($id, $dto->scheduleData());
            Database::commit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[CommitmentService::update] {$e->getMessage()}");

            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /** @param array<string,mixed> $user @return array{ok:bool,error?:string} */
    public function delete(array $user, int $id): array
    {
        $commitment = $this->repo->find($id);
        if ($commitment === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $reach = $this->resolver->orgIdsForPermission($user, 'budget.edit');
        if ($reach !== null && !in_array((int) ($commitment['organization_id'] ?? 0), $reach, true)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $this->repo->softDelete($id);

        return ['ok' => true];
    }

    /**
     * Commitment burden grouped by schedule fiscal year and type.
     *
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function summary(
        array $user,
        int $fiscalYear,
        int|array|null $organizationIds = null,
        bool $exactOrgs = false,
    ): ?array {
        $resolved = $this->resolver->resolveOrgFilterScope($user, $organizationIds, $exactOrgs);
        if ($resolved['denied']) {
            return null;
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $resolved['singleOrgId'],
            'organization_ids' => $resolved['requestedIds'],
            'rows' => $this->repo->summary(
                $fiscalYear,
                null,
                AccessScopeResolver::idsFilter($resolved['effectiveOrgIds'], 'c.organization_id'),
            ),
        ];
    }

}
