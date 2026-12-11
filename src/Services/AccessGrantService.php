<?php
declare(strict_types=1);

namespace App\Services;

use App\Dtos\AssignGrantDto;
use App\Repositories\AccessGrantRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;

/**
 * Assigns / revokes role-scope grants to users, with privilege-escalation
 * guards so a non-super actor cannot grant access beyond their own reach.
 */
final class AccessGrantService
{
    public function __construct(
        private readonly AccessGrantRepository $grants = new AccessGrantRepository(),
        private readonly RoleRepository $roles = new RoleRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly UserRepository $users = new UserRepository(),
        private readonly OrganizationRepository $organizations = new OrganizationRepository(),
        private readonly UserVisibility $visibility = new UserVisibility(),
    ) {}

    /**
     * @param array<string,mixed> $actor
     * @return array<int,array>
     */
    public function listForUser(array $actor, int $targetUserId): array
    {
        $scope = $this->resolver->resolve($actor);
        $targetGrants = $this->grants->findByUser($targetUserId);
        if ($scope['isSuperAdmin']) {
            return $targetGrants;
        }
        if (!$this->visibility->canManage($actor, $targetUserId)) {
            return [];
        }

        $manage = $this->visibility->resolveManageScope($actor);
        if ($manage['hasAll']) {
            return $targetGrants;
        }

        return array_values(array_filter(
            $targetGrants,
            static fn (array $grant): bool => $grant['scope_type'] === 'organization'
                && in_array((int) $grant['scope_ref_id'], $manage['orgIds'], true)
        ));
    }

    /**
     * @param array<string,mixed> $actor   the authenticated user performing the action
     * @return array{ok:bool,id?:int,error?:string}
     */
    public function assign(array $actor, int $targetUserId, AssignGrantDto $dto): array
    {
        $role = $this->roles->findById($dto->roleId);
        if ($role === null) {
            return ['ok' => false, 'error' => 'role_not_found'];
        }
        if ((int) $role['is_active'] !== 1) {
            return ['ok' => false, 'error' => 'role_inactive'];
        }

        $actorScope = $this->resolver->resolve($actor);
        $isSuper = $actorScope['isSuperAdmin'];
        $manage = $this->visibility->resolveManageScope($actor);

        $target = $this->users->findById($targetUserId);
        if ($target === null) {
            return ['ok' => false, 'error' => 'user_not_found'];
        }

        // Self-grant guard: non-super actors cannot modify their own grants.
        if (!$isSuper && $targetUserId === (int) ($actor['id'] ?? 0)) {
            return ['ok' => false, 'error' => 'forbidden_self_grant'];
        }

        $rolePerms = $this->roles->getPermissionCodes((int) $role['id']);
        // Escalation guard: only super admin may grant privileged / system roles,
        // roles carrying permissions the actor does not hold, or the global 'all' scope.
        if (!$isSuper && $this->isPrivilegedRole($role, $rolePerms, $actorScope['permissions'])) {
            return ['ok' => false, 'error' => 'forbidden_privileged_role'];
        }
        if (!$isSuper && $dto->scopeType === 'all') {
            return ['ok' => false, 'error' => 'forbidden_all_scope'];
        }

        // Non-super actor may only grant organization scope inside their own
        // user.manage subtree, and must hold every role permission at that org.
        if (!$isSuper && $dto->scopeType === 'organization') {
            $targetOrgId = (int) $dto->scopeRefId;
            if (!$manage['hasAll'] && !in_array($targetOrgId, $manage['orgIds'], true)) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
            foreach ($rolePerms as $perm) {
                $permOrgs = $this->resolver->orgIdsForPermission($actor, $perm);
                if (!$this->resolver->can($actor, $perm) || ($permOrgs !== null && !in_array($targetOrgId, $permOrgs, true))) {
                    return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
                }
            }
        }
        if (!$isSuper && !$this->visibility->canManage($actor, $targetUserId)) {
            return ['ok' => false, 'error' => 'forbidden_target'];
        }
        // category/region grants are super-admin-only until Phase 3 wiring.
        if (!$isSuper && in_array($dto->scopeType, ['category', 'region'], true)) {
            return ['ok' => false, 'error' => 'forbidden_scope_type'];
        }

        if ($dto->scopeType === 'organization'
            && $this->organizations->findById((int) $dto->scopeRefId) === null) {
            return ['ok' => false, 'error' => 'org_not_found'];
        }
        foreach ($this->grants->findByUser($targetUserId) as $existing) {
            if ((int) $existing['role_id'] === $dto->roleId
                && $existing['scope_type'] === $dto->scopeType
                && ($existing['scope_ref_id'] === null ? null : (int) $existing['scope_ref_id']) === $dto->scopeRefId) {
                return ['ok' => false, 'error' => 'duplicate_grant'];
            }
        }

        try {
            $id = $this->grants->insert([
                'user_id' => $targetUserId,
                'role_id' => $dto->roleId,
                'scope_type' => $dto->scopeType,
                'scope_ref_id' => $dto->scopeRefId,
                'is_active' => 1,
                'created_by' => (int) ($actor['id'] ?? 0),
            ]);
        } catch (\Throwable $e) {
            error_log('[AccessGrantService::assign] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'grant_failed'];
        }

        $this->resolver->clearCache();
        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,error?:string}
     */
    public function revoke(array $actor, int $grantId): array
    {
        $grant = $this->grants->findById($grantId);
        if ($grant === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $actorScope = $this->resolver->resolve($actor);
        $isSuper = $actorScope['isSuperAdmin'];
        $manage = $this->visibility->resolveManageScope($actor);

        // Non-super actors cannot revoke their own grants (self-lockout of an
        // admin path is a super-admin action).
        if (!$isSuper && (int) ($grant['user_id'] ?? 0) === (int) ($actor['id'] ?? 0)) {
            return ['ok' => false, 'error' => 'forbidden_self_revoke'];
        }

        if (!$isSuper) {
            // Mirror assign(): revoking a privileged/system role (or one with
            // permissions the actor lacks) is super-admin-only, otherwise an
            // org_admin could strip privileged grants inside their subtree.
            $role = $this->roles->findById((int) ($grant['role_id'] ?? 0));
            if ($role !== null) {
                $rolePerms = $this->roles->getPermissionCodes((int) $role['id']);
                if ($this->isPrivilegedRole($role, $rolePerms, $actorScope['permissions'])) {
                    return ['ok' => false, 'error' => 'forbidden_privileged_role'];
                }
            }

            // Non-super may only revoke org-scoped grants inside their subtree.
            if ($grant['scope_type'] !== 'organization'
                || (!$manage['hasAll'] && !in_array((int) $grant['scope_ref_id'], $manage['orgIds'], true))) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
            if (!$this->visibility->canManage($actor, (int) ($grant['user_id'] ?? 0))) {
                return ['ok' => false, 'error' => 'forbidden_target'];
            }
        }

        $deleted = $this->grants->delete($grantId);
        if ($deleted) {
            $this->resolver->clearCache();
        }
        return ['ok' => $deleted];
    }

    /**
     * System roles, escalation-capable permissions, and any permission the
     * actor lacks are reserved for the super admin.
     *
     * @param array<string,mixed> $role
     * @param list<string> $rolePerms
     * @param list<string> $actorPerms
     */
    private function isPrivilegedRole(array $role, array $rolePerms, array $actorPerms): bool
    {
        return (int) ($role['is_system'] ?? 0) === 1
            || in_array('role.manage', $rolePerms, true)
            || in_array('org.manage', $rolePerms, true)
            || array_diff($rolePerms, $actorPerms) !== [];
    }

}
