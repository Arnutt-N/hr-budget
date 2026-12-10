<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\MtefRepository;

/**
 * MTEF projections and outside-budget fund status (migrations 107/108).
 *
 * Read-only; every response is scoped to the caller's RBAC org subtree and an
 * explicit foreign org_id denies the read (null -> 403).
 */
final class MtefService
{
    public function __construct(
        private readonly MtefRepository $repo = new MtefRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function summary(array $user, int $baseFiscalYear, ?int $organizationId = null): ?array
    {
        $orgIds = $this->resolver->readOrgIds($user);
        if (!AccessScopeResolver::allowsOrg($orgIds, $organizationId)) {
            return null;
        }

        return [
            'base_fiscal_year' => $baseFiscalYear,
            'organization_id' => $organizationId,
            'rows' => $this->repo->summary(
                $baseFiscalYear,
                $organizationId,
                AccessScopeResolver::idsFilter($orgIds),
            ),
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public function byAgency(array $user, int $baseFiscalYear): array
    {
        $orgIds = $this->resolver->readOrgIds($user);

        return [
            'base_fiscal_year' => $baseFiscalYear,
            'rows' => $this->repo->byAgency($baseFiscalYear, AccessScopeResolver::idsFilter($orgIds, 'm.organization_id')),
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function nonBudgetaryFunds(array $user, int $baseFiscalYear, ?int $organizationId = null): ?array
    {
        $orgIds = $this->resolver->readOrgIds($user);
        if (!AccessScopeResolver::allowsOrg($orgIds, $organizationId)) {
            return null;
        }

        return [
            'base_fiscal_year' => $baseFiscalYear,
            'organization_id' => $organizationId,
            'rows' => $this->repo->fundPlans(
                $baseFiscalYear,
                $organizationId,
                AccessScopeResolver::idsFilter($orgIds, 'f.organization_id'),
            ),
        ];
    }

}
