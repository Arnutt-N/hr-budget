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

        if ($scope['isSuperAdmin'] || $scope['hasAll']) {
            $total = $this->repo->count();
            $data = $this->repo->findAll($perPage, $offset);
            if (!$scope['isSuperAdmin']) {
                $data = array_values(array_filter(
                    $data,
                    static fn (array $u): bool => ($u['role'] ?? '') !== 'admin'
                ));
            }
        } else {
            $total = $this->repo->countForScope($scope['orgIds'], $actorId);
            $data = $this->repo->findAllForScope($scope['orgIds'], $actorId, $perPage, $offset);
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
        if (!$this->canManageTarget($scope, (int) ($actor['id'] ?? 0), $target)) {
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
        if (!$scope['isSuperAdmin'] && $dto->role === 'admin') {
            return ['ok' => false, 'error' => 'forbidden_admin_role'];
        }

        $actorId = (int) ($actor['id'] ?? 0);
        $needsOrgAnchor = !$scope['isSuperAdmin'] && !$scope['hasAll'];
        if ($needsOrgAnchor && $scope['orgIds'] === []) {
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
                $anchorOrgId = $this->resolveActorRootOrgId($actorId, $scope['orgIds']);
                if ($viewerRole !== null && $anchorOrgId !== null) {
                    $this->grants->insert([
                        'user_id' => $id,
                        'role_id' => (int) $viewerRole['id'],
                        'scope_type' => 'organization',
                        'scope_ref_id' => $anchorOrgId,
                        'is_active' => 1,
                        'created_by' => $actorId,
                    ]);
                }
            }

            Database::commit();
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

        if (!$this->canManageTarget($scope, $actorId, $existing)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        if (!$scope['isSuperAdmin'] && $dto->role === 'admin') {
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
        if (!$this->canManageTarget($scope, $actorId, $existing)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        if (!$this->repo->delete($targetId)) {
            return ['ok' => false, 'error' => 'delete_failed'];
        }

        Jwt::revokeUser($targetId);
        return ['ok' => true];
    }

    /**
     * @param array<string,mixed> $actorScope
     * @param array<string,mixed> $target
     */
    private function canManageTarget(array $actorScope, int $actorId, array $target): bool
    {
        if ($actorScope['isSuperAdmin']) {
            return true;
        }
        if (($target['role'] ?? '') === 'admin') {
            return false;
        }
        $targetId = (int) ($target['id'] ?? 0);
        if ($targetId === $actorId) {
            return true;
        }
        if ($actorScope['hasAll']) {
            return true;
        }
        if ($actorScope['orgIds'] === []) {
            return false;
        }

        $targetGrants = $this->grants->findByUser($targetId);
        if ($targetGrants === []) {
            return false;
        }

        foreach ($targetGrants as $grant) {
            if (($grant['scope_type'] ?? '') !== 'organization') {
                return false;
            }
            if (!in_array((int) ($grant['scope_ref_id'] ?? 0), $actorScope['orgIds'], true)) {
                return false;
            }
        }
        return true;
    }

    /** @param array<int,int> $orgIds */
    private function resolveActorRootOrgId(int $actorId, array $orgIds): ?int
    {
        foreach ($this->grants->findActiveByUser($actorId) as $grant) {
            if (($grant['scope_type'] ?? '') === 'organization' && $grant['scope_ref_id'] !== null) {
                return (int) $grant['scope_ref_id'];
            }
        }
        return $orgIds[0] ?? null;
    }
}
