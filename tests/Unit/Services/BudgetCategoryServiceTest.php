<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateCategoryDto;
use App\Dtos\UpdateCategoryDto;
use App\Dtos\UpdateCategoryItemDto;
use App\Repositories\BudgetCategoryItemRepository;
use App\Repositories\BudgetCategoryRepository;
use App\Services\BudgetCategoryService;
use PDO;
use PHPUnit\Framework\TestCase;

final class BudgetCategoryServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE budget_categories (id INTEGER PRIMARY KEY, parent_id INTEGER, is_active INTEGER DEFAULT 1)');
        Database::setInstance($pdo);
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }
    public function testUpdateRejectsSelfParent(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturn(['id' => 10, 'parent_id' => null, 'level' => 0]);
        $catRepo->expects($this->never())->method('update');

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertFalse($service->update('admin', 10, new UpdateCategoryDto(parentId: 10)));
    }

    public function testUpdateRejectsAncestorCycle(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        // Hierarchy: 10 -> 20 -> 30; trying to set 10's parent_id = 30 creates a cycle.
        $catRepo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'parent_id' => null, 'level' => 0]],
            [30, ['id' => 30, 'parent_id' => 20, 'level' => 2]],
            [20, ['id' => 20, 'parent_id' => 10, 'level' => 1]],
        ]);
        $catRepo->expects($this->never())->method('update');

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertFalse($service->update('admin', 10, new UpdateCategoryDto(parentId: 30)));
    }

    public function testCreateDerivesParentAndExpenseCodeFromFiscalCode(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findByFiscalCode')->willReturn(null);
        $catRepo->method('findById')->willReturn(['id' => 9, 'fiscal_code' => '1600207001200', 'level' => 0]);
        $catRepo->expects($this->once())->method('insert')->with($this->callback(
            static fn (array $data): bool => $data['fiscal_code'] === '16002070012001000001'
                && $data['fiscal_code_parent'] === '1600207001200'
                && $data['expense_cat_code'] === '010'
                && $data['parent_id'] === 9
                && $data['level'] === 1
        ))->willReturn(11);

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertSame(11, $service->create('admin', new CreateCategoryDto(
            code: 'C1',
            nameTh: 'รายการ',
            parentId: 9,
            fiscalCode: '16002070012001000001',
        )));
    }

    public function testCreateRelinksParentFromFiscalCodeWhenParentIdMissing(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findByFiscalCode')->willReturnMap([
            ['16002070012001000001', null],
            ['1600207001200', ['id' => 9, 'level' => 0]],
        ]);
        $catRepo->expects($this->once())->method('insert')->with($this->callback(
            static fn (array $data): bool => $data['parent_id'] === 9 && $data['level'] === 1
        ))->willReturn(12);

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertSame(12, $service->create('admin', new CreateCategoryDto(
            code: 'C1',
            nameTh: 'รายการ',
            fiscalCode: '16002070012001000001',
        )));
    }

    public function testCreateRejectsFiscalCodeInconsistentWithParentId(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturn(['id' => 9, 'fiscal_code' => '1600207001200', 'level' => 0]);
        $catRepo->expects($this->never())->method('insert');

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertNull($service->create('admin', new CreateCategoryDto(
            code: 'C1',
            nameTh: 'รายการ',
            parentId: 9,
            fiscalCode: '16002140002001000001',
        )));
    }

    public function testUpdateDerivesFiscalFieldsAndDropsStaleParentWhenCodeChanges(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturnMap([
            [10, [
                'id' => 10,
                'parent_id' => 9,
                'fiscal_code' => '16002070012001000001',
                'fiscal_code_parent' => '1600207001200',
                'expense_cat_code' => '010',
                'level' => 1,
            ]],
            [5, ['id' => 5, 'parent_id' => null, 'level' => 0, 'fiscal_code' => '1600214000200', 'is_active' => 1]],
        ]);
        $catRepo->method('findByFiscalCode')->willReturnMap([
            ['16002140002001000001', null],
            ['1600214000200', ['id' => 5, 'level' => 0, 'fiscal_code' => '1600214000200', 'is_active' => 1]],
        ]);
        $catRepo->expects($this->once())->method('update')->with(10, $this->callback(
            static fn (array $data): bool => $data['fiscal_code'] === '16002140002001000001'
                && $data['fiscal_code_parent'] === '1600214000200'
                && $data['expense_cat_code'] === '010'
                && $data['parent_id'] === 5
                && $data['level'] === 1
        ))->willReturn(true);

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertTrue($service->update('admin', 10, new UpdateCategoryDto(
            fiscalCode: '16002140002001000001',
        )));
    }

    public function testUpdateRejectsDerivedParentThatWouldCreateCycle(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'parent_id' => null, 'level' => 0, 'fiscal_code' => null]],
            [20, ['id' => 20, 'parent_id' => 10, 'level' => 1]],
        ]);
        $catRepo->method('findByFiscalCode')->willReturnMap([
            ['16002140002001000001', null],
            ['1600214000200', ['id' => 20, 'level' => 1, 'fiscal_code' => '1600214000200', 'is_active' => 1]],
        ]);
        $catRepo->expects($this->never())->method('update');

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertFalse($service->update('admin', 10, new UpdateCategoryDto(
            fiscalCode: '16002140002001000001',
        )));
    }

    public function testUpdateRejectsParentMoveThatBreaksFiscalPrefix(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'parent_id' => null, 'level' => 0, 'fiscal_code' => '16002070012001000001']],
            [5, ['id' => 5, 'parent_id' => null, 'level' => 0, 'fiscal_code' => '1600214000200', 'is_active' => 1]],
        ]);
        $catRepo->expects($this->never())->method('update');

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertFalse($service->update('admin', 10, new UpdateCategoryDto(parentId: 5)));
    }

    public function testUpdateRejectsInactiveParent(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'parent_id' => null, 'level' => 0]],
            [5, ['id' => 5, 'parent_id' => null, 'level' => 0, 'is_active' => 0]],
        ]);
        $catRepo->expects($this->never())->method('update');

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertFalse($service->update('admin', 10, new UpdateCategoryDto(parentId: 5)));
    }

    public function testCreateRejectsInactiveDerivedParent(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findByFiscalCode')->willReturnMap([
            ['16002070012001000001', null],
            ['1600207001200', ['id' => 9, 'level' => 0, 'is_active' => 0, 'fiscal_code' => '1600207001200']],
        ]);
        $catRepo->expects($this->never())->method('insert');

        $service = new BudgetCategoryService($catRepo, $this->createMock(BudgetCategoryItemRepository::class));

        $this->assertNull($service->create('admin', new CreateCategoryDto(
            code: 'C1',
            nameTh: 'รายการ',
            fiscalCode: '16002070012001000001',
        )));
    }

    public function testDeleteSoftDeletesItemsAndDeactivatesCategory(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->with(10)->willReturn(['id' => 10, 'is_active' => 1]);
        $catRepo->expects($this->never())->method('delete');
        $catRepo->expects($this->once())->method('update')->with(10, ['is_active' => 0])->willReturn(true);

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $itemRepo->expects($this->never())->method('deleteByCategoryId');
        $itemRepo->expects($this->once())->method('softDeleteByCategoryId')->with(10)->willReturn(2);

        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertTrue($service->delete('admin', 10));
    }

    public function testGetTreeReturnsNestedHierarchy(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('getTree')->willReturn([
            ['id' => 1, 'parent_id' => null, 'name_th' => 'Root'],
            ['id' => 2, 'parent_id' => 1, 'name_th' => 'Child'],
        ]);

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $tree = $service->getTree();
        $this->assertCount(1, $tree);
        $this->assertSame(1, $tree[0]['id']);
        $this->assertCount(1, $tree[0]['children']);
        $this->assertSame(2, $tree[0]['children'][0]['id']);
    }

    public function testUpdateSyncsDescendantLevelsWhenParentChanges(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'parent_id' => null, 'level' => 0]],
            [5, ['id' => 5, 'parent_id' => null, 'level' => 1]],
        ]);
        $catRepo->method('findByParentId')->willReturnCallback(
            static fn (int $parentId, bool $activeOnly = true) => match ($parentId) {
                // Only returns children when the caller asks for inactive rows
                // too, so flipping activeOnly back to true would fail this test.
                10 => $activeOnly === false
                    ? [['id' => 20, 'parent_id' => 10, 'level' => 1]]
                    : [],
                default => [],
            }
        );
        $catRepo->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(function (int $id, array $data): bool {
                // First call moves 10 itself (parent_id + level), then the child.
                $this->assertArrayHasKey('level', $data, "update({$id}) must set a level");
                return true;
            });

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertTrue($service->update('admin', 10, new UpdateCategoryDto(parentId: 5)));
    }

    public function testListHidesSoftDeletedCategories(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->expects($this->once())
            ->method('count')
            ->with(activeOnly: true)
            ->willReturn(1);
        $catRepo->expects($this->once())
            ->method('findAll')
            ->with(100, 0, true)
            ->willReturn([['id' => 1, 'code' => 'A', 'is_active' => 1]]);

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $result = $service->list();

        $this->assertCount(1, $result['data']);
        $this->assertSame(1, $result['meta']['total']);
    }

    public function testDeleteItemRejectsMismatchedCategory(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $itemRepo->method('findById')->willReturn(['id' => 7, 'category_id' => 3]);
        $itemRepo->expects($this->never())->method('softDelete');

        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertFalse($service->deleteItem('admin', 7, 4));
    }

    public function testUpdateItemRejectsMismatchedCategory(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $itemRepo->method('findById')->willReturn(['id' => 7, 'category_id' => 3]);
        $itemRepo->expects($this->never())->method('update');

        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertFalse($service->updateItem('admin', 7, new UpdateCategoryItemDto(name: 'x'), 4));
    }

    public function testRestoreItemRejectsMismatchedCategory(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $itemRepo->method('findById')->willReturn(['id' => 7, 'category_id' => 3]);
        $itemRepo->expects($this->never())->method('restore');

        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $this->assertFalse($service->restoreItem('admin', 7, 4));
    }

    public function testTreeHidesSoftDeletedCategories(): void
    {
        $catRepo = $this->createMock(BudgetCategoryRepository::class);
        $catRepo->expects($this->once())
            ->method('getTree')
            ->with(activeOnly: true)
            ->willReturn([['id' => 1, 'parent_id' => null, 'name_th' => 'Root']]);

        $itemRepo = $this->createMock(BudgetCategoryItemRepository::class);
        $service = new BudgetCategoryService($catRepo, $itemRepo);

        $tree = $service->getTree();

        $this->assertCount(1, $tree);
        $this->assertSame(1, $tree[0]['id']);
    }
}
