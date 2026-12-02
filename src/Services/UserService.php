<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Jwt;
use App\Dtos\CreateUserDto;
use App\Dtos\UpdateUserDto;
use App\Repositories\AccessGrantRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;

final class UserService
{
    public function __construct(
        private readonly UserRepository $repo = new UserRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly AccessGrantRepository $grants = new AccessGrantRepository(),
        private readonly RoleRepository $roles = new RoleRepository(),
    ) {}

    /**
     * @param array<string,mixed> $actor
     * @return array{data: array[], meta: array}
     */
    public function list(array $actor, int $page = 1, int $perPage = 50): array
    {
        if (!$this->resolver->can($actor, 'user.manage')) {
            return [
                'data' => [],
                'meta' => [
                    'total' => 0,
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => 0,
                ],
            ];
        }

        $offset = ($page - 1) * $perPage;
        $scope = $this->resolver->resolve($actor);
        $actorId = (int) ($actor['id'] ?? 0);

        if ($scope['isSuperAdmin']) {
            $total = $this->repo->count();
            $data = $this->repo->findAll($perPage, $offset);
        } else {
            $manageScope = $this->resolveUserManageScope($actorId);
            if ($manageScope['hasAll']) {
                $total = $this->repo->countNonAdmin();
                $data = $this->repo->findAllNonAdmin($perPage, $offset);
            } else {
                $total = $this->repo->countForScope($manageScope['orgIds'], $actorId);
                $data = $this->repo->findAllForScope($manageScope['orgIds'], $actorId, $perPage, $offset);
            }
        }

        return [
            'data' => $data,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
        ];
    }

    /** @param array<string,mixed> $actor */
    public function findByIdForActor(array $actor, int $id): ?array
    {
        if (!$this->resolver->can($actor, 'user.manage')) {
            return null;
        }
        $target = $this->repo->findById($id);
        if ($target === null) {
            return null;
        }
        $scope = $this->resolver->resolve($actor);
        if (!$this->canManageTarget($scope, $actor, $target)) {
            return null;
        }
        return $target;
    }

