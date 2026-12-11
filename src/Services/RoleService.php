<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\CreateRoleDto;
use App\Dtos\UpdateRoleDto;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;

/**
 * Business logic for managing RBAC roles and their permission sets.
 */
final class RoleService
{
    public function __construct(
        private readonly RoleRepository $roles = new RoleRepository(),
        private readonly PermissionRepository $permissions = new PermissionRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /** @return array<int,array> roles enriched with their permission codes */
    public function list(): array
    {
        return $this->roles->findAllWithPermissions(true);
    }

    public function findById(int $id): ?array
    {
        $role = $this->roles->findById($id);
        if ($role === null) {
            return null;
        }
        $role['permissions'] = $this->roles->getPermissionCodes($id);
        return $role;
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,id?:int,error?:string}
     */
    public function create(array $actor, CreateRoleDto $dto): array
    {
        if (!$this->hasGlobalRoleManage($actor)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        if ($dto->permissions !== null && !$this->hasAllPermissionsGlobally($actor, $dto->permissions)) {
            return ['ok' => false, 'error' => 'forbidden_permissions'];
        }

        if ($this->roles->findByCode($dto->code) !== null) {
            return ['ok' => false, 'error' => 'duplicate_code'];
        }

        Database::beginTransaction();
        try {
            $id = $this->roles->insert([
                'code' => $dto->code,
                'name_th' => $dto->nameTh,
                'name_en' => $dto->nameEn,
                'description' => $dto->description,
                'is_system' => 0,
                'is_active' => 1,
            ]);
            if ($dto->permissions !== null) {
                $this->roles->setPermissions($id, $this->permissions->idsForCodes($dto->permissions));
            }
            Database::commit();
            $this->resolver->clearCache();
            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[RoleService::create] {$e->getMessage()}");
            return ['ok' => false, 'error' => 'transaction_failed'];
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,error?:string}
     */
    public function update(array $actor, int $id, UpdateRoleDto $dto): array
    {
        if (!$this->hasGlobalRoleManage($actor)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $role = $this->roles->findById($id);
        if ($role === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $isSystem = (int) $role['is_system'] === 1;

        if ($isSystem && $dto->isActive === false) {
            return ['ok' => false, 'error' => 'cannot_disable_system_role'];
        }
        if ($isSystem && $dto->permissions !== null) {
            return ['ok' => false, 'error' => 'cannot_modify_system_role_permissions'];
        }

        if (!$this->resolver->resolve($actor)['isSuperAdmin']) {
            $existingPerms = $this->roles->getPermissionCodes($id);
            if (!$this->hasAllPermissionsGlobally($actor, $existingPerms)) {
                return ['ok' => false, 'error' => 'forbidden_permissions'];
            }
            if ($dto->permissions !== null && !$this->hasAllPermissionsGlobally($actor, $dto->permissions)) {
                return ['ok' => false, 'error' => 'forbidden_permissions'];
            }
        }

        $data = [];
        if ($dto->nameTh !== null) {
            $data['name_th'] = $dto->nameTh;
        }
        if ($dto->nameEn !== null) {
            $data['name_en'] = $dto->nameEn;
        }
        if ($dto->description !== null) {
            $data['description'] = $dto->description;
        }
        if ($dto->isActive !== null) {
            $data['is_active'] = $dto->isActive ? 1 : 0;
        }
        if ($dto->sortOrder !== null) {
            $data['sort_order'] = $dto->sortOrder;
        }
        Database::beginTransaction();
        try {
            if ($data !== []) {
                $this->roles->update($id, $data);
            }
            if ($dto->permissions !== null) {
                $this->roles->setPermissions($id, $this->permissions->idsForCodes($dto->permissions));
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[RoleService::update] {$e->getMessage()}");
            return ['ok' => false, 'error' => 'transaction_failed'];
        }
        $this->resolver->clearCache();
        return ['ok' => true];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{ok:bool,error?:string}
     */
    public function delete(array $actor, int $id): array
    {
        if (!$this->hasGlobalRoleManage($actor)) {
            return ['ok' => false, 'error' => 'forbidden'];
        }

        $role = $this->roles->findById($id);
        if ($role === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ((int) $role['is_system'] === 1) {
            return ['ok' => false, 'error' => 'cannot_delete_system_role'];
        }

        $existingPerms = $this->roles->getPermissionCodes($id);
        if (!$this->hasAllPermissionsGlobally($actor, $existingPerms)) {
            return ['ok' => false, 'error' => 'forbidden_permissions'];
        }

        if ($this->roles->countGrants($id) > 0) {
            return ['ok' => false, 'error' => 'role_in_use'];
        }
        try {
            $deleted = $this->roles->delete($id);
        } catch (\PDOException) {
            return ['ok' => false, 'error' => 'role_in_use'];
        }
        if (!$deleted) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $this->resolver->clearCache();
        return ['ok' => true];
    }

    /** @return array<int,array> the fixed permission catalogue */
    public function listPermissions(): array
    {
        return $this->permissions->findAll();
    }

    /** @param array<string,mixed> $actor */
    private function hasGlobalRoleManage(array $actor): bool
    {
        return $this->resolver->can($actor, 'role.manage')
            && $this->resolver->orgIdsForPermission($actor, 'role.manage') === null;
    }

    /**
     * @param array<string,mixed> $actor
     * @param string[] $perms
     */
    private function hasAllPermissionsGlobally(array $actor, array $perms): bool
    {
        $scope = $this->resolver->resolve($actor);
        if ($scope['isSuperAdmin']) {
            return true;
        }
        foreach ($perms as $perm) {
            if (!$this->resolver->can($actor, $perm) || $this->resolver->orgIdsForPermission($actor, $perm) !== null) {
                return false;
            }
        }
        return true;
    }
}
