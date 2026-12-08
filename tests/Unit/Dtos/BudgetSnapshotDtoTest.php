<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\BudgetSnapshotQueryDto;
use App\Dtos\ImportBudgetSnapshotDto;
use PHPUnit\Framework\TestCase;

final class BudgetSnapshotDtoTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function test_query_defaults_to_config_fiscal_year(): void
    {
        $_GET = [];

        $dto = BudgetSnapshotQueryDto::fromQueryString();

        $config = require __DIR__ . '/../../../config/app.php';
        $this->assertSame((int) $config['fiscal_year']['current'], $dto->fiscalYear);
        $this->assertNull($dto->asOfDate);
    }

    public function test_query_reads_params(): void
    {
        $_GET = ['fiscal_year' => '2568', 'as_of_date' => '2025-09-30'];

        $dto = BudgetSnapshotQueryDto::fromQueryString();

        $this->assertSame(2568, $dto->fiscalYear);
        $this->assertSame('2025-09-30', $dto->asOfDate);
        $this->assertSame([], $dto->validate());
    }

    public function test_query_rejects_bad_date(): void
    {
        $_GET = ['fiscal_year' => '2568', 'as_of_date' => '2025-02-31'];

        $errors = BudgetSnapshotQueryDto::fromQueryString()->validate();

        $this->assertArrayHasKey('as_of_date', $errors);
    }

    public function test_query_rejects_fiscal_year_out_of_range(): void
    {
        $_GET = ['fiscal_year' => '2499'];

        $this->assertArrayHasKey('fiscal_year', BudgetSnapshotQueryDto::fromQueryString()->validate());
    }

    public function test_import_derives_fiscal_month_and_grain_key(): void
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => 1,
            'fiscal_year' => 2568,
            'snapshot_date' => '2024-12-15',
            'snapshot_scope' => 'org_total',
            'allocated_received' => '100.00',
            'transfer' => '0',
            'disbursed' => '10.00',
            'pending' => '0',
            'po_commitment' => '0',
            'remaining' => '90.00',
            'net_budget' => '100.00',
            // A client-supplied month must be ignored.
            'fiscal_month' => 99,
        ]]]);

        $this->assertCount(1, $dto->rows);
        $row = $dto->rows[0];
        $this->assertSame(12, $row['fiscal_month']);
        $this->assertStringStartsWith('2568|org_total|1|2024-12-15|', $row['grain_key']);
        $this->assertSame([], $dto->validate());
    }

    public function test_import_rejects_invalid_row_fields(): void
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => 0,
            'fiscal_year' => 2499,
            'snapshot_date' => '15/12/2024',
            'snapshot_scope' => 'bogus',
            'allocated_received' => '-5',
        ]]]);

        $errors = $dto->validate();

        $this->assertArrayHasKey('rows.0.organization_id', $errors);
        $this->assertArrayHasKey('rows.0.fiscal_year', $errors);
        $this->assertArrayHasKey('rows.0.snapshot_date', $errors);
        $this->assertArrayHasKey('rows.0.snapshot_scope', $errors);
        $this->assertArrayHasKey('rows.0.allocated_received', $errors);
    }

    public function test_import_dry_run_defaults_true_and_needs_explicit_false(): void
    {
        $this->assertTrue(ImportBudgetSnapshotDto::fromArray(['rows' => []])->dryRun);
        $this->assertFalse(ImportBudgetSnapshotDto::fromArray(['rows' => [], 'dry_run' => false])->dryRun);
        $this->assertTrue(ImportBudgetSnapshotDto::fromArray(['rows' => [], 'dry_run' => 'true'])->dryRun);
    }

    public function test_import_accepts_the_signed_columns_from_the_reference_pdf(): void
    {
        // งวด ก.ย. 68, กองบริหารทรัพยากรบุคคล: transfer and remaining are
        // negative in the source document, so an import must not clip them.
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => 1,
            'fiscal_year' => 2568,
            'snapshot_date' => '2025-09-30',
            'snapshot_scope' => 'org_total',
            'allocated_pba' => '246684200.00',
            'allocated_received' => '246684200.00',
            'transfer' => '-2905649.94',
            'disbursed' => '247771011.08',
            'pending' => '0',
            'po_commitment' => '0',
            'remaining' => '-3992461.02',
            'net_budget' => '243778550.06',
        ]]]);

        $this->assertSame([], $dto->validate());
        $this->assertStringStartsWith('2568|org_total|1|2025-09-30|', $dto->rows[0]['grain_key']);
        $this->assertSame('-2905649.94', $dto->rows[0]['transfer']);
        $this->assertSame('-3992461.02', $dto->rows[0]['remaining']);
    }

    public function test_import_still_rejects_negative_stock_columns(): void
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => 1,
            'fiscal_year' => 2568,
            'snapshot_date' => '2025-09-30',
            'allocated_received' => '-5',
            'disbursed' => '-1',
        ]]]);

        $errors = $dto->validate();

        $this->assertArrayHasKey('rows.0.allocated_received', $errors);
        $this->assertArrayHasKey('rows.0.disbursed', $errors);
        $this->assertArrayNotHasKey('rows.0.transfer', $errors);
    }

    public function test_import_rejects_a_signed_value_that_is_not_a_number(): void
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => 1,
            'fiscal_year' => 2568,
            'snapshot_date' => '2025-09-30',
            'transfer' => '-2,905,649.94',
        ]]]);

        $this->assertArrayHasKey('rows.0.transfer', $dto->validate());
    }

    public function test_import_empty_rows_is_rejected(): void
    {
        $this->assertArrayHasKey('rows', ImportBudgetSnapshotDto::fromArray(['rows' => []])->validate());
    }

    public function test_import_non_array_row_is_reported_not_dropped(): void
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => ['oops']]);

        $this->assertArrayHasKey('rows.0', $dto->validate());
    }
}
