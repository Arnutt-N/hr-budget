<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\StrategicRepository;

/**
 * Strategic linkage and expenditure-nature reads (migrations 106/107).
 *
 * Read-only; both scoped to the caller's RBAC org subtree with an explicit
 * foreign org_id denying the read (null -> 403). The expenditure-nature owner
 * follows the same four-column hierarchy expression as the plan reports.
 */
final class StrategicService
{
    public function __construct(
        private readonly StrategicRepository $repo = new StrategicRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function strategicLinks(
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
            'nodes' => $this->repo->activeNodes(),
            'links' => $this->repo->links(
                $fiscalYear,
                null,
                AccessScopeResolver::idsFilter($resolved['effectiveOrgIds'], 'l.organization_id'),
            ),
        ];
    }

    /**
     * Recurring vs capital spending for one fiscal year.
     *
     * @param array<string,mixed> $user
     * @param int|list<int>|null $organizationIds
     * @return array<string,mixed>|null null = explicit org outside the caller's scope
     */
    public function expenditureNature(
        array $user,
        int $fiscalYear,
        int|array|null $organizationIds = null,
        bool $exactOrgs = false,
    ): ?array {
        $resolved = $this->resolver->resolveOrgFilterScope($user, $organizationIds, $exactOrgs);
        if ($resolved['denied']) {
            return null;
        }

        $rows = $this->repo->expenditureNature(
            $fiscalYear,
            null,
            AccessScopeResolver::idsFilter($resolved['effectiveOrgIds'], StrategicRepository::ORG_EXPR),
        );

        $totals = ['total_allocated' => 0.0, 'manual_allocated' => 0.0, 'computed_allocated' => 0.0, 'line_count' => 0];
        foreach ($rows as $row) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] += (float) $row[$key];
            }
        }

        return [
            'fiscal_year' => $fiscalYear,
            'organization_id' => $resolved['singleOrgId'],
            'organization_ids' => $resolved['requestedIds'],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

}
