<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\UpdateBudgetTargetDto;
use PHPUnit\Framework\TestCase;

/** Empty client strings must arrive as NULL, never 0 (FK / unique-index safety). */
final class UpdateBudgetTargetDtoTest extends TestCase
{
    public function test_empty_nullable_fields_stay_null(): void
    {
        $dto = UpdateBudgetTargetDto::fromRequest([
            'quarter' => '',
            'organization_id' => '',
            'category_id' => '',
            'target_percent' => '',
            'target_amount' => '',
        ]);

        $this->assertNull($dto->quarter);
        $this->assertNull($dto->organizationId);
        $this->assertNull($dto->categoryId);
        $this->assertNull($dto->targetPercent);
        $this->assertNull($dto->targetAmount);
    }

    public function test_null_nullable_fields_stay_null_and_values_survive(): void
    {
        $dto = UpdateBudgetTargetDto::fromRequest([
            'quarter' => null,
            'organization_id' => null,
            'category_id' => '7',
            'target_percent' => '12.5',
            'target_amount' => '1000',
        ]);

        $this->assertNull($dto->quarter);
        $this->assertNull($dto->organizationId);
        $this->assertSame(7, $dto->categoryId);
        $this->assertSame(12.5, $dto->targetPercent);
        $this->assertSame(1000.0, $dto->targetAmount);
    }
}
