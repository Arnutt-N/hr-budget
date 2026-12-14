<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Dtos\UpdateAllowanceTypeDto;
use App\Repositories\AllowanceTypeRepository;
use App\Services\AllowanceTypeService;
use PHPUnit\Framework\TestCase;

final class AllowanceTypeServiceTest extends TestCase
{
    public function test_update_dto_rejects_empty_code_and_empty_name_th(): void
    {
        $dto = new UpdateAllowanceTypeDto(
            nameTh: '',
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: '',
        );

        $errors = $dto->validate();
        $this->assertArrayHasKey('code', $errors);
        $this->assertArrayHasKey('name_th', $errors);
    }

    public function test_update_code_succeeds_when_unique_or_same_row(): void
    {
        $repo = new class extends AllowanceTypeRepository {
            public array $updated = [];

            public function findById(int $id): ?array
            {
                return ['id' => $id, 'code' => 'OLD_CODE'];
            }

            public function findByCode(string $code): ?array
            {
                return $code === 'OLD_CODE' ? ['id' => 5, 'code' => 'OLD_CODE'] : null;
            }

            public function update(int $id, array $data): bool
            {
                $this->updated = [$id, $data];
                return true;
            }
        };

        $service = new AllowanceTypeService($repo);
        $dto = new UpdateAllowanceTypeDto(
            nameTh: 'ชื่อใหม่',
            shortName: 'ย่อ',
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: 'NEW_CODE',
        );

        $this->assertTrue($service->update('admin', 5, $dto));
        $this->assertSame(5, $repo->updated[0]);
        $this->assertSame('NEW_CODE', $repo->updated[1]['code']);
        $this->assertSame('ชื่อใหม่', $repo->updated[1]['name_th']);
    }

    public function test_update_code_fails_when_code_belongs_to_another_row(): void
    {
        $repo = new class extends AllowanceTypeRepository {
            public function findById(int $id): ?array
            {
                return ['id' => $id, 'code' => 'OLD_CODE'];
            }

            public function findByCode(string $code): ?array
            {
                return ['id' => 99, 'code' => $code];
            }

            public function update(int $id, array $data): bool
            {
                return true;
            }
        };

        $service = new AllowanceTypeService($repo);
        $dto = new UpdateAllowanceTypeDto(
            nameTh: null,
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: 'TAKEN_CODE',
        );

        $this->assertFalse($service->update('admin', 5, $dto));
    }
}
