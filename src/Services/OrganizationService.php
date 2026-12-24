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

    /** @throws OrganizationRuleException when the unit may not sit under its parent */
    public function create(string $role, CreateOrganizationDto $dto): ?int
    {
        if ($role !== 'admin') {
            return null;
        }

        $existing = $this->repo->findByCode($dto->code);
        if ($existing !== null) {
            return null;
        }

        $parent = null;
        if ($dto->parentId !== null) {
            $parent = $this->repo->findById($dto->parentId);
            if ($parent === null) {
                throw new OrganizationRuleException('ไม่พบหน่วยงานต้นสังกัด');
            }
        }
        OrganizationHierarchy::assertPlacement($dto->orgType, $parent);

        $id = $this->repo->insert([
            'code' => $dto->code,
            'name_th' => $dto->nameTh,
            'abbreviation' => $dto->abbreviation,
            'org_type' => $dto->orgType,
            'region' => $dto->region ?? ($dto->orgType === 'province' ? 'provincial' : ($parent['region'] ?? null)),
            'province_code' => $parent['province_code'] ?? null,
            'parent_id' => $dto->parentId,
            'level' => OrganizationHierarchy::levelUnder($parent),
            'sort_order' => $dto->sortOrder,
            'is_active' => 1,
        ]);
        $this->resolver->clearCache();
        return $id;
    }

    /** @throws OrganizationRuleException when the new type or parent breaks the tree */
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
        if ($dto->region !== null) {
            $updateData['region'] = $dto->region;
        }
        if ($dto->isActive !== null) {
            $updateData['is_active'] = $dto->isActive ? 1 : 0;
        }
        if ($dto->sortOrder !== null) {
            $updateData['sort_order'] = $dto->sortOrder;
        }
        $placement = $this->placementUpdate($id, $existing, $dto);
        if ($placement === null) {
            return false;
        }
        $updateData = [...$updateData, ...$placement];

        if (empty($updateData)) {
            return true;
        }
        // Only the open-to-closed change cascades, so re-saving a closed unit
        // keeps a sub-unit someone reopened on purpose.
        $closesSubUnits = $dto->isActive === false
            && (int) ($existing['is_active'] ?? 1) === 1
            && OrganizationHierarchy::closesSubUnits($updateData['org_type'] ?? $existing['org_type'] ?? null);

        Database::beginTransaction();
        try {
            $this->repo->update($id, $updateData);
            if (isset($updateData['level'])) {
                $visited = [$id => true];
                $this->syncChildrenLevels($id, (int) $updateData['level'], $visited);
            }
            if ($closesSubUnits) {
                foreach (array_diff($this->resolver->expandDescendants([$id]), [$id]) as $childId) {
                    $this->repo->update($childId, ['is_active' => 0]);
                }
            }
            Database::commit();
            $this->resolver->clearCache();
            return true;
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /**
     * Columns to write when the unit changes type or parent; empty when it stays
     * put, so a row seeded before the placement rule can still be renamed or
     * closed. Null means the parent is missing or would create a cycle.
     *
     * @param array<string,mixed> $existing
     * @return array<string,mixed>|null
     * @throws OrganizationRuleException
     */
    private function placementUpdate(int $id, array $existing, UpdateOrganizationDto $dto): ?array
    {
        $oldType = $existing['org_type'] ?? null;
        $oldParentId = $existing['parent_id'] !== null ? (int) $existing['parent_id'] : null;
        $newType = $dto->orgType ?? $oldType;
        $newParentId = $dto->hasParentId || $dto->parentId !== null ? $dto->parentId : $oldParentId;
        if ($newType === $oldType && $newParentId === $oldParentId) {
            return [];
        }

        $parent = null;
        if ($newParentId !== null) {
            if ($newParentId === $id || $this->wouldCreateCycle($id, $newParentId)) {
                return null;
            }
            $parent = $this->repo->findById($newParentId);
            if ($parent === null) {
                return null;
            }
        }
        OrganizationHierarchy::assertPlacement($newType, $parent);

        $level = OrganizationHierarchy::levelUnder($parent);
        // A move within the same tier only has the depth limit to respect, so a
        // misplaced legacy row underneath does not pin its parent in place.
        if (OrganizationHierarchy::tier($newType) !== OrganizationHierarchy::tier($oldType)) {
            try {
                $visited = [];
                $this->assertSubUnitsFit($id, ['org_type' => $newType, 'level' => $level], $visited);
            } catch (OrganizationRuleException $e) {
                throw new OrganizationRuleException(
                    'เปลี่ยนระดับไม่ได้ เพราะหน่วยงานย่อยที่อยู่ภายใต้จะผิดลำดับชั้น: ' . $e->getMessage()
                );
            }
        } elseif ($level >= OrganizationHierarchy::MAX_LEVEL && $this->repo->findByParentId($id) !== []) {
            throw new OrganizationRuleException('ย้ายไม่ได้ เพราะยังมีหน่วยงานย่อยอยู่ภายใต้หน่วยงานนี้');
        }

        $columns = ['parent_id' => $newParentId, 'level' => $level];
        return $newType === $oldType ? $columns : ['org_type' => $newType, ...$columns];
    }

    /**
     * Sub-units move with their unit, so each must still be allowed where it lands.
     *
     * @param array<string,mixed> $unit the unit as it will be after the move
     * @param array<int,bool> $visited
     * @throws OrganizationRuleException
     */
    private function assertSubUnitsFit(int $id, array $unit, array &$visited): void
    {
        $visited[$id] = true;
        foreach ($this->repo->findByParentId($id) as $child) {
            $childId = (int) $child['id'];
            if (isset($visited[$childId])) {
                continue;
            }
            OrganizationHierarchy::assertPlacement($child['org_type'] ?? null, $unit);
            $this->assertSubUnitsFit($childId, ['level' => OrganizationHierarchy::levelUnder($unit)] + $child, $visited);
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

    /** @throws OrganizationRuleException when the unit has sub-units or other records use it */
    public function delete(string $role, int $id): ?bool
    {
        if ($role !== 'admin') {
            return false;
        }
        if ($this->repo->findByParentId($id) !== []) {
            throw new OrganizationRuleException('ลบไม่ได้ เพราะยังมีหน่วยงานย่อยอยู่ภายใต้หน่วยงานนี้');
        }
        if ($this->repo->isReferenced($id)) {
            throw new OrganizationRuleException('ลบไม่ได้ เพราะมีข้อมูลผูกกับหน่วยงานนี้อยู่ กรุณาปิดใช้งานแทน');
        }
        if (!$this->repo->delete($id)) {
            return null;
        }
        $this->resolver->clearCache();
        return true;
    }
}
