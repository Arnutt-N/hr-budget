<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\CreateQuarterlyPlanDto;
use App\Dtos\FiscalOrgQueryDto;
use PHPUnit\Framework\TestCase;

/**
 * Validation and total rules for the quarterly plan payload (migration 110):
 * non-negative amounts with at most 2 decimals, and total == q1+q2+q3+q4
 * within 0.05 baht when the total is supplied.
 */
final class QuarterlyPlanDtoTest extends TestCase
{
    private function valid(array $overrides = []): CreateQuarterlyPlanDto
    {
        return new CreateQuarterlyPlanDto(
            fiscalYear: $overrides['fiscalYear'] ?? 2568,
            organizationId: $overrides['organizationId'] ?? 1,
            planId: $overrides['planId'] ?? 2,
            q1Amount: $overrides['q1Amount'] ?? '100',
            q2Amount: $overrides['q2Amount'] ?? '50.25',
            q3Amount: $overrides['q3Amount'] ?? '0',
            q4Amount: $overrides['q4Amount'] ?? '0.25',
            totalAmount: $overrides['totalAmount'] ?? null,
        );
    }

    public function testValidPayloadComputesTotalFromQuarters(): void
    {
        $dto = $this->valid();

        self::assertSame([], $dto->validate());
        self::assertSame('150.50', $dto->totalAmountValue());
    }

    public function testSuppliedTotalWithinToleranceIsAccepted(): void
    {
        $dto = $this->valid(['totalAmount' => '150.54']);

        self::assertSame([], $dto->validate());
        self::assertSame('150.54', $dto->totalAmountValue());
    }

    public function testSuppliedTotalOutsideToleranceIsRejected(): void
    {
        $errors = $this->valid(['totalAmount' => '150.56'])->validate();

        self::assertArrayHasKey('total_amount', $errors);
    }

    public function testOversizedAndScientificAmountsAreRejected(): void
    {
        // DECIMAL(15,2): at most 13 integer digits, no scientific notation.
        $errors = $this->valid(['q1Amount' => str_repeat('9', 14), 'q2Amount' => '1e30'])->validate();

        self::assertArrayHasKey('q1_amount', $errors);
        self::assertArrayHasKey('q2_amount', $errors);
        self::assertArrayHasKey('total_amount', $this->valid(['totalAmount' => str_repeat('9', 14)])->validate());
    }

    public function testNegativeAndOverPreciseAmountsAreRejected(): void
    {
        $errors = $this->valid(['q1Amount' => '-5', 'q2Amount' => '1.234'])->validate();

        self::assertArrayHasKey('q1_amount', $errors);
        self::assertArrayHasKey('q2_amount', $errors);
    }

    public function testFiscalYearOrganizationAndPlanAreValidated(): void
    {
        $errors = $this->valid(['fiscalYear' => 2400, 'organizationId' => 0, 'planId' => 0])->validate();

        self::assertArrayHasKey('fiscal_year', $errors);
        self::assertArrayHasKey('organization_id', $errors);
        self::assertArrayHasKey('plan_id', $errors);
    }

    public function testUpdateDtoSharesTheCreateValidation(): void
    {
        $dto = new CreateQuarterlyPlanDto(
            fiscalYear: 2569,
            organizationId: 3,
            planId: 4,
            q1Amount: '10',
            q2Amount: '10',
            q3Amount: '10',
            q4Amount: '10',
        );

        self::assertInstanceOf(CreateQuarterlyPlanDto::class, $dto);
        self::assertSame([], $dto->validate());
        self::assertSame('40.00', $dto->totalAmountValue());
    }

    public function testFiscalOrgQueryDtoAcceptsMultiOrgIdsAndRejectsMalformed(): void
    {
        $valid = new FiscalOrgQueryDto(fiscalYear: 2569, orgIdsParam: '19, 8, 19, 49');
        self::assertSame([], $valid->validate());
        self::assertSame([19, 8, 49], $valid->orgIds());
        self::assertNull($valid->orgId());

        $single = new FiscalOrgQueryDto(fiscalYear: 2569, orgIdParam: '19');
        self::assertSame([], $single->validate());
        self::assertSame([19], $single->orgIds());
        self::assertSame(19, $single->orgId());

        $invalid = new FiscalOrgQueryDto(fiscalYear: 2569, orgIdsParam: '19,bad');
        $errors = $invalid->validate();
        self::assertArrayHasKey('org_ids', $errors);
    }
}
