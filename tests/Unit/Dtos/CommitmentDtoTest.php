<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\UpsertCommitmentDto;
use PHPUnit\Framework\TestCase;

/**
 * Validation for the multi-year commitment payload (migration 109): fiscal
 * year range, whitelisted status/source/schedule types, amount scale and the
 * unique schedule year grain.
 */
final class CommitmentDtoTest extends TestCase
{
    /** @param list<array{schedule_fiscal_year:int,schedule_type:string,amount:string}> $schedules */
    private function valid(array $overrides = [], array $schedules = []): UpsertCommitmentDto
    {
        return new UpsertCommitmentDto(
            fiscalYear: $overrides['fiscalYear'] ?? 2568,
            organizationId: $overrides['organizationId'] ?? 1,
            itemName: array_key_exists('itemName', $overrides) ? $overrides['itemName'] : 'ครุภัณฑ์ทดสอบ',
            commitmentStatus: $overrides['commitmentStatus'] ?? 'ongoing',
            budgetSource: $overrides['budgetSource'] ?? 'budgetary',
            totalCeiling: $overrides['totalCeiling'] ?? '1000.00',
            quantity: $overrides['quantity'] ?? null,
            unitPrice: $overrides['unitPrice'] ?? null,
            startFiscalYear: $overrides['startFiscalYear'] ?? 2568,
            endFiscalYear: $overrides['endFiscalYear'] ?? 2570,
            schedules: $schedules,
        );
    }

    public function testValidPayloadWithSchedulesPasses(): void
    {
        $dto = $this->valid(['totalCeiling' => '1000.50'], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '400'],
            ['schedule_fiscal_year' => 2569, 'schedule_type' => 'future_committed', 'amount' => '600.50'],
        ]);

        self::assertSame([], $dto->validate());
        self::assertSame('400.00', $dto->scheduleData()[0]['amount']);
    }

    public function testEnumsAndFiscalYearAreWhitelisted(): void
    {
        $errors = $this->valid([
            'fiscalYear' => 2400,
            'commitmentStatus' => 'unknown',
            'budgetSource' => 'other',
        ])->validate();

        self::assertArrayHasKey('fiscal_year', $errors);
        self::assertArrayHasKey('commitment_status', $errors);
        self::assertArrayHasKey('budget_source', $errors);
    }

    public function testItemNameIsRequired(): void
    {
        self::assertArrayHasKey('item_name', $this->valid(['itemName' => null])->validate());
    }

    public function testOversizedAndScientificAmountsAreRejected(): void
    {
        // DECIMAL(15,2) ceiling/unit_price/schedule amounts: 13 integer
        // digits max. Quantity is DECIMAL(12,2): 10 integer digits max.
        self::assertArrayHasKey('total_ceiling', $this->valid(['totalCeiling' => str_repeat('9', 14)])->validate());
        self::assertArrayHasKey('total_ceiling', $this->valid(['totalCeiling' => '1e30'])->validate());
        self::assertArrayHasKey('unit_price', $this->valid(['unitPrice' => str_repeat('9', 14)])->validate());
        self::assertArrayHasKey('quantity', $this->valid(['quantity' => str_repeat('9', 11)])->validate());
        self::assertArrayHasKey('quantity', $this->valid(['quantity' => '1e3'])->validate());

        $errors = $this->valid([], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => str_repeat('9', 14)],
        ])->validate();
        self::assertArrayHasKey('schedules', $errors);
    }

    public function testNegativeAndOverPreciseAmountsAreRejected(): void
    {
        $errors = $this->valid(['totalCeiling' => '-1'])->validate();
        self::assertArrayHasKey('total_ceiling', $errors);
        self::assertArrayHasKey('total_ceiling', $this->valid(['totalCeiling' => '1.234'])->validate());
    }

    public function testStartYearAfterEndYearIsRejected(): void
    {
        $errors = $this->valid(['startFiscalYear' => 2570, 'endFiscalYear' => 2569])->validate();

        self::assertArrayHasKey('end_fiscal_year', $errors);
    }

    public function testDuplicateScheduleYearsAreRejected(): void
    {
        $errors = $this->valid([], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '10'],
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'future_committed', 'amount' => '20'],
        ])->validate();

        self::assertArrayHasKey('schedules', $errors);
    }

    public function testScheduleSumAboveCeilingIsRejected(): void
    {
        $errors = $this->valid(['totalCeiling' => '1000.00'], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '700'],
            ['schedule_fiscal_year' => 2569, 'schedule_type' => 'future_committed', 'amount' => '400'],
        ])->validate();

        self::assertArrayHasKey('schedules', $errors);
    }

    public function testScheduleSumWithinCeilingAndZeroCeilingPass(): void
    {
        self::assertSame([], $this->valid(['totalCeiling' => '1000.00'], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '600'],
        ])->validate());
        self::assertSame([], $this->valid(['totalCeiling' => '0'], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '600'],
        ])->validate());
    }

    public function testUnknownScheduleTypeAndBadAmountAreRejected(): void
    {
        $errors = $this->valid([], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'other', 'amount' => '10'],
        ])->validate();
        self::assertArrayHasKey('schedules', $errors);

        $errors = $this->valid([], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => 'x'],
        ])->validate();
        self::assertArrayHasKey('schedules', $errors);
    }
}
