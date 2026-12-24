<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\CreateOrganizationDto;
use App\Dtos\UpdateOrganizationDto;
use App\Repositories\OrganizationRepository;

final class OrganizationService
{
    public function __construct(
        private readonly OrganizationRepository $repo = new OrganizationRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * @param list<string> $orgTypes
     * @return array{data: array[], meta: array}
     */
    public function list(int $page = 1, int $perPage = 100, array $orgTypes = []): array
    {
        $offset = ($page - 1) * $perPage;
        $total = $this->repo->count($orgTypes);
        $data = $this->repo->findAll($perPage, $offset, $orgTypes);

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

    /**
     * Organizations visible to a non-admin: their granted subtree only.
     *
     * @param array<string,mixed> $actor
     * @param list<string> $orgTypes
     * @return array{data: array[], meta: array}
     */
    public function listForActor(array $actor, int $page = 1, int $perPage = 100, array $orgTypes = []): array
    {
        $scope = $this->resolver->resolve($actor);
        if ($scope['isSuperAdmin'] || $scope['hasAll']) {
            return $this->list($page, $perPage, $orgTypes);
        }

        $orgIdSet = [];
        foreach ($scope['orgIds'] as $oid) {
            $orgIdSet[(int) $oid] = true;
        }
        foreach ($scope['permissions'] as $perm) {
            $permOrgs = $this->resolver->orgIdsForPermission($actor, $perm);
            if ($permOrgs === null) {
                return $this->list($page, $perPage, $orgTypes);
            }
            foreach ($permOrgs as $oid) {
                $orgIdSet[(int) $oid] = true;
            }
        }
        $reachableOrgIds = array_keys($orgIdSet);

        $total = $this->repo->count($orgTypes, $reachableOrgIds);
        $data = $this->repo->findByIds($reachableOrgIds, $perPage, ($page - 1) * $perPage, $orgTypes);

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

    public function findById(int $id): ?array
    {
        return $this->repo->findById($id);
    }

    /** @return array[] Flat list for dropdowns */
    public function getForSelect(): array
    {
        return $this->repo->getForSelect();
    }

    public function create(string $role, CreateOrganizationDto $dto): ?int
    {
        if ($role !== 'admin') {
            return null;
        }

        $existing = $this->repo->findByCode($dto->code);
        if ($existing !== null) {
            return null;
        }

        $level = 0;
        if ($dto->parentId !== null) {
            $parent = $this->repo->findById($dto->parentId);
            if ($parent === null) {
                return null;
            }
            $level = (int) $parent['level'] + 1;
        }

        $id = $this->repo->insert([
            'code' => $dto->code,
            'name_th' => $dto->nameTh,
            'abbreviation' => $dto->abbreviation,
            'org_type' => $dto->orgType,
            'region' => $dto->region,
            'parent_id' => $dto->parentId,
            'level' => $level,
            'is_active' => 1,
        ]);
        $this->resolver->clearCache();
        return $id;
    }

    public function update(string $role, int $id, UpdateOrganizationDto $dto): ?bool
    {
        if ($role !== 'admin') {
            return false;
        }

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            return null;
        }

        $updateData = [];
        if ($dto->code !== null) {
            if ($dto->code !== ($existing['code'] ?? null)) {
                $clash = $this->repo->findByCode($dto->code);
                if ($clash !== null && (int) $clash['id'] !== $id) {
                    return false;
                }
            }
            $updateData['code'] = $dto->code;
        }
        if ($dto->nameTh !== null) {
            $updateData['name_th'] = $dto->nameTh;
        }
        if ($dto->abbreviation !== null) {
            $updateData['abbreviation'] = $dto->abbreviation;
        }
        if ($dto->orgType !== null) {
            $updateData['org_type'] = $dto->orgType;
        }
        if ($dto->region !== null) {
            $updateData['region'] = $dto->region;
        }
        if ($dto->hasParentId && $dto->parentId === null) {
            $updateData['parent_id'] = null;
            $updateData['level'] = 0;
        } elseif ($dto->parentId !== null) {
            if ($dto->parentId === $id || $this->wouldCreateCycle($id, $dto->parentId)) {
                return false;
            }
            $parent = $this->repo->findById($dto->parentId);
            if ($parent === null) {
                return false;
            }
            $updateData['parent_id'] = $dto->parentId;
            $updateData['level'] = (int) $parent['level'] + 1;
        }
        if ($dto->isActive !== null) {
            $updateData['is_active'] = $dto->isActive ? 1 : 0;
        }

        if (empty($updateData)) {
            return true;
        }

        Database::beginTransaction();
        try {
            $this->repo->update($id, $updateData);
            if (isset($updateData['level'])) {
                $visited = [$id => true];
                $this->syncChildrenLevels($id, (int) $updateData['level'], $visited);
            }
            Database::commit();
            $this->resolver->clearCache();
            return true;
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /** @param array<int,bool> $visited */
    private function syncChildrenLevels(int $parentId, int $parentLevel, array &$visited): void
    {
        $children = $this->repo->findByParentId($parentId);
        foreach ($children as $child) {
            $childId = (int) $child['id'];
            if (isset($visited[$childId])) {
                continue;
            }
            $visited[$childId] = true;
            $childLevel = $parentLevel + 1;
            $this->repo->update($childId, ['level' => $childLevel]);
            $this->syncChildrenLevels($childId, $childLevel, $visited);
        }
    }

    private function wouldCreateCycle(int $orgId, int $newParentId): bool
    {
        $visited = [$orgId => true];
        $cursor = $newParentId;
        while ($cursor > 0) {
            if (isset($visited[$cursor])) {
                return true;
            }
            $visited[$cursor] = true;
            $row = $this->repo->findById($cursor);
            if ($row === null || $row['parent_id'] === null) {
                break;
            }
            $cursor = (int) $row['parent_id'];
        }
        return false;
    }

    public function delete(string $role, int $id): ?bool
    {
        if ($role !== 'admin') {
            return false;
        }
        if (!$this->repo->delete($id)) {
            return null;
        }
        $this->resolver->clearCache();
        return true;
    }
}
