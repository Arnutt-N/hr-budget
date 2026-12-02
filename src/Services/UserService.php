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
            $manageScope = $this->resolver->resolveForPermission($actorId, 'user.manage');
            $orgIds = $manageScope['hasAll'] ? null : $manageScope['orgIds'];
            $total = $this->repo->countManageable($orgIds, $actorId, $scope['permissions']);
            $data = $this->repo->findManageable($orgIds, $actorId, $scope['permissions'], $perPage, $offset);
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
            : $this->resolver->resolveForPermission($actorId, 'user.manage');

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

        $roleChanged = $dto->role !== null && $dto->role !== ($existing['role'] ?? '');
        if ($roleChanged && !$this->canAssignLegacyRole($scope, $actor, $dto->role)) {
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

        $deactivated = $dto->isActive === false;
        if ($dto->password !== null || $deactivated || $roleChanged) {
            if (!$this->revokeSessions($id)) {
                return ['ok' => false, 'error' => 'revoke_failed'];
            }
        }

        $ok = $this->repo->update($id, $updateData);
        if (!$ok) {
            return ['ok' => false, 'error' => 'update_failed'];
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

        if (!$this->revokeSessions($targetId)) {
            return ['ok' => false, 'error' => 'revoke_failed'];
        }

        if (!$this->repo->delete($targetId)) {
            return ['ok' => false, 'error' => 'delete_failed'];
        }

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

        $targetGrants = array_values(array_filter(
            $this->grants->findByUser($targetId),
            static fn (array $g): bool => (int) ($g['is_active'] ?? 0) === 1 && (int) ($g['role_is_active'] ?? 0) === 1
        ));
        foreach ($targetGrants as $grant) {
            if ((int) ($grant['role_is_system'] ?? 0) === 1) {
                return false;
            }
        }

        $targetScope = $this->resolver->resolve($target);
        if (array_diff($targetScope['permissions'], $actorScope['permissions']) !== []) {
            return false;
        }

        $manageScope = $this->resolver->resolveForPermission($actorId, 'user.manage');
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

    /** Revoke before the write so an unwritable store never leaves a live session behind. */
    private function revokeSessions(int $userId): bool
    {
        try {
            Jwt::revokeUser($userId);
            return true;
        } catch (\Throwable $e) {
            error_log("[UserService::revokeSessions] {$e->getMessage()}");
            return false;
        }
    }
}
