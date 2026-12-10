<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\CreateKpiDefinitionDto;
use App\Dtos\KpiDashboardQueryDto;
use App\Dtos\RecordKpiActualDto;
use App\Dtos\UpsertKpiTargetDto;
use App\Dtos\VerifyKpiActualDto;
use PHPUnit\Framework\TestCase;

final class KpiDtoTest extends TestCase
{
    // ---- CreateKpiDefinitionDto ----

    /** @test */
    public function definition_accepts_the_action_plan_fields(): void
    {
        $dto = new CreateKpiDefinitionDto(
            kpiSourceId: 1,
            code: 'MOJ_GOAL_1',
            nameTh: 'ตัวชี้วัดเป้าหมายกระทรวง',
            fiscalYear: 2569,
            kpiLevel: 'ministry_goal',
            indicatorCategory: 'quality',
            serviceGoalText: 'ประชาชนได้รับบริการงานยุติธรรมอย่างเท่าเทียม',
        );

        $this->assertSame([], $dto->validate());
    }

    /** @test */
    public function definition_rejects_unknown_enums_and_bad_year(): void
    {
        $dto = new CreateKpiDefinitionDto(
            kpiSourceId: 0,
            code: 'bad code!',
            nameTh: '',
            fiscalYear: 2499,
            metricType: 'unknown',
            targetType: 'unknown',
            kpiLevel: 'unknown',
            indicatorCategory: 'unknown',
        );

        $errors = $dto->validate();

        $this->assertArrayHasKey('kpi_source_id', $errors);
        $this->assertArrayHasKey('code', $errors);
        $this->assertArrayHasKey('name_th', $errors);
        $this->assertArrayHasKey('fiscal_year', $errors);
        $this->assertArrayHasKey('metric_type', $errors);
        $this->assertArrayHasKey('target_type', $errors);
        $this->assertArrayHasKey('kpi_level', $errors);
        $this->assertArrayHasKey('indicator_category', $errors);
    }

    /** @test */
    public function definition_rejects_bad_colors_and_oversized_service_goal(): void
    {
        $dto = new CreateKpiDefinitionDto(
            kpiSourceId: 1,
            code: 'K1',
            nameTh: 'KPI',
            fiscalYear: 2570,
            colorGood: 'green',
            serviceGoalText: str_repeat('ก', 501),
        );

        $errors = $dto->validate();

        $this->assertArrayHasKey('color_good', $errors);
        $this->assertArrayHasKey('service_goal_text', $errors);
    }

    // ---- UpsertKpiTargetDto ----

