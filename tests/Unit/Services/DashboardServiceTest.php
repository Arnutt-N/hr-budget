<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use App\Core\Database;
use App\Services\DashboardService;

class DashboardServiceTest extends TestCase
{
    use BudgetSnapshotFixture;

    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);

        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec("
            CREATE TABLE organizations (id INTEGER PRIMARY KEY, is_active INTEGER DEFAULT 1);
            INSERT INTO organizations (id) VALUES (1), (2), (3), (10);
        ");

        $this->pdo->exec("
            CREATE TABLE budget_trackings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                organization_id INTEGER,
                record_month INTEGER,
                disbursement_record_id INTEGER,
                activity_id INTEGER,
                expense_type_id INTEGER,
                expense_group_id INTEGER,
                expense_item_id INTEGER,
                allocated REAL DEFAULT 0,
                transfer REAL DEFAULT 0,
                disbursed REAL DEFAULT 0,
                pending REAL DEFAULT 0,
                po REAL DEFAULT 0, UNIQUE (disbursement_record_id, expense_item_id)
            )
        ");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function seedTracking(
        int $fy,
        float $allocated,
        float $transfer,
        float $disbursed,
        float $pending,
        float $po,
    ): void {
        $this->pdo->prepare(
            "INSERT INTO budget_trackings (fiscal_year, allocated, transfer, disbursed, pending, po)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$fy, $allocated, $transfer, $disbursed, $pending, $po]);
    }

    private function seedExpenditure(float $amount, int $year, int $month, int $org, int $item): void
    {
        (new \App\Repositories\DisbursementRecordRepository())->upsertTracking([
            'disbursement_record_id' => $item, 'activity_id' => 1,
            'expense_type_id' => null, 'expense_group_id' => null, 'expense_item_id' => $item,
            'fiscal_year' => $year, 'record_month' => $month, 'organization_id' => $org,
            'allocated' => '0', 'transfer' => '0', 'disbursed' => (string) $amount,
            'pending' => '0', 'po' => '0',
        ]);
    }

    /** @test */
    public function summary_aggregates_totals_and_percent(): void
    {
        $this->seedTracking(2569, 100.0, 0.0, 80.0, 0.0, 0.0);
        $this->seedTracking(2569, 0.0, 100.0, 0.0, 10.0, 10.0);
        // A different fiscal year must be excluded entirely.
        $this->seedTracking(2568, 999.0, 0.0, 999.0, 0.0, 0.0);

        $summary = (new DashboardService())->summary(2569);

        $this->assertSame(100.0, $summary['allocated']);
        $this->assertSame(100.0, $summary['transfer']);
        $this->assertSame(200.0, $summary['total_budget']);
        $this->assertSame(80.0, $summary['disbursed']);
        $this->assertSame(10.0, $summary['pending']);
        $this->assertSame(10.0, $summary['po']);
        $this->assertSame(100.0, $summary['total_used']);
        $this->assertSame(100.0, $summary['remaining']);
        $this->assertSame(50.0, $summary['used_percent']);
    }

    /** @test */
    public function summary_and_monthly_exclude_inactive_org_tracking_rows_but_keep_null_org_rows(): void
    {
        $this->pdo->exec('INSERT INTO organizations (id, is_active) VALUES (99, 0)');
        $this->pdo->exec(
            "INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, allocated, transfer, disbursed, pending, po) VALUES
             (2569, 1, 10, 100, 0, 80, 0, 0), (2569, 99, 10, 900, 0, 900, 0, 0), (2569, NULL, 10, 50, 0, 20, 0, 0)"
        );

        $service = new DashboardService();
        $summary = $service->summary(2569);

        $this->assertSame(150.0, $summary['allocated']);
        $this->assertSame(100.0, $summary['disbursed']);
        $this->assertSame(150.0, $summary['total_budget']);

        $chart = $service->monthlyExpenditure(2569);
        $this->assertSame(100.0, $chart['data'][0]);
        $this->assertSame(100.0, array_sum($chart['data']));
    }

    /** @test */
    public function summary_can_scope_to_org_ids(): void
    {
        $this->pdo->exec(
            "INSERT INTO budget_trackings (fiscal_year, organization_id, allocated)
             VALUES (2569, 1, 100), (2569, 2, 900)"
        );

        $summary = (new DashboardService())->summary(2569, [1]);

        $this->assertSame(100.0, $summary['allocated']);
    }

    /** @test */
    public function summary_with_no_data_returns_zeros(): void
    {
        $summary = (new DashboardService())->summary(2569);

        $this->assertSame(2569, $summary['fiscal_year']);
        $this->assertSame(0.0, $summary['allocated']);
        $this->assertSame(0.0, $summary['total_budget']);
        $this->assertSame(0.0, $summary['total_used']);
        $this->assertSame(0.0, $summary['remaining']);
        $this->assertSame(0.0, $summary['used_percent']);
    }

    /** @test */
    public function monthly_expenditure_buckets_into_fiscal_months(): void
    {
        $this->seedExpenditure(1000.0, 2569, 10, 1, 1);
        $this->seedExpenditure(500.0, 2569, 10, 1, 2);
        $this->seedExpenditure(300.0, 2569, 1, 1, 3);
        $this->seedExpenditure(200.0, 2569, 9, 1, 4);
        $this->seedExpenditure(7777.0, 2570, 10, 1, 5);
        $this->seedExpenditure(9000.0, 2569, 10, 2, 6);

        $service = new DashboardService();
        $chart = $service->monthlyExpenditure(2569, [1]);

        $this->assertCount(12, $chart['labels']);
        $this->assertCount(12, $chart['data']);
        $this->assertSame('ต.ค.', $chart['labels'][0]);
        $this->assertSame('ก.ย.', $chart['labels'][11]);
        $this->assertSame(1500.0, $chart['data'][0]);  // October
        $this->assertSame(0.0, $chart['data'][1]);     // November (empty)
        $this->assertSame(300.0, $chart['data'][3]);   // January
        $this->assertSame(200.0, $chart['data'][11]);
        $this->assertSame($service->summary(2569, [1])['disbursed'], array_sum($chart['data']));
        $this->assertSame(10500.0, $service->monthlyExpenditure(2569)['data'][0]);
        $this->assertSame(array_fill(0, 12, 0.0), $service->monthlyExpenditure(2569, [])['data']);
    }

    /** @test */
    public function monthly_expenditure_with_no_data_returns_twelve_zeros(): void
    {
        $chart = (new DashboardService())->monthlyExpenditure(2569);

        $this->assertSame(array_fill(0, 12, 0.0), $chart['data']);
    }

    public function test_unclassified_expenditure_is_visible_and_scoped(): void
    {
        $this->pdo->exec("INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, disbursed) VALUES
            (2569, 1, NULL, 25), (2569, 1, 13, 5), (2569, 2, NULL, 100), (2570, 1, NULL, 200)");
        $service = new DashboardService();
        $chart = $service->monthlyExpenditure(2569, [1]);
        $this->assertSame(2, $chart['unclassified_count']);
        $this->assertSame(30.0, $chart['unclassified_amount']);
        $this->assertSame($service->summary(2569, [1])['disbursed'], array_sum($chart['data']) + $chart['unclassified_amount']);
    }

    /** @test */
    public function test_unclassified_rows_with_zero_amount_are_not_reported(): void
    {
        $this->pdo->exec("INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, disbursed) VALUES
            (2569, 1, NULL, 0), (2569, 1, 13, 0)");
        $service = new DashboardService();
        $chart = $service->monthlyExpenditure(2569, [1]);
        $this->assertSame(0, $chart['unclassified_count']);
        $this->assertSame(0.0, $chart['unclassified_amount']);
    }

    /** @test */
    public function summary_reads_the_latest_snapshot_not_the_twelve_month_sum(): void
    {
        $this->seedSnapshotYear($this->pdo);

        $summary = (new DashboardService())->summary(2568);

        // September YTD only: 120, not 10+20+...+120 and not 12 × budget.
        $this->assertSame(120.0, $summary['disbursed']);
        $this->assertSame(1000.0, $summary['total_budget']);
        $this->assertSame(900.0, $summary['allocated_pba']);
        $this->assertSame(1000.0, $summary['allocated_received']);
        $this->assertSame('snapshot', $summary['data_source']);
        $this->assertSame('org_total', $summary['grain']);
        $this->assertSame('ok', $summary['used_percent_status']);
        $this->assertFalse($summary['remaining_negative']);
        $this->assertSame('2025-09-30', $summary['as_of_date']);
    }

    /** @test */
    public function monthly_expenditure_returns_deltas_and_cumulative_from_snapshots(): void
    {
        $this->seedSnapshotYear($this->pdo);

        $chart = (new DashboardService())->monthlyExpenditure(2568);

        $this->assertSame(120.0, array_sum($chart['data']));
        $this->assertSame(10.0, $chart['data'][0]);
        $this->assertSame(120.0, $chart['cumulative_data'][11]);
        $this->assertSame('snapshot', $chart['data_source']);
        $this->assertSame('2025-09-30', $chart['as_of_date']);
        $this->assertSame(0.0, $chart['unclassified_amount']);
        $this->assertSame(0, $chart['unclassified_count']);
    }

    /** @test */
    public function source_tracking_forces_the_tracking_path(): void
    {
        $this->seedSnapshotYear($this->pdo);
        $this->seedTracking(2568, 500.0, 0.0, 55.0, 0.0, 0.0);

        $summary = (new DashboardService())->summary(2568, null, 'tracking');
        $this->assertSame('tracking', $summary['data_source']);
        $this->assertNull($summary['as_of_date']);
        $this->assertSame(500.0, $summary['allocated']);
        $this->assertSame(55.0, $summary['disbursed']);

        $chart = (new DashboardService())->monthlyExpenditure(2568, null, 'tracking');
        $this->assertSame('tracking', $chart['data_source']);
        $this->assertNull($chart['as_of_date']);
        $this->assertSame(55.0, array_sum($chart['data']) + $chart['unclassified_amount']);
    }

    /** @test */
    public function monthly_series_carries_a_lagging_org_forward(): void
    {
        // Org 1 reports through September (120); org 2's last row is August
        // (999). September's stock must still include org 2, or the headline
        // (1119) disagrees with the chart (120) and September's delta swings
        // to -989 against a base that lost org 2.
        $this->seedSnapshotYear($this->pdo);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 2, 'fiscal_year' => 2568,
            'snapshot_date' => '2025-08-31', 'fiscal_month' => 8,
            'allocated_received' => 1000, 'disbursed' => 999,
        ]);

        $service = new DashboardService();
        $summary = $service->summary(2568);
        $chart = $service->monthlyExpenditure(2568);

        $this->assertSame(1119.0, $summary['disbursed']);
        $this->assertSame($summary['disbursed'], $chart['cumulative_data'][11]);
        $this->assertSame($summary['disbursed'], array_sum($chart['data']));
        $this->assertFalse($chart['has_negative_adjustment']);
    }

    /** @test */
    public function summary_zero_budget_marks_percent_unavailable_and_keeps_negative_remaining(): void
    {
        $this->seedTracking(2569, 0.0, 0.0, 5.0, 0.0, 0.0);

        $summary = (new DashboardService())->summary(2569);

        $this->assertSame(0.0, $summary['used_percent']);
        $this->assertSame('unavailable', $summary['used_percent_status']);
        $this->assertSame(-5.0, $summary['remaining']);
        $this->assertTrue($summary['remaining_negative']);
        $this->assertSame('tracking', $summary['grain']);
    }

    /** @test */
    public function summary_tiny_positive_percent_is_marked_below_threshold(): void
    {
        $this->seedTracking(2569, 1000000.0, 0.0, 1.0, 0.0, 0.0);

        $summary = (new DashboardService())->summary(2569);

        $this->assertSame(0.0, $summary['used_percent']);
        $this->assertSame('below_threshold', $summary['used_percent_status']);
    }

    /** @test */
    public function monthly_expenditure_carries_fiscal_year_and_grain_provenance(): void
    {
        $chart = (new DashboardService())->monthlyExpenditure(2569);

        $this->assertSame(2569, $chart['fiscal_year']);
        $this->assertSame('tracking', $chart['grain']);
        $this->assertSame('tracking', $chart['data_source']);
    }

    /** @test */
    public function legacy_rows_without_an_org_do_not_hide_a_tracking_year(): void
    {
        // Migration 069 kept allocation-level rows with organization_id NULL;
        // 103 labels them org_total. They are invisible to every reader, so a
        // year holding only those must keep the tracking path, not read zeros.
        $this->seedSnapshot($this->pdo, [
            'organization_id' => null, 'fiscal_year' => 2566,
            'snapshot_date' => '2023-09-30', 'allocated_received' => 777,
        ]);
        $this->seedTracking(2566, 1000.0, 0.0, 200.0, 0.0, 0.0);

        $summary = (new DashboardService())->summary(2566);

        $this->assertSame('tracking', $summary['data_source']);
        $this->assertSame(200.0, $summary['disbursed']);
    }
}
