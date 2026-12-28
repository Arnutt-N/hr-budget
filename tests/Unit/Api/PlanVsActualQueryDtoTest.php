<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Dtos\PlanVsActualQueryDto;
use PHPUnit\Framework\TestCase;

/**
 * Plan-vs-Actual query transport: defaults, positive-int parsing and the Thai
 * 422 field map for malformed input.
 */
final class PlanVsActualQueryDtoTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
    }

    protected function tearDown(): void
    {
        $_GET = [];
        parent::tearDown();
    }

    public function test_defaults_to_the_configured_fiscal_year(): void
    {
        $dto = PlanVsActualQueryDto::fromQueryString(['current' => 2570]);

        $this->assertSame(2570, $dto->fiscalYear);
        $this->assertNull($dto->orgId());
        $this->assertNull($dto->planId());
        $this->assertNull($dto->asOfDate);
        $this->assertSame([], $dto->validate());
    }

    public function test_reads_and_parses_query_string_values(): void
    {
        $_GET = [
            'fiscal_year' => '2571',
            'org_id' => '12',
            'plan_id' => '3',
            'as_of_date' => '2025-09-30',
        ];

        $dto = PlanVsActualQueryDto::fromQueryString();

        $this->assertSame(2571, $dto->fiscalYear);
        $this->assertSame(12, $dto->orgId());
        $this->assertSame(3, $dto->planId());
        $this->assertSame('2025-09-30', $dto->asOfDate);
        $this->assertSame([], $dto->validate());
    }

    public function test_empty_strings_become_absent(): void
    {
        $_GET = ['org_id' => '  ', 'plan_id' => '', 'as_of_date' => ''];

        $dto = PlanVsActualQueryDto::fromQueryString(['current' => 2570]);

        $this->assertNull($dto->orgId());
        $this->assertNull($dto->planId());
        $this->assertNull($dto->asOfDate);
        $this->assertSame([], $dto->validate());
    }

    public function test_rejects_out_of_range_fiscal_year(): void
    {
        $_GET = ['fiscal_year' => '2499'];

        $errors = PlanVsActualQueryDto::fromQueryString()->validate();

        $this->assertSame('ปีงบประมาณไม่ถูกต้อง', $errors['fiscal_year']);
    }

    /** @test */
    public function rejects_non_positive_ids_and_bad_dates(): void
    {
        $_GET = [
            'fiscal_year' => '2570',
            'org_id' => 'abc',
            'plan_id' => '0',
            'as_of_date' => '2025-02-30',
        ];

        $errors = PlanVsActualQueryDto::fromQueryString()->validate();

        $this->assertSame('รหัสหน่วยงานไม่ถูกต้อง', $errors['org_id']);
        $this->assertSame('รหัสแผนงานไม่ถูกต้อง', $errors['plan_id']);
        $this->assertSame('รูปแบบวันที่ต้องเป็น YYYY-MM-DD', $errors['as_of_date']);
    }

    public function test_parses_org_ids_and_exact_orgs_with_precedence_over_org_id(): void
    {
        $_GET = [
            'fiscal_year' => '2570',
            'org_ids' => '19, 8, 19',
            'org_id' => '99',
            'exact_orgs' => '1',
        ];

        $dto = PlanVsActualQueryDto::fromQueryString();

        $this->assertSame([], $dto->validate());
        $this->assertSame([19, 8], $dto->orgIds());
        $this->assertTrue($dto->exactOrgs);
    }

    public function test_rejects_malformed_org_ids(): void
    {
        $_GET = [
            'fiscal_year' => '2570',
            'org_ids' => '19,abc',
        ];

        $errors = PlanVsActualQueryDto::fromQueryString()->validate();

        $this->assertSame('รหัสหน่วยงานไม่ถูกต้อง', $errors['org_ids']);
    }
}
