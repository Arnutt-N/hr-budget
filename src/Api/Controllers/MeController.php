<?php
declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Repositories\PermissionRepository;
use App\Services\AccessScopeResolver;

/**
 * GET /api/v1/me/permissions — effective permissions + org scope of the
 * current user, so the SPA can drive button/menu visibility.
 */
final class MeController
{
    public function __construct(
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly PermissionRepository $permissions = new PermissionRepository(),
    ) {}

    public function permissions(): void
    {
        $user = AuthMiddleware::require();
        $userId = (int) ($user['id'] ?? 0);
        $scope = $this->resolver->resolve($user);
        $recordScope = $scope['isSuperAdmin']
            ? ['hasAll' => true, 'orgIds' => []]
            : $this->resolver->resolveForPermission($userId, 'disbursement.record');
        $kpiManageScope = $scope['isSuperAdmin']
            ? ['hasAll' => true, 'orgIds' => []]
            : $this->resolver->resolveForPermission($userId, 'kpi.manage');

        // Expand super-admin wildcard to the concrete catalogue for the UI.
        $perms = $scope['permissions'];
        if ($scope['isSuperAdmin']) {
            $perms = array_map(static fn ($p) => $p['code'], $this->permissions->findAll());
        }

        ApiResponse::ok([
            'user_id' => $userId,
            'is_super_admin' => $scope['isSuperAdmin'],
            'has_all_orgs' => $scope['hasAll'],
            'permissions' => $perms,
            'organization_ids' => $scope['orgIds'],
            'disbursement_record_scope' => [
                'has_all_orgs' => $recordScope['hasAll'],
                'organization_ids' => $recordScope['orgIds'],
            ],
            'kpi_manage_scope' => [
                'has_all_orgs' => $kpiManageScope['hasAll'],
                'organization_ids' => $kpiManageScope['orgIds'],
            ],
        ]);
    }
}
