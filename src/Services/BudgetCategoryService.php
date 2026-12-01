<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\BudgetCategory;
use App\Dtos\CreateCategoryDto;
use App\Dtos\CreateCategoryItemDto;
use App\Dtos\UpdateCategoryDto;
use App\Dtos\UpdateCategoryItemDto;
use App\Helpers\FiscalCode;
use App\Repositories\BudgetCategoryItemRepository;
use App\Repositories\BudgetCategoryRepository;

final class BudgetCategoryService
{
    public function __construct(
        private readonly BudgetCategoryRepository $catRepo = new BudgetCategoryRepository(),
        private readonly BudgetCategoryItemRepository $itemRepo = new BudgetCategoryItemRepository(),
    ) {}

    /** @return array{data: array[], meta: array} */
    public function list(int $page = 1, int $perPage = 100): array
    {
        $offset = ($page - 1) * $perPage;
        $total = $this->catRepo->count();
        $data = $this->catRepo->findAll($perPage, $offset);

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

    public function getTree(): array
    {
        return BudgetCategory::buildTree($this->catRepo->getTree());
    }

    public function findById(int $id): ?array
    {
        $category = $this->catRepo->findById($id);
        if ($category === null) {
            return null;
        }
        $category['items'] = $this->itemRepo->findByCategoryId($id);
        return $category;
    }

    public function create(string $role, CreateCategoryDto $dto): ?int
    {
        if ($role !== 'admin') {
            return null;
        }

        $level = 0;
        $parent = null;
        $parentId = $dto->parentId;
        if ($dto->parentId !== null) {
            $parent = $this->catRepo->findById($dto->parentId);
            if ($parent === null || (int) ($parent['is_active'] ?? 1) !== 1) {
                return null;
            }
            $level = (int) $parent['level'] + 1;
        }

        if ($dto->fiscalCode !== null && $this->catRepo->findByFiscalCode($dto->fiscalCode) !== null) {
            return null;
        }
        $fiscalFields = $this->deriveFiscalFields($dto->fiscalCode, $parent);
        if ($fiscalFields === null) {
            return null;
        }
        if ($parent === null && $dto->fiscalCode !== null) {
            $parent = $this->catRepo->findByFiscalCode($fiscalFields['fiscal_code_parent']);
            if ($parent !== null) {
                if ((int) ($parent['is_active'] ?? 1) !== 1) {
                    return null;
                }
                $level = (int) $parent['level'] + 1;
                $parentId = (int) $parent['id'];
            }
        }

        $data = [
            'code' => $dto->code,
            'name_th' => $dto->nameTh,
            'name_en' => $dto->nameEn,
            'description' => $dto->description,
            'parent_id' => $parentId,
            'level' => $level,
            'sort_order' => $dto->sortOrder,
            'is_active' => $dto->isActive ? 1 : 0,
        ];
        $data = array_merge($data, $fiscalFields);

        return $this->catRepo->insert($data);
    }

    public function update(string $role, int $id, UpdateCategoryDto $dto): bool
    {
        if ($role !== 'admin') {
            return false;
        }

        $existing = $this->catRepo->findById($id);
        if ($existing === null) {
            return false;
        }

        $updateData = [];
        if ($dto->code !== null) $updateData['code'] = $dto->code;
        if ($dto->nameTh !== null) $updateData['name_th'] = $dto->nameTh;
        if ($dto->nameEn !== null) $updateData['name_en'] = $dto->nameEn;
        if ($dto->description !== null) $updateData['description'] = $dto->description;
        if ($dto->sortOrder !== null) $updateData['sort_order'] = $dto->sortOrder;
        if ($dto->isActive !== null) $updateData['is_active'] = $dto->isActive ? 1 : 0;

        $newParentId = $dto->parentId;
        $newFiscalCode = $dto->fiscalCode;
        $parent = null;

        if ($newParentId !== null) {
            if ($newParentId === $id || $this->wouldCreateCycle($id, $newParentId)) {
                return false;
            }
            $parent = $this->catRepo->findById($newParentId);
            if ($parent === null || (int) ($parent['is_active'] ?? 1) !== 1) {
                return false;
            }
        }

        $fiscalFields = null;
        if ($newFiscalCode !== null) {
            if ($newFiscalCode !== ($existing['fiscal_code'] ?? null)
                && $this->catRepo->findByFiscalCode($newFiscalCode) !== null) {
                return false;
            }
            $fiscalFields = $this->deriveFiscalFields($newFiscalCode, $parent);
            if ($fiscalFields === null) {
                return false;
            }
        }

        if ($newFiscalCode !== null && $newParentId === null
            && $newFiscalCode !== ($existing['fiscal_code'] ?? null)) {
            // Re-link to the parent named by the new code, matching the importer.
            $derived = $this->catRepo->findByFiscalCode($fiscalFields['fiscal_code_parent']);
            if ($derived !== null) {
                $derivedId = (int) $derived['id'];
                if ((int) ($derived['is_active'] ?? 1) !== 1
                    || $derivedId === $id
                    || $this->wouldCreateCycle($id, $derivedId)) {
                    return false;
                }
                $parent = $derived;
                $newParentId = $derivedId;
            }
        }

        if ($newFiscalCode === null && $newParentId !== null && !empty($existing['fiscal_code'])) {
            // A parent move must keep the stored 20-digit code consistent with its 13-digit prefix.
            if (($parent['fiscal_code'] ?? null) !== FiscalCode::parent13((string) $existing['fiscal_code'])) {
                return false;
            }
        }

        if ($fiscalFields !== null) {
            $updateData = array_merge($updateData, $fiscalFields);
        }
        if ($newParentId !== null) {
            $updateData['parent_id'] = $newParentId;
            $updateData['level'] = $parent !== null ? (int) $parent['level'] + 1 : 0;
        } elseif ($newFiscalCode !== null && $newFiscalCode !== ($existing['fiscal_code'] ?? null)) {
            $updateData['parent_id'] = null;
            $updateData['level'] = 0;
        }

        if (empty($updateData)) {
            return true;
        }

        Database::beginTransaction();
        try {
            $ok = $this->catRepo->update($id, $updateData);
            if ($ok && isset($updateData['level'])) {
                $visited = [$id => true];
                $this->syncChildrenLevels($id, (int) $updateData['level'], $visited);
            }
            Database::commit();
            return $ok;
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /**
     * Derive every fiscal column from the 20-digit code, the same rule the importer uses.
     *
     * @param array<string,mixed>|null $parent
     * @return array<string,string>|null
     */
    private function deriveFiscalFields(?string $fiscalCode, ?array $parent): ?array
    {
        if ($fiscalCode === null) {
            return [];
        }

        // ponytail: DTO validation normally catches this; keep the invariant at the write point.
        if (!FiscalCode::isValidExpenseCategory($fiscalCode)) {
            return null;
        }

        $parentCode = FiscalCode::parent13($fiscalCode);
        if ($parent !== null && ($parent['fiscal_code'] ?? null) !== $parentCode) {
            return null;
        }

        return [
            'fiscal_code' => $fiscalCode,
            'fiscal_code_parent' => $parentCode,
            'expense_cat_code' => FiscalCode::expenseCategory($fiscalCode),
        ];
    }

    /** @param array<int,bool> $visited */
    private function syncChildrenLevels(int $parentId, int $parentLevel, array &$visited): void
    {
        $children = $this->catRepo->findByParentId($parentId, activeOnly: false);
        foreach ($children as $child) {
            $childId = (int) $child['id'];
            if (isset($visited[$childId])) {
                continue;
            }
            $visited[$childId] = true;
            $childLevel = $parentLevel + 1;
            $this->catRepo->update($childId, ['level' => $childLevel]);
            $this->syncChildrenLevels($childId, $childLevel, $visited);
        }
    }

    private function wouldCreateCycle(int $categoryId, int $newParentId): bool
    {
        $visited = [$categoryId => true];
        $cursor = $newParentId;
        while ($cursor > 0) {
            if (isset($visited[$cursor])) {
                return true;
            }
            $visited[$cursor] = true;
            $row = $this->catRepo->findById($cursor);
            if ($row === null || $row['parent_id'] === null) {
                break;
            }
            $cursor = (int) $row['parent_id'];
        }
        return false;
    }

    public function delete(string $role, int $id): bool
    {
        if ($role !== 'admin') {
            return false;
        }

        if ($this->catRepo->findById($id) === null) {
            return false;
        }

        // A parent with active children cannot be removed: the children would
        // stay selectable while their parent silently disappears from trees.
        $activeChildren = Database::queryOne(
            "SELECT id FROM budget_categories WHERE parent_id = ? AND is_active = 1 LIMIT 1",
            [$id]
        );
        if ($activeChildren !== null) {
            return false;
        }

        Database::beginTransaction();
        try {
            // Soft-delete items and deactivate category instead of hard-deleting,
            // so historical budget_trackings rows are not wiped by ON DELETE CASCADE.
            $this->itemRepo->softDeleteByCategoryId($id);
            $this->catRepo->update($id, ['is_active' => 0]);
            Database::commit();
            return true;
        } catch (\Throwable $e) {
            Database::rollback();
            return false;
        }
    }

    // --- Category Items ---

    /** @return array[] */
    public function listItems(int $categoryId): array
    {
        return $this->itemRepo->findByCategoryId($categoryId);
    }

    public function createItem(string $role, int $categoryId, CreateCategoryItemDto $dto): ?int
    {
        if ($role !== 'admin') {
            return null;
        }

        $category = $this->catRepo->findById($categoryId);
        if ($category === null) {
            return null;
        }

        return $this->itemRepo->insert([
            'category_id' => $categoryId,
            'name' => $dto->name,
            'code' => $dto->code,
            'parent_id' => $dto->parentId,
            'level' => $dto->level,
            'sort_order' => $dto->sortOrder,
            'is_active' => $dto->isActive ? 1 : 0,
            'description' => $dto->description,
        ]);
    }

    public function updateItem(string $role, int $itemId, UpdateCategoryItemDto $dto, ?int $categoryId = null): bool
    {
        if ($role !== 'admin') {
            return false;
        }

        $existing = $this->itemRepo->findById($itemId);
        if ($existing === null) {
            return false;
        }
        // The route carries the category id; an item from another category
        // must not be mutable through a mismatched URL.
        if ($categoryId !== null && (int) $existing['category_id'] !== $categoryId) {
            return false;
        }

        $updateData = [];
        if ($dto->name !== null) $updateData['name'] = $dto->name;
        if ($dto->code !== null) $updateData['code'] = $dto->code;
        if ($dto->parentId !== null) $updateData['parent_id'] = $dto->parentId;
        if ($dto->level !== null) $updateData['level'] = $dto->level;
        if ($dto->sortOrder !== null) $updateData['sort_order'] = $dto->sortOrder;
        if ($dto->isActive !== null) $updateData['is_active'] = $dto->isActive ? 1 : 0;
        if ($dto->description !== null) $updateData['description'] = $dto->description;

        if (empty($updateData)) {
            return true;
        }

        return $this->itemRepo->update($itemId, $updateData);
    }

    public function deleteItem(string $role, int $itemId, ?int $categoryId = null): bool
    {
        if ($role !== 'admin') {
            return false;
        }
        if ($categoryId !== null && !$this->itemBelongsToCategory($itemId, $categoryId)) {
            return false;
        }

        return $this->itemRepo->softDelete($itemId);
    }

    public function restoreItem(string $role, int $itemId, ?int $categoryId = null): bool
    {
        if ($role !== 'admin') {
            return false;
        }
        if ($categoryId !== null && !$this->itemBelongsToCategory($itemId, $categoryId)) {
            return false;
        }

        return $this->itemRepo->restore($itemId);
    }

    private function itemBelongsToCategory(int $itemId, int $categoryId): bool
    {
        $item = $this->itemRepo->findById($itemId);

        return $item !== null && (int) $item['category_id'] === $categoryId;
    }
}