    private function target(array $overrides = []): UpsertKpiTargetDto
    {
        return new UpsertKpiTargetDto(...array_merge([
            'kpiDefinitionId' => 1,
            'fiscalYear' => 2570,
            'targetValue' => '100.50',
            'organizations' => [
                ['organization_id' => 1, 'ownership_role' => 'lead', 'sub_target_value' => '60', 'sub_target_note' => null],
                ['organization_id' => 2, 'ownership_role' => 'co_owner', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ], $overrides));
    }

    /** @test */
    public function target_accepts_a_multi_owner_quarterly_payload(): void
    {
        $dto = $this->target(['periodType' => 'quarterly', 'periodValue' => 1]);

        $this->assertSame([], $dto->validate());
    }

    /** @test */
    public function target_rejects_period_values_that_violate_the_051_constraints(): void
    {
        $this->assertArrayHasKey('period_value', $this->target(['periodValue' => 1])->validate()); // yearly
        $this->assertArrayHasKey('period_value', $this->target(['periodType' => 'quarterly', 'periodValue' => 5])->validate());
        $this->assertArrayHasKey('period_value', $this->target(['periodType' => 'monthly', 'periodValue' => 13])->validate());
        $this->assertArrayHasKey('period_value', $this->target(['periodType' => 'weekly', 'periodValue' => 53])->validate());
        $this->assertArrayHasKey('period_start_date', $this->target(['periodType' => 'weekly', 'periodValue' => 3])->validate());
        $this->assertArrayHasKey('period_start_date', $this->target([
            'periodType' => 'weekly', 'periodValue' => 3,
            'periodStartDate' => '2026-02-30', 'periodEndDate' => '2026-03-06',
        ])->validate());
    }

    /** @test */
    public function target_accepts_a_weekly_payload_with_dates(): void
    {
        $dto = $this->target([
            'periodType' => 'weekly',
            'periodValue' => 3,
            'periodStartDate' => '2026-10-15',
            'periodEndDate' => '2026-10-21',
        ]);

        $this->assertSame([], $dto->validate());
    }

    /** @test */
    public function target_rejects_bad_amounts_and_owner_rows(): void
    {
        $this->assertArrayHasKey('target_value', $this->target(['targetValue' => '-1'])->validate());
        $this->assertArrayHasKey('target_value', $this->target(['targetValue' => 'abc'])->validate());
        $this->assertArrayHasKey('threshold_warning', $this->target(['thresholdWarning' => '-5'])->validate());

        $this->assertArrayHasKey('organization_ids', $this->target([
            'organizations' => [['organization_id' => 0, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null]],
        ])->validate());
        $this->assertArrayHasKey('organization_ids', $this->target([
            'organizations' => [
                ['organization_id' => 1, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null],
                ['organization_id' => 1, 'ownership_role' => 'co_owner', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ])->validate());
        $this->assertArrayHasKey('organization_ids', $this->target([
            'organizations' => [['organization_id' => 1, 'ownership_role' => 'owner', 'sub_target_value' => null, 'sub_target_note' => null]],
        ])->validate());
        $this->assertArrayHasKey('organization_ids', $this->target([
            'organizations' => [['organization_id' => 1, 'ownership_role' => 'lead', 'sub_target_value' => '-2', 'sub_target_note' => null]],
        ])->validate());
    }

    /** @test */
    public function target_validates_period_dates_for_all_period_types(): void
    {
        // Invalid calendar dates must fail even when the dates are optional
        // for the type (yearly/quarterly/monthly), not only for weekly.
        $this->assertArrayHasKey('period_start_date', $this->target(['periodStartDate' => '2026-02-30'])->validate());
        $this->assertArrayHasKey('period_end_date', $this->target([
            'periodType' => 'quarterly', 'periodValue' => 1, 'periodEndDate' => '2026-13-01',
        ])->validate());
        $this->assertArrayHasKey('period_start_date', $this->target([
            'periodType' => 'monthly', 'periodValue' => 1, 'periodStartDate' => 'bad',
        ])->validate());

        // start after end is rejected for every type.
        $errors = $this->target([
            'periodType' => 'monthly', 'periodValue' => 1,
            'periodStartDate' => '2026-03-02', 'periodEndDate' => '2026-03-01',
        ])->validate();
        $this->assertTrue(isset($errors['period_start_date']) || isset($errors['period_end_date']));

        $errors = $this->target([
            'periodType' => 'weekly', 'periodValue' => 3,
            'periodStartDate' => '2026-10-21', 'periodEndDate' => '2026-10-15',
        ])->validate();
        $this->assertTrue(isset($errors['period_start_date']) || isset($errors['period_end_date']));
    }

    /** @test */
    public function target_rejects_scientific_notation_and_oversized_numbers(): void
    {
        // DECIMAL(15,2) allows at most 13 integer digits; 1e30 is_numeric()
        // but must not reach MySQL (out of range -> 500).
        $this->assertArrayHasKey('target_value', $this->target(['targetValue' => '1e30'])->validate());
        $this->assertArrayHasKey('target_value', $this->target(['targetValue' => str_repeat('9', 14)])->validate());
        $this->assertArrayHasKey('threshold_warning', $this->target(['thresholdWarning' => '1e3'])->validate());
        $this->assertArrayHasKey('organization_ids', $this->target([
            'organizations' => [['organization_id' => 1, 'ownership_role' => 'lead', 'sub_target_value' => '1e3', 'sub_target_note' => null]],
        ])->validate());
    }

    /** @test */
    public function target_accepts_an_empty_owner_list_for_a_global_target(): void
    {
        // Global targets are allowed only for hasAll callers; that rule lives
        // in KpiService, not the DTO.
        $this->assertSame([], $this->target(['organizations' => []])->validate());
    }

    // ---- RecordKpiActualDto ----

    /** @test */
    public function actual_rejects_bad_value_and_date(): void
    {
        $dto = new RecordKpiActualDto(0, 'abc', '2026-02-30');

        $errors = $dto->validate();

        $this->assertArrayHasKey('kpi_target_id', $errors);
        $this->assertArrayHasKey('actual_value', $errors);
        $this->assertArrayHasKey('recorded_date', $errors);
    }

    /** @test */
    public function actual_accepts_a_valid_payload(): void
    {
        $dto = new RecordKpiActualDto(7, '95.25', '2026-12-31', ['note' => 'ok'], 'DOC-1');

        $this->assertSame([], $dto->validate());
    }

    // ---- VerifyKpiActualDto ----

    /** @test */
    public function verify_requires_an_explicit_boolean(): void
    {
        $this->assertArrayHasKey('verified', (new VerifyKpiActualDto(null))->validate());
        $this->assertSame([], (new VerifyKpiActualDto(false))->validate());
        $this->assertSame([], (new VerifyKpiActualDto(true, 'ตรวจแล้ว'))->validate());
    }

    // ---- KpiDashboardQueryDto ----

    /** @test */
    public function dashboard_query_validates_its_filters(): void
    {
        $valid = new KpiDashboardQueryDto(2570, 'agency_goal', '3', '2');
        $this->assertSame([], $valid->validate());
        $this->assertSame('agency_goal', $valid->kpiLevel());
        $this->assertSame(3, $valid->orgId());
        $this->assertSame(2, $valid->quarter());

        $invalid = new KpiDashboardQueryDto(2400, 'unknown', '0', '5');
        $errors = $invalid->validate();
        $this->assertArrayHasKey('fiscal_year', $errors);
        $this->assertArrayHasKey('kpi_level', $errors);
        $this->assertArrayHasKey('org_id', $errors);
        $this->assertArrayHasKey('quarter', $errors);
    }
}
