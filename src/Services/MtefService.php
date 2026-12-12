<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\MtefRepository;

/**
 * MTEF projections and outside-budget fund status (migrations 107/108).
 *
 * Read-only; every response is scoped to the caller's RBAC org subtree and an
 * explicit foreign org_id denies the read (null -> 403).
 *
 * PR-07 base-year check: a projection row is publishable only when its
 * base_fiscal_year is present and its projection_type matches the
 * base->target relation (actual_prior / approved_act / forward_estimate).
 */
final class MtefService
{
    private const FY_MIN = 2500;

    private const FY_MAX = 2600;

    public function __construct(
        private readonly MtefRepository $repo = new MtefRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * PR-07 gate over one projection row (keys mirror mtef_projections):
     * base_fiscal_year must be a valid fiscal year and projection_type must
     * agree with it. Returns an error string, or null when publishable.
     *
     * @param array<string,mixed> $row
     */
    public static function baseYearError(array $row): ?string
    {
        $base = $row['base_fiscal_year'] ?? null;
        $target = $row['target_fiscal_year'] ?? null;
        if ($base === null || $target === null || !is_numeric($base) || !is_numeric($target)) {
            return 'missing_base_year';
        }
        $baseYear = (int) $base;
        if ($baseYear < self::FY_MIN || $baseYear > self::FY_MAX) {
            return 'invalid_base_year';
        }
        $expected = self::projectionType($baseYear, (int) $target);

        return (($row['projection_type'] ?? '') === $expected) ? null : 'projection_type_mismatch';
    }

    /** Mirror of etl_khaodaeng_moj.projection_type(). */
    public static function projectionType(int $baseYear, int $targetYear): string
    {
        if ($targetYear < $baseYear) {
            return 'actual_prior';
        }

        return $targetYear === $baseYear ? 'approved_act' : 'forward_estimate';
    }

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
