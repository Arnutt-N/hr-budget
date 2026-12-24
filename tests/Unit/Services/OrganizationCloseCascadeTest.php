<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\UpdateOrganizationDto;
use App\Services\OrganizationService;
use PHPUnit\Framework\Attributes\DataProvider;

/** O06: closing a สำนัก/กอง or a sub-unit closes everything under it. */
final class OrganizationCloseCascadeTest extends RbacSqliteTestCase
{
    public function test_closing_a_division_closes_every_level_below_it(): void
    {
        $department = $this->unit('department', null, 1);
        $division = $this->unit('division', $department, 2);
        $section = $this->unit('section', $division, 3);
        $deepest = $this->unit('section', $section, 4);
        $branch = $this->unit('office', $division, 3);
        $sibling = $this->unit('division', $department, 2);

        $this->assertTrue($this->save($division, new UpdateOrganizationDto(isActive: false)));

        $this->assertSame([0, 0, 0, 0], $this->states($division, $section, $deepest, $branch));
        $this->assertSame([1, 1], $this->states($department, $sibling));
    }

    /** @return iterable<string,array{string,int}> */
    public static function cascadingTypes(): iterable
    {
        yield 'province' => ['province', 2];
        yield 'section' => ['section', 3];
        yield 'office' => ['office', 3];
    }

    #[DataProvider('cascadingTypes')]
    public function test_provinces_and_sub_units_cascade_too(string $orgType, int $level): void
    {
        $unit = $this->unit($orgType, null, $level);
        $child = $this->unit('section', $unit, $level + 1);

        $this->save($unit, new UpdateOrganizationDto(isActive: false));

        $this->assertSame([0, 0], $this->states($unit, $child));
    }

    public function test_an_open_unit_under_a_closed_one_is_closed_as_well(): void
    {
        $division = $this->unit('division', null, 2);
        $closedSection = $this->unit('section', $division, 3, active: 0);
        $openBelow = $this->unit('section', $closedSection, 4);

        $this->save($division, new UpdateOrganizationDto(isActive: false));

        $this->assertSame([0, 0], $this->states($closedSection, $openBelow));
    }

    public function test_reopening_leaves_the_sub_units_closed(): void
    {
        $division = $this->unit('division', null, 2);
        $section = $this->unit('section', $division, 3);
        $this->save($division, new UpdateOrganizationDto(isActive: false));

        $this->save($division, new UpdateOrganizationDto(isActive: true));

        $this->assertSame([1, 0], $this->states($division, $section));
    }

    public function test_saving_an_already_closed_unit_leaves_a_reopened_sub_unit_open(): void
    {
        $division = $this->unit('division', null, 2, active: 0);
        $reopened = $this->unit('section', $division, 3);

        $this->save($division, new UpdateOrganizationDto(nameTh: 'ชื่อใหม่', isActive: false));

        $this->assertSame([0, 1], $this->states($division, $reopened));
    }

    /** @return iterable<string,array{string,string,int}> */
    public static function levelsThatDoNotCascade(): iterable
    {
        yield 'ministry' => ['ministry', 'department', 0];
        yield 'department' => ['department', 'division', 1];
    }

    #[DataProvider('levelsThatDoNotCascade')]
    public function test_ministry_and_department_close_only_themselves(string $orgType, string $childType, int $level): void
    {
        $unit = $this->unit($orgType, null, $level);
        $child = $this->unit($childType, $unit, $level + 1);

        $this->save($unit, new UpdateOrganizationDto(isActive: false));

        $this->assertSame([0, 1], $this->states($unit, $child));
    }

    public function test_a_rename_of_an_open_unit_closes_nothing(): void
    {
        $division = $this->unit('division', null, 2);
        $section = $this->unit('section', $division, 3);

        $this->save($division, new UpdateOrganizationDto(nameTh: 'ชื่อใหม่'));
        $this->save($division, new UpdateOrganizationDto(nameTh: 'ชื่อใหม่กว่า', isActive: true));

        $this->assertSame([1, 1], $this->states($division, $section));
    }

    public function test_a_failure_partway_leaves_every_row_unchanged(): void
    {
        $division = $this->unit('division', null, 2);
        $section = $this->unit('section', $division, 3);
        $deepest = $this->unit('section', $section, 4);
        $this->pdo->exec(
            "CREATE TRIGGER fail_on_deepest BEFORE UPDATE ON organizations WHEN NEW.id = {$deepest}
             BEGIN SELECT RAISE(ABORT, 'simulated failure'); END"
        );

        try {
            $this->save($division, new UpdateOrganizationDto(isActive: false));
            $this->fail('the simulated failure must reach the caller');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('simulated failure', $e->getMessage());
        }

        $this->assertSame([1, 1, 1], $this->states($division, $section, $deepest));
    }

    private function unit(string $orgType, ?int $parentId, int $level, int $active = 1): int
    {
        return Database::insert('organizations', [
            'code' => 'T-' . bin2hex(random_bytes(4)),
            'name_th' => 'หน่วยทดสอบ',
            'org_type' => $orgType,
            'parent_id' => $parentId,
            'level' => $level,
            'is_active' => $active,
        ]);
    }

    private function save(int $id, UpdateOrganizationDto $dto): ?bool
    {
        return (new OrganizationService())->update('admin', $id, $dto);
    }

    /** @return list<int> */
    private function states(int ...$ids): array
    {
        return array_map(
            static fn (int $id): int => (int) Database::queryOne('SELECT is_active FROM organizations WHERE id = ?', [$id])['is_active'],
            array_values($ids),
        );
    }
}
