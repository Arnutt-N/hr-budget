<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\UpdateOrganizationDto;
use App\Repositories\OrganizationRepository;
use App\Services\OrganizationService;
use PDO;
use PHPUnit\Framework\TestCase;

final class OrganizationServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($pdo);
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }
    public function testUpdateRejectsSelfParent(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturn(['id' => 5, 'parent_id' => null, 'level' => 0]);
        $repo->expects($this->never())->method('update');

        $service = new OrganizationService($repo);

        $this->assertFalse($service->update('admin', 5, new UpdateOrganizationDto(parentId: 5)));
    }

    public function testUpdateRejectsAncestorCycle(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturnMap([
            [5, ['id' => 5, 'parent_id' => null, 'level' => 0]],
            [15, ['id' => 15, 'parent_id' => 10, 'level' => 2]],
            [10, ['id' => 10, 'parent_id' => 5, 'level' => 1]],
        ]);
        $repo->expects($this->never())->method('update');

        $service = new OrganizationService($repo);

        $this->assertFalse($service->update('admin', 5, new UpdateOrganizationDto(parentId: 15)));
    }

    public function testUpdateSyncsDescendantLevelsWhenParentChanges(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturnMap([
            [10, ['id' => 10, 'org_type' => 'department', 'parent_id' => null, 'level' => 1]],
            [5, ['id' => 5, 'org_type' => 'ministry', 'parent_id' => null, 'level' => 0]],
        ]);
        $repo->method('findByParentId')->willReturnCallback(
            static fn (int $parentId) => match ($parentId) {
                10 => [
                    ['id' => 20, 'parent_id' => 10, 'level' => 2],
                    ['id' => 21, 'parent_id' => 10, 'level' => 2],
                ],
                default => [],
            }
        );
        // First update is the moving org itself (parent_id + level), then each
        // child gets that level + 1.
        $expected = [
            [10, ['parent_id' => 5, 'level' => 1]],
            [20, ['level' => 2]],
            [21, ['level' => 2]],
        ];
        $repo->expects($this->exactly(3))
            ->method('update')
            ->willReturnCallback(function (int $id, array $data) use (&$expected): bool {
                $expectedRow = array_shift($expected);
                $this->assertSame($expectedRow, [$id, $data], "update({$id}) must match the expected transition");
                return true;
            });

        $service = new OrganizationService($repo);

        $this->assertTrue($service->update('admin', 10, new UpdateOrganizationDto(parentId: 5)));
    }

    public function testUpdateRejectsNonexistentParent(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturnMap([
            [5, ['id' => 5, 'parent_id' => null, 'level' => 0]],
            // 77 does not exist
        ]);
        $repo->expects($this->never())->method('update');

        $service = new OrganizationService($repo);

        $this->assertFalse($service->update('admin', 5, new UpdateOrganizationDto(parentId: 77)));
    }

    public function testUpdateRejectsDuplicateCode(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturn(['id' => 5, 'code' => 'OLD', 'parent_id' => null, 'level' => 0]);
        $repo->method('findByCode')->willReturn(['id' => 9, 'code' => 'NEW']);
        $repo->expects($this->never())->method('update');

        $service = new OrganizationService($repo);

        $this->assertFalse($service->update('admin', 5, new UpdateOrganizationDto(code: 'NEW')));
    }

    public function testUpdateKeepsOwnCodeWithoutClash(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturn(['id' => 5, 'code' => 'SAME', 'parent_id' => null, 'level' => 0]);
        $repo->method('findByCode')->willReturn(['id' => 5, 'code' => 'SAME']);
        $repo->expects($this->once())->method('update')
            ->with(5, ['name_th' => 'ใหม่'])
            ->willReturn(true);

        $service = new OrganizationService($repo);

        $this->assertTrue($service->update('admin', 5, new UpdateOrganizationDto(nameTh: 'ใหม่')));
    }

    public function testUpdateReturnsNullForAMissingOrganization(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('findById')->willReturn(null);
        $repo->expects($this->never())->method('update');

        $this->assertNull((new OrganizationService($repo))->update('admin', 5, new UpdateOrganizationDto(nameTh: 'ใหม่')));
    }

    public function testDeleteReturnsNullForAMissingOrganization(): void
    {
        $repo = $this->createMock(OrganizationRepository::class);
        $repo->method('delete')->willReturn(false);

        $this->assertNull((new OrganizationService($repo))->delete('admin', 5));
    }
}
