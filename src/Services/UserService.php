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
        private readonly UserVisibility $visibility = new UserVisibility(),
        private readonly ?string $jwtDir = null,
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
            $manageScope = $this->visibility->resolveManageScope($actor);
            $orgIds = $manageScope['hasAll'] ? null : $manageScope['orgIds'];
            $permissionScopes = [];
            foreach ($scope['permissions'] as $permission) {
                $permissionScopes[$permission] = $this->resolver->orgIdsForPermission($actor, $permission);
            }
            $total = $this->repo->countManageable($orgIds, $actorId, $permissionScopes);
            $data = $this->repo->findManageable($orgIds, $actorId, $permissionScopes, $perPage, $offset);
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
        if (!$this->visibility->canManage($actor, $id)) {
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
        $manageScope = $this->visibility->resolveManageScope($actor);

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

        if (!$this->visibility->canManage($actor, $id)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $actorId = (int) ($actor['id'] ?? 0);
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
        $needsRevocation = $dto->password !== null || $deactivated || $roleChanged;
        $marker = $needsRevocation ? Jwt::snapshotUserRevocation($id, $this->jwtDir) : null;
        $staged = $needsRevocation ? $this->revokeSessions($id) : null;
        if ($needsRevocation && $staged === null) {
            return ['ok' => false, 'error' => 'revoke_failed'];
        }
        try {
            $ok = $this->repo->update($id, $updateData);
        } catch (\PDOException) {
            $this->restoreSessions($id, $marker, $staged);
            return ['ok' => false, 'error' => 'update_conflict'];
        }
        if (!$ok) {
            $this->restoreSessions($id, $marker, $staged);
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

        if (!$this->visibility->canManage($actor, $targetId)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $marker = Jwt::snapshotUserRevocation($targetId, $this->jwtDir);
        $staged = $this->revokeSessions($targetId);
        if ($staged === null) {
            return ['ok' => false, 'error' => 'revoke_failed'];
        }
        try {
            $deleted = $this->repo->delete($targetId);
        } catch (\PDOException) {
            $this->restoreSessions($targetId, $marker, $staged);
            return ['ok' => false, 'error' => 'delete_conflict'];
        }
        if (!$deleted) {
            $this->restoreSessions($targetId, $marker, $staged);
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
        if (($actor['role'] ?? 'viewer') === 'viewer' && $targetRole === 'editor') {
            return false;
        }
        return true;
    }

    /** Stage the marker before the write, then restore it if the write fails. */
    private function revokeSessions(int $userId): ?string
    {
        try {
            return Jwt::revokeUser($userId, 0, $this->jwtDir);
        } catch (\Throwable $e) {
            error_log("[UserService::revokeSessions] {$e->getMessage()}");
            return null;
        }
    }

    private function restoreSessions(int $userId, ?string $marker, ?string $staged): void
    {
        if ($staged === null) {
            return;
        }
        try {
            Jwt::restoreUserRevocation($userId, $marker, $staged, $this->jwtDir);
        } catch (\Throwable $e) {
            error_log("[UserService::restoreSessions] {$e->getMessage()}");
        }
    }
}
