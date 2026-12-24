<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateOrganizationDto;
use App\Dtos\UpdateOrganizationDto;
use App\Repositories\OrganizationRepository;
use App\Services\OrganizationRuleException;
use App\Services\OrganizationService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The tree the owner designed: กระทรวง → กรม → สำนัก/กอง (สำนักงานยุติธรรมจังหวัด
 * included) → at most two sub-unit levels.
 */
final class OrganizationHierarchyTest extends RbacSqliteTestCase
{
    private OrganizationService $service;

    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OrganizationService();
        $this->ids['ministry'] = $this->seedUnit('MOJ', 'ministry', null, 0);
        $this->ids['department'] = $this->seedUnit('MOJ-OPS', 'department', $this->ids['ministry'], 1);
        $this->ids['division'] = $this->seedUnit('OPS-HR', 'division', $this->ids['department'], 2);
        $this->ids['province'] = $this->seedUnit('JP-57', 'province', $this->ids['department'], 2, '57');
        $this->ids['section'] = $this->seedUnit('HR-1', 'section', $this->ids['division'], 3);
        $this->ids['subsection'] = $this->seedUnit('HR-1-1', 'section', $this->ids['section'], 4);
    }

    /** @return array<string,array{string,?string,int}> */
    public static function allowedPlacements(): array
    {
        return [
            'กระทรวงอยู่บนสุด' => ['ministry', null, 0],
            'กรมใต้กระทรวง' => ['department', 'ministry', 1],
            'กองใต้กรม' => ['division', 'department', 2],
            'สำนักงานจังหวัดใต้กรม' => ['province', 'department', 2],
            'กลุ่มงานใต้กอง' => ['section', 'division', 3],
            'สาขาใต้สำนักงานจังหวัด' => ['office', 'province', 3],
            'หน่วยย่อยระดับสอง' => ['section', 'section', 4],
        ];
    }

    #[DataProvider('allowedPlacements')]
    public function test_create_accepts_the_designed_tree(string $type, ?string $parent, int $level): void
    {
        $id = $this->createUnit($type, $parent);

        $this->assertNotNull($id);
        $this->assertSame($level, $this->levelOf($id));
    }

    /** @return array<string,array{string,?string}> */
    public static function rejectedPlacements(): array
    {
        return [
            'กรมไม่มีกระทรวง' => ['department', null],
            'กรมใต้กรม' => ['department', 'department'],
            'กระทรวงมีต้นสังกัด' => ['ministry', 'ministry'],
            'กองใต้กระทรวงโดยตรง' => ['division', 'ministry'],
            'สำนักงานจังหวัดใต้กอง' => ['province', 'division'],
            'กลุ่มงานใต้กรมโดยตรง' => ['section', 'department'],
            'หน่วยย่อยระดับสาม' => ['section', 'subsection'],
        ];
    }

    #[DataProvider('rejectedPlacements')]
    public function test_create_rejects_anything_else(string $type, ?string $parent): void
    {
        $this->expectException(OrganizationRuleException::class);

        $this->createUnit($type, $parent);
    }

    public function test_create_rejects_a_missing_parent(): void
    {
        $this->expectException(OrganizationRuleException::class);

        $this->service->create('admin', new CreateOrganizationDto('X', 'x', orgType: 'division', parentId: 9999));
    }

    public function test_a_branch_inherits_the_province_code_of_its_office(): void
    {
        $id = $this->createUnit('office', 'province');

        $this->assertSame('57', Database::queryOne('SELECT province_code FROM organizations WHERE id = ?', [$id])['province_code']);
    }

    public function test_create_and_update_store_the_sort_order(): void
    {
        $id = $this->service->create('admin', new CreateOrganizationDto(
            'NEW',
            'กองใหม่',
            orgType: 'division',
            parentId: $this->ids['department'],
            sortOrder: 20,
        ));
        $this->assertSame(20, $this->sortOrderOf((int) $id));

        $this->service->update('admin', (int) $id, new UpdateOrganizationDto(sortOrder: 0));
        $this->assertSame(0, $this->sortOrderOf((int) $id));
    }

    public function test_update_rejects_moving_a_division_under_a_ministry(): void
    {
        $this->expectException(OrganizationRuleException::class);

        $this->service->update('admin', $this->ids['division'], new UpdateOrganizationDto(parentId: $this->ids['ministry']));
    }

    public function test_update_rejects_changing_the_tier_of_a_unit_with_children(): void
    {
        $this->expectException(OrganizationRuleException::class);

        $this->service->update('admin', $this->ids['division'], new UpdateOrganizationDto(
            orgType: 'department',
            parentId: $this->ids['ministry'],
        ));
    }

    public function test_update_rejects_pushing_children_below_the_second_sub_level(): void
    {
        $other = $this->seedUnit('JP-57-1', 'office', $this->ids['province'], 3);

        $this->expectException(OrganizationRuleException::class);

        $this->service->update('admin', $this->ids['section'], new UpdateOrganizationDto(parentId: $other));
    }

    public function test_update_moves_a_sub_unit_and_relevels_it(): void
    {
        $this->assertTrue(
            $this->service->update('admin', $this->ids['subsection'], new UpdateOrganizationDto(parentId: $this->ids['province']))
        );

        $this->assertSame(3, $this->levelOf($this->ids['subsection']));
    }

    public function test_update_promotes_a_sub_unit_and_takes_its_sub_units_along(): void
    {
        $this->assertTrue($this->service->update('admin', $this->ids['section'], new UpdateOrganizationDto(
            orgType: 'division',
            parentId: $this->ids['department'],
        )));

        $this->assertSame(2, $this->levelOf($this->ids['section']));
        $this->assertSame(3, $this->levelOf($this->ids['subsection']));
    }

    public function test_update_demotes_a_division_when_its_sub_units_still_fit(): void
    {
        $division = $this->seedUnit('OPS-IT', 'division', $this->ids['department'], 2);
        $child = $this->seedUnit('IT-1', 'section', $division, 3);

        $this->assertTrue($this->service->update('admin', $division, new UpdateOrganizationDto(
            orgType: 'section',
            parentId: $this->ids['division'],
        )));

        $this->assertSame(3, $this->levelOf($division));
        $this->assertSame(4, $this->levelOf($child));
    }

    public function test_update_rejects_a_demotion_that_would_push_sub_units_too_deep(): void
    {
        $other = $this->seedUnit('OPS-IT', 'division', $this->ids['department'], 2);

        $this->expectException(OrganizationRuleException::class);
        $this->expectExceptionMessage('หน่วยงานย่อยที่อยู่ภายใต้');

        $this->service->update('admin', $this->ids['division'], new UpdateOrganizationDto(
            orgType: 'section',
            parentId: $other,
        ));
    }

    /** Rows seeded before the rule existed stay editable as long as they are not moved. */
    public function test_a_misplaced_legacy_row_can_still_be_renamed_and_closed(): void
    {
        $legacy = $this->seedUnit('OLD', 'office', $this->ids['ministry'], 1);

        $this->assertTrue($this->service->update('admin', $legacy, new UpdateOrganizationDto(
            nameTh: 'ชื่อใหม่',
            orgType: 'office',
            parentId: $this->ids['ministry'],
            isActive: false,
            hasParentId: true,
        )));
    }

    public function test_delete_rejects_a_unit_that_still_has_sub_units(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findByParentId')->willReturn([['id' => 6]]);
        $repo->expects($this->never())->method('delete');

        $this->expectException(OrganizationRuleException::class);

        (new OrganizationService($repo))->delete('admin', 5);
    }

    public function test_delete_rejects_a_unit_that_other_records_reference(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findByParentId')->willReturn([]);
        $repo->method('isReferenced')->willReturn(true);
        $repo->expects($this->never())->method('delete');

        $this->expectException(OrganizationRuleException::class);

        (new OrganizationService($repo))->delete('admin', 5);
    }

    public function test_delete_removes_an_unused_leaf(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findByParentId')->willReturn([]);
        $repo->method('isReferenced')->willReturn(false);
        $repo->expects($this->once())->method('delete')->with(5)->willReturn(true);

        $this->assertTrue((new OrganizationService($repo))->delete('admin', 5));
    }

    private function createUnit(string $type, ?string $parent): ?int
    {
        return $this->service->create('admin', new CreateOrganizationDto(
            'NEW-' . $type,
            'หน่วยงานใหม่',
            orgType: $type,
            parentId: $parent === null ? null : $this->ids[$parent],
        ));
    }

    private function seedUnit(string $code, string $type, ?int $parentId, int $level, ?string $provinceCode = null): int
    {
        return Database::insert('organizations', [
            'code' => $code,
            'name_th' => $code,
            'org_type' => $type,
            'parent_id' => $parentId,
            'level' => $level,
            'province_code' => $provinceCode,
            'is_active' => 1,
        ]);
    }

    private function levelOf(int $id): int
    {
        return (int) Database::queryOne('SELECT level FROM organizations WHERE id = ?', [$id])['level'];
    }

    private function sortOrderOf(int $id): int
    {
        return (int) Database::queryOne('SELECT sort_order FROM organizations WHERE id = ?', [$id])['sort_order'];
    }
}