    public function findById(int $id): ?array
    {
        return $this->repo->findById($id);
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,id?:int,error?:string}
     */
    public function create(array $actor, CreateUserDto $dto): array
    {
        if (!$this->resolver->can($actor, 'user.manage')) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $scope = $this->resolver->resolve($actor);
        if (!$this->canAssignLegacyRole($scope, $actor, $dto->role)) {
            return ['ok' => false, 'error' => 'forbidden_admin_role'];
        }

        $actorId = (int) ($actor['id'] ?? 0);
        $manageScope = $scope['isSuperAdmin']
            ? ['hasAll' => true, 'orgIds' => [], 'anchorOrgId' => null]
            : $this->resolveUserManageScope($actorId);

        $needsOrgAnchor = !$scope['isSuperAdmin'] && !$manageScope['hasAll'];
        if ($needsOrgAnchor && ($manageScope['orgIds'] === [] || $manageScope['anchorOrgId'] === null)) {
            return ['ok' => false, 'error' => 'forbidden_no_org_scope'];
        }

        if ($this->repo->emailExists($dto->email)) {
            return ['ok' => false, 'error' => 'duplicate_email'];
        }

        Database::beginTransaction();
        try {
            $id = $this->repo->insert([
                'email' => $dto->email,
                'password' => password_hash($dto->password, PASSWORD_DEFAULT),
                'name' => $dto->name,
                'role' => $dto->role,
                'is_active' => $dto->isActive ? 1 : 0,
                'department' => $dto->department,
            ]);

            if ($needsOrgAnchor) {
                $viewerRole = $this->roles->findByCode('viewer');
                if ($viewerRole === null || (int) ($viewerRole['is_active'] ?? 0) !== 1) {
                    Database::rollback();
                    return ['ok' => false, 'error' => 'anchor_role_unavailable'];
                }
                $this->grants->insert([
                    'user_id' => $id,
                    'role_id' => (int) $viewerRole['id'],
                    'scope_type' => 'organization',
                    'scope_ref_id' => $manageScope['anchorOrgId'],
                    'is_active' => 1,
                    'created_by' => $actorId,
                ]);
            }

            Database::commit();
            if ($needsOrgAnchor) {
                $this->resolver->clearCache();
            }
            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[UserService::create] {$e->getMessage()}");
            return ['ok' => false, 'error' => 'create_failed'];
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,error?:string}
     */
    public function update(array $actor, int $id, UpdateUserDto $dto): array
    {
        if (!$this->resolver->can($actor, 'user.manage')) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $scope = $this->resolver->resolve($actor);
        $actorId = (int) ($actor['id'] ?? 0);

        if (!$this->canManageTarget($scope, $actor, $existing)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        if ($dto->role !== null && !$this->canAssignLegacyRole($scope, $actor, $dto->role)) {
            return ['ok' => false, 'error' => 'forbidden_admin_role'];
        }

        if ($id === $actorId) {
            if ($dto->role !== null && $dto->role !== ($existing['role'] ?? '')) {
                return ['ok' => false, 'error' => 'cannot_self_change_role'];
            }
            if ($dto->isActive === false) {
                return ['ok' => false, 'error' => 'cannot_self_deactivate'];
            }
        }

        if ($dto->email !== null && $this->repo->emailExists($dto->email, $id)) {
            return ['ok' => false, 'error' => 'duplicate_email'];
        }

        $updateData = [];
        if ($dto->email !== null) $updateData['email'] = $dto->email;
        if ($dto->password !== null) $updateData['password'] = password_hash($dto->password, PASSWORD_DEFAULT);
        if ($dto->name !== null) $updateData['name'] = $dto->name;
        if ($dto->role !== null) $updateData['role'] = $dto->role;
        if ($dto->isActive !== null) $updateData['is_active'] = $dto->isActive ? 1 : 0;
        if ($dto->department !== null) $updateData['department'] = $dto->department;

        if (empty($updateData)) {
            return ['ok' => true];
        }

        $ok = $this->repo->update($id, $updateData);
        if (!$ok) {
            return ['ok' => false, 'error' => 'update_failed'];
        }

        $deactivated = $dto->isActive === false;
        $roleChanged = $dto->role !== null && $dto->role !== ($existing['role'] ?? '');
        if ($dto->password !== null || $deactivated || $roleChanged) {
            Jwt::revokeUser($id);
        }

        return ['ok' => true];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,error?:string}
     */
    public function delete(array $actor, int $targetId): array
    {
        if (!$this->resolver->can($actor, 'user.manage')) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId === $targetId) {
            return ['ok' => false, 'error' => 'cannot_self_delete'];
        }

        $existing = $this->repo->findById($targetId);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        $scope = $this->resolver->resolve($actor);
        if (!$this->canManageTarget($scope, $actor, $existing)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        if (!$this->repo->delete($targetId)) {
            return ['ok' => false, 'error' => 'delete_failed'];
        }

        Jwt::revokeUser($targetId);
        $this->resolver->clearCache();
        return ['ok' => true];
    }

    /**
     * @param array<string,mixed> $actorScope
     * @param array<string,mixed> $actor
     */
    private function canAssignLegacyRole(array $actorScope, array $actor, string $targetRole): bool
    {
        if ($actorScope['isSuperAdmin']) {
            return true;
        }
        if ($targetRole === 'admin') {
            return false;
        }
        // A legacy viewer cannot create or promote an editor who can mutate Vault files.
        if (($actor['role'] ?? 'viewer') === 'viewer' && $targetRole === 'editor') {
            return false;
        }
        return true;
    }

    /**
     * @param array<string,mixed> $actorScope
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     */
    private function canManageTarget(array $actorScope, array $actor, array $target): bool
    {
        if ($actorScope['isSuperAdmin']) {
            return true;
        }
        if (($target['role'] ?? '') === 'admin') {
            return false;
        }

        $actorId = (int) ($actor['id'] ?? 0);
        $targetId = (int) ($target['id'] ?? 0);
        if ($targetId === $actorId) {
            return true;
        }

        $targetGrants = $this->grants->findByUser($targetId);
        foreach ($targetGrants as $grant) {
            $role = $this->roles->findById((int) ($grant['role_id'] ?? 0));
            if ($role !== null && (int) ($role['is_system'] ?? 0) === 1) {
                return false;
            }
        }

        $targetScope = $this->resolver->resolve($target);
        if (array_diff($targetScope['permissions'], $actorScope['permissions']) !== []) {
            return false;
        }

        $manageScope = $this->resolveUserManageScope($actorId);
        if ($manageScope['hasAll']) {
            return true;
        }
        if ($manageScope['orgIds'] === [] || $targetGrants === []) {
            return false;
        }

        foreach ($targetGrants as $grant) {
            if (($grant['scope_type'] ?? '') !== 'organization') {
                return false;
            }
            if (!in_array((int) ($grant['scope_ref_id'] ?? 0), $manageScope['orgIds'], true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Compute the actor's reach strictly from active grants whose role carries
     * `user.manage`, so a separate read-only `scope_type='all'` grant cannot
     * widen user management across all organizations.
     *
     * @return array{hasAll:bool,orgIds:array<int,int>,anchorOrgId:?int}
     */
    private function resolveUserManageScope(int $actorId): array
    {
        $hasAll = false;
        $rootOrgIds = [];
        $permCache = [];

        foreach ($this->grants->findActiveByUser($actorId) as $grant) {
            $roleId = (int) ($grant['role_id'] ?? 0);
            if (!isset($permCache[$roleId])) {
                $permCache[$roleId] = $this->roles->getPermissionCodes($roleId);
            }
            if (!in_array('user.manage', $permCache[$roleId], true)) {
                continue;
            }
            if (($grant['scope_type'] ?? '') === 'all') {
                $hasAll = true;
            } elseif (($grant['scope_type'] ?? '') === 'organization' && $grant['scope_ref_id'] !== null) {
                $rootOrgIds[] = (int) $grant['scope_ref_id'];
            }
        }

        $rootOrgIds = array_values(array_unique($rootOrgIds));
        return [
            'hasAll' => $hasAll,
            'orgIds' => $hasAll ? [] : $this->resolver->expandDescendants($rootOrgIds),
            'anchorOrgId' => $rootOrgIds[0] ?? null,
        ];
    }
}
