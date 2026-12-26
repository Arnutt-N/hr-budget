<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\BudgetSnapshotService;
use App\Services\AccessScopeResolver;
use PHPUnit\Framework\TestCase;

/**
 * The invariant under test: SUM(monthly deltas) === latest YTD disbursed, and
 * a negative adjustment stays negative instead of being clipped.
 */
final class BudgetSnapshotServiceTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE budget_monthly_snapshots (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                holder_organization_id INTEGER, transfer_channel TEXT, act_returned REAL DEFAULT 0,
                allocation_id INTEGER, organization_id INTEGER,
                fiscal_year INTEGER NOT NULL,
                snapshot_scope TEXT NOT NULL DEFAULT 'org_total',
                snapshot_date TEXT NOT NULL, fiscal_month INTEGER,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER, expense_item_id INTEGER, line_name TEXT, line_group TEXT,
                import_batch_id TEXT, updated_at TEXT,
                allocated_pba REAL DEFAULT 0, allocated_received REAL DEFAULT 0,
                transfer REAL DEFAULT 0, disbursed REAL DEFAULT 0, pending REAL DEFAULT 0,
                po_commitment REAL DEFAULT 0, remaining REAL DEFAULT 0,
                grain_key TEXT NOT NULL UNIQUE
            )"
        );
        // Import validation checks the org exists before the FK would fire.
        $this->pdo->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, is_active INTEGER DEFAULT 1)');
        $this->pdo->exec('INSERT INTO organizations (id) VALUES (1), (2)');
        // PR-03 batch manifest (migration 114 shape).
        $this->pdo->exec(
            "CREATE TABLE budget_snapshot_batches (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                import_batch_id TEXT NOT NULL,
                grain_key TEXT NOT NULL,
                imported_json TEXT NOT NULL,
                prior_json TEXT,
                created_at TEXT
            )"
        );
        // Dimension tables probed by reconcile() (migration 103 FKs).
        foreach (['plans', 'projects', 'activities', 'expense_types', 'expense_items'] as $dimensionTable) {
            $this->pdo->exec("CREATE TABLE {$dimensionTable} (id INTEGER PRIMARY KEY)");
        }
        $this->pdo->exec('INSERT INTO plans (id) VALUES (1)');
        $this->pdo->exec('INSERT INTO projects (id) VALUES (1)');
        $this->pdo->exec('INSERT INTO activities (id) VALUES (1)');
        $this->pdo->exec('INSERT INTO expense_types (id) VALUES (1)');
        $this->pdo->exec('INSERT INTO expense_items (id) VALUES (1)');
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    /** @param array<string,mixed> $overrides */
    private function seed(array $overrides): void
    {
        $row = array_merge([
            'allocation_id' => null, 'organization_id' => 1, 'fiscal_year' => 2568,
            'snapshot_scope' => 'org_total', 'snapshot_date' => '2025-09-30',
            'fiscal_month' => null, 'plan_id' => null, 'project_id' => null,
            'activity_id' => null, 'expense_type_id' => null, 'expense_item_id' => null,
            'import_batch_id' => null, 'updated_at' => null,
            'allocated_pba' => 0, 'allocated_received' => 0, 'transfer' => 0,
            'disbursed' => 0, 'pending' => 0, 'po_commitment' => 0, 'remaining' => 0,
        ], $overrides);
        $row['grain_key'] = \App\Repositories\BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'],
            (string) $row['snapshot_scope'],
            $row['organization_id'] === null ? null : (int) $row['organization_id'],
            (string) $row['snapshot_date'],
            null,
            $row['plan_id'], $row['project_id'], $row['activity_id'],
            $row['expense_type_id'], $row['expense_item_id'],
        );
        $cols = implode(', ', array_keys($row));
        $ph = implode(', ', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO budget_monthly_snapshots ({$cols}) VALUES ({$ph})")
            ->execute(array_values($row));
    }

    private function service(): BudgetSnapshotService
    {
        return new BudgetSnapshotService();
    }

    public function test_monthly_deltas_sum_to_latest_ytd_disbursed(): void
    {
        $this->seed(['snapshot_date' => '2024-10-31', 'disbursed' => 100]);
        $this->seed(['snapshot_date' => '2024-11-30', 'disbursed' => 130]);
        $this->seed(['snapshot_date' => '2024-12-31', 'disbursed' => 200]);
        $this->seed(['snapshot_date' => '2025-09-30', 'disbursed' => 900]);

        $series = $this->service()->monthlySeries(2568, null);

        $this->assertSame(900.0, array_sum($series['deltas']));
        $this->assertSame(100.0, $series['deltas'][0]);   // Oct
        $this->assertSame(30.0, $series['deltas'][1]);    // Nov
        $this->assertSame(70.0, $series['deltas'][2]);    // Dec
        $this->assertSame(700.0, $series['deltas'][11]);  // Sep delta after a gap
        $this->assertFalse($series['has_negative_adjustment']);
    }

    public function test_negative_delta_is_kept_and_flagged(): void
    {
        $this->seed(['snapshot_date' => '2024-10-31', 'disbursed' => 100]);
        $this->seed(['snapshot_date' => '2024-11-30', 'disbursed' => 80]);

        $series = $this->service()->monthlySeries(2568, null);

        $this->assertSame(-20.0, $series['deltas'][1]);
        $this->assertTrue($series['has_negative_adjustment']);
    }

    public function test_quarterly_deltas_are_quarter_end_differences(): void
    {
        // Quarter-ends: Dec 100, Mar 400, Jun 700, Sep 1000.
        $this->seed(['snapshot_date' => '2024-12-31', 'disbursed' => 100]);
        $this->seed(['snapshot_date' => '2025-03-31', 'disbursed' => 400]);
        $this->seed(['snapshot_date' => '2025-06-30', 'disbursed' => 700]);
        $this->seed(['snapshot_date' => '2025-09-30', 'disbursed' => 1000]);

        $series = $this->service()->monthlySeries(2568, null);

        $this->assertSame(100.0, $series['quarterly'][0]['disbursed']);
        $this->assertSame(300.0, $series['quarterly'][1]['disbursed']);
        $this->assertSame(300.0, $series['quarterly'][2]['disbursed']);
        $this->assertSame(300.0, $series['quarterly'][3]['disbursed']);
    }

    public function test_import_accepts_tolerance_and_rejects_beyond_it(): void
    {
        $ok = $this->service()->import([[
            'fiscal_year' => 2568, 'snapshot_scope' => 'org_total', 'organization_id' => 1,
            'snapshot_date' => '2024-10-31', 'fiscal_month' => 10,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '0', 'allocated_received' => '100.00', 'transfer' => '0',
            'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
            'remaining' => '80.04', // 0.04 off — within tolerance
            'net_budget' => '100.00',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2024-10-31'),
        ]]);

        $this->assertSame(1, $ok['valid_count']);
        $this->assertSame([], $ok['errors']);

        $bad = $this->service()->import([[
            'fiscal_year' => 2568, 'snapshot_scope' => 'org_total', 'organization_id' => 1,
            'snapshot_date' => '2024-10-31', 'allocated_received' => '100.00', 'transfer' => '0',
            'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
            'remaining' => '79.94', 'net_budget' => '100.00',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2024-10-31'),
        ]]);

        $this->assertSame(0, $bad['valid_count']);
        $this->assertNotEmpty($bad['errors']);
        $this->assertSame('remaining', $bad['errors'][0]['field']);
        $this->assertStringContainsString('คงเหลือ', $bad['errors'][0]['message']);
    }

    public function test_import_reconciles_a_real_signed_reference_row(): void
    {
        // งวด ก.ย. 68, กองบริหารทรัพยากรบุคคล (PRP-1 §6 acceptance figures):
        // a negative transfer and a negative remaining must reconcile, not be
        // rejected, or the import of the source document can never succeed.
        $result = $this->service()->import([[
            'organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '246684200.00', 'allocated_received' => '246684200.00',
            'transfer' => '-2905649.94', 'disbursed' => '247771011.08',
            'pending' => '0', 'po_commitment' => '0',
            'remaining' => '-3992461.02', 'net_budget' => '243778550.06',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2025-09-30'),
        ]], true);

        $this->assertSame(1, $result['valid_count']);
        $this->assertSame([], $result['errors']);
    }

    public function test_quarterly_deltas_use_the_latest_available_quarter_end(): void
    {
        // Real 2568 data has no March or June snapshot: the closest earlier
        // rows are February and May. Quarters must attribute the movement to
        // the quarter it happened in (previous AVAILABLE period, same rule as
        // the monthly deltas), never collapse Q2/Q3 to zero and dump everything
        // into Q4.
        $this->seed(['snapshot_date' => '2024-10-31', 'disbursed' => 100]);
        $this->seed(['snapshot_date' => '2024-12-23', 'disbursed' => 200]);
        $this->seed(['snapshot_date' => '2025-02-24', 'disbursed' => 300]);
        $this->seed(['snapshot_date' => '2025-05-30', 'disbursed' => 500]);
        $this->seed(['snapshot_date' => '2025-09-30', 'disbursed' => 900]);

        $series = $this->service()->monthlySeries(2568, null);
        $quarters = array_column($series['quarterly'], 'disbursed');

        $this->assertSame([200.0, 100.0, 200.0, 400.0], $quarters);
        $this->assertSame(900.0, array_sum($quarters));
        $this->assertSame(900.0, array_sum($series['deltas']));
    }

    public function test_import_rejects_an_unknown_organization_before_writing(): void
    {
        // MySQL enforces fk_bms_org, so an unknown org id used to surface as a
        // raw constraint error (HTTP 500) instead of a field-level validation
        // failure. The reconciliation now checks existence first.
        $result = $this->service()->import([[
            'organization_id' => 999, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '0', 'allocated_received' => '100.00', 'transfer' => '0',
            'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
            'remaining' => '80.00', 'net_budget' => '100.00',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 999, '2025-09-30'),
        ]], false);

        $this->assertSame(0, $result['valid_count']);
        $this->assertSame(0, $result['inserted']);
        $this->assertSame('organization_id', $result['errors'][0]['field']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_import_rejects_rows_outside_the_callers_org_scope(): void
    {
        // A grantee whose disbursement.record scope is org 1 only must not be
        // able to write org 2's figures. null scope = unrestricted (admin/all).
        $row = fn (int $org): array => [
            'organization_id' => $org, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '0', 'allocated_received' => '100.00', 'transfer' => '0',
            'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
            'remaining' => '80.00', 'net_budget' => '100.00',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', $org, '2025-09-30'),
        ];

        // A batch with any out-of-scope row is rejected whole (all-or-nothing):
        // nothing is written and the offending row is named.
        $scoped = $this->service()->import([$row(1), $row(2)], false, [1]);
        $this->assertSame(1, $scoped['valid_count']);
        $this->assertSame('organization_id', $scoped['errors'][0]['field']);
        $this->assertSame(0, $scoped['inserted']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());

        // A batch entirely inside the scope writes normally.
        $ok = $this->service()->import([$row(1)], false, [1]);
        $this->assertSame(1, $ok['valid_count']);
        $this->assertSame(1, $ok['inserted']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots WHERE organization_id = 1')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots WHERE organization_id = 2')->fetchColumn());

        // null scope = unrestricted: both rows validate.
        $open = $this->service()->import([$row(1), $row(2)], true, null);
        $this->assertSame(2, $open['valid_count']);
    }

    public function test_dry_run_writes_nothing_and_real_run_reports_counts(): void
    {
        $row = [
            'fiscal_year' => 2568, 'snapshot_scope' => 'org_total', 'organization_id' => 1,
            'snapshot_date' => '2024-10-31', 'fiscal_month' => 10,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '0', 'allocated_received' => '100.00', 'transfer' => '0',
            'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
            'remaining' => '80.00', 'net_budget' => '100.00',
            'grain_key' => \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2024-10-31'),
        ];

        $dry = $this->service()->import([$row], true);
        $this->assertSame(1, $dry['inserted']);
        $this->assertSame(0, $dry['updated']);
        $this->assertFalse($dry['unchanged']);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());

        $real = $this->service()->import([$row], false);
        $this->assertSame(1, $real['inserted']);
        $this->assertSame(0, $real['updated']);
        $this->assertFalse($real['dry_run']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_import_rejects_unknown_dimension_ids_before_writing(): void
    {
        // Migration 103 dimension FKs: an unknown plan/project/activity/
        // expense_type/expense_item id must read as a field error, not a 500.
        foreach (['plan_id', 'project_id', 'activity_id', 'expense_type_id', 'expense_item_id'] as $field) {
            $row = [
                'organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_scope' => 'activity_item',
                'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
                'plan_id' => null, 'project_id' => null, 'activity_id' => null,
                'expense_type_id' => null, 'expense_item_id' => null,
                'allocated_pba' => '0', 'allocated_received' => '100.00', 'transfer' => '0',
                'disbursed' => '20.00', 'pending' => '0', 'po_commitment' => '0',
                'remaining' => '80.00', 'net_budget' => '100.00',
            ];
            $row[$field] = 999;
            $row['grain_key'] = \App\Repositories\BudgetSnapshotRepository::grainKey(
                2568, 'activity_item', 1, '2025-09-30', null,
                $row['plan_id'], $row['project_id'], $row['activity_id'],
                $row['expense_type_id'], $row['expense_item_id']
            );

            $result = $this->service()->import([$row], false);

            $this->assertSame(0, $result['valid_count'], $field);
            $this->assertContains($field, array_column($result['errors'], 'field'), $field);
            $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn(), $field);
        }
    }

    public function test_summary_reports_tracking_when_no_snapshots(): void
    {
        $summary = $this->service()->summary(2568, null);

        $this->assertSame('tracking', $summary['data_source']);
        $this->assertNull($summary['as_of_date']);
        $this->assertSame(0.0, $summary['total_budget']);
    }

    public function test_summary_returns_snapshot_source_and_totals(): void
    {
        $this->seed(['snapshot_date' => '2025-09-30', 'allocated_received' => 100,
            'transfer' => 20, 'disbursed' => 30, 'pending' => 10, 'po_commitment' => 5]);

        $summary = $this->service()->summary(2568, null);

        $this->assertSame('snapshot', $summary['data_source']);
        $this->assertSame(120.0, $summary['total_budget']);
        $this->assertSame(45.0, $summary['total_used']);
        $this->assertSame(75.0, $summary['remaining']);
        $this->assertSame('2025-09-30', $summary['as_of_date']);
        $this->assertSame(100.0, $summary['allocated']);
    }

    // --- PR-03 (R03) batch integrity ---

    /** @param array<string,mixed> $overrides @return array<string,mixed> */
    private function importRow(array $overrides = []): array
    {
        $row = array_merge([
            'organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'allocated_pba' => '1000.00', 'allocated_received' => '1000.00', 'transfer' => '0.00',
            'disbursed' => '100.00', 'pending' => '0.00', 'po_commitment' => '0.00',
            'remaining' => '900.00', 'net_budget' => '1000.00',
        ], $overrides);
        $row['grain_key'] = \App\Repositories\BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'], (string) $row['snapshot_scope'],
            (int) $row['organization_id'], (string) $row['snapshot_date']
        );

        return $row;
    }

    public function test_same_file_reimport_is_noop_and_hash_is_stable(): void
    {
        $rows = [$this->importRow(), $this->importRow(['snapshot_date' => '2024-10-31', 'fiscal_month' => 10, 'disbursed' => '10.00', 'remaining' => '990.00'])];

        $first = $this->service()->import($rows, false);
        $this->assertSame(2, $first['inserted']);
        $this->assertFalse($first['unchanged']);
        $this->assertSame(64, strlen($first['content_hash']));

        $again = $this->service()->import($rows, false);
        $this->assertTrue($again['unchanged']);
        $this->assertSame(0, $again['inserted']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame($first['content_hash'], $again['content_hash']);
        $this->assertSame($first['content_hash'], $again['batch_id']);
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_dry_run_of_imported_file_is_unchanged_and_writes_nothing(): void
    {
        $rows = [$this->importRow()];
        $real = $this->service()->import($rows, false);
        $this->assertSame(1, $real['inserted']);

        $dry = $this->service()->import($rows, true);

        $this->assertTrue($dry['unchanged']);
        $this->assertSame(0, $dry['inserted']);
        $this->assertSame(0, $dry['updated']);
        $this->assertSame([], $dry['diff']['new']);
        $this->assertSame([], $dry['diff']['changed']);
        $this->assertCount(1, $dry['diff']['unchanged']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_snapshot_batches')->fetchColumn());
    }

    public function test_dry_run_diff_counts_match_the_real_write(): void
    {
        $base = [
            $this->importRow(),
            $this->importRow(['snapshot_date' => '2024-10-31', 'fiscal_month' => 10]),
        ];
        $this->assertSame(2, $this->service()->import($base, false)['inserted']);

        $candidate = [
            $this->importRow(), // unchanged existing row
            $this->importRow([
                'snapshot_date' => '2024-10-31', 'fiscal_month' => 10,
                'disbursed' => '101.00', 'remaining' => '899.00',
            ]),
            $this->importRow(['organization_id' => 2]), // new row
        ];

        $dry = $this->service()->import($candidate, true);
        $this->assertFalse($dry['unchanged']);
        $this->assertSame(1, $dry['inserted']);
        $this->assertSame(1, $dry['updated']);
        $this->assertCount(1, $dry['diff']['new']);
        $this->assertCount(1, $dry['diff']['changed']);
        $this->assertCount(1, $dry['diff']['unchanged']);
        $this->assertSame(
            ['from' => '100.00', 'to' => '101.00'],
            $dry['diff']['changed'][0]['changes']['disbursed']
        );
        // Dry run must not write anything.
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
        $this->assertEquals(100.0, (float) $this->pdo->query(
            "SELECT disbursed FROM budget_monthly_snapshots WHERE organization_id = 1 AND snapshot_date = '2024-10-31'"
        )->fetchColumn());

        $real = $this->service()->import($candidate, false);
        $this->assertSame($dry['inserted'], $real['inserted']);
        $this->assertSame($dry['updated'], $real['updated']);
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
        $this->assertEquals(101.0, (float) $this->pdo->query(
            "SELECT disbursed FROM budget_monthly_snapshots WHERE organization_id = 1 AND snapshot_date = '2024-10-31'"
        )->fetchColumn());
    }

    public function test_dry_run_diff_lists_unmatched_rows(): void
    {
        $unknownOrg = $this->importRow(['organization_id' => 999]);
        $unknownOrg['grain_key'] = \App\Repositories\BudgetSnapshotRepository::grainKey(2568, 'org_total', 999, '2025-09-30');

        $dry = $this->service()->import([$this->importRow(), $unknownOrg], true);

        $this->assertSame(1, $dry['valid_count']);
        $this->assertNotEmpty($dry['errors']);
        $this->assertCount(1, $dry['diff']['new']);
        $this->assertCount(1, $dry['diff']['unmatched']);
        $this->assertSame(1, $dry['diff']['unmatched'][0]['index']);
        $this->assertArrayHasKey('organization_id', $dry['diff']['unmatched'][0]['errors']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_changed_file_hashes_differently_and_forces_preview(): void
    {
        $a = BudgetSnapshotService::contentHash([$this->importRow()]);
        $b = BudgetSnapshotService::contentHash([$this->importRow(['disbursed' => '101.00', 'remaining' => '899.00'])]);

        $this->assertNotSame($a, $b);

        $preview = $this->service()->previewBatch([$this->importRow()]);
        $this->assertSame($a, $preview['content_hash']);
        $this->assertFalse($preview['unchanged']);
    }

    public function test_mid_batch_failure_leaves_no_partial_rows(): void
    {
        // Row 1 writes cleanly, row 2 trips a CHECK constraint mid-batch: the
        // whole batch must roll back (single transaction), leaving zero rows.
        // A duplicate grain would NOT prove this — the upsert's ON CONFLICT
        // clause absorbs it as an update instead of failing.
        $this->pdo->exec(
            "CREATE TABLE budget_monthly_snapshots_checked (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                holder_organization_id INTEGER, transfer_channel TEXT, act_returned REAL DEFAULT 0,
                allocation_id INTEGER, organization_id INTEGER,
                fiscal_year INTEGER NOT NULL,
                snapshot_scope TEXT NOT NULL DEFAULT 'org_total',
                snapshot_date TEXT NOT NULL, fiscal_month INTEGER,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER, expense_item_id INTEGER, line_name TEXT, line_group TEXT,
                import_batch_id TEXT, updated_at TEXT,
                allocated_pba REAL DEFAULT 0 CHECK (allocated_pba < 5000),
                allocated_received REAL DEFAULT 0, transfer REAL DEFAULT 0,
                disbursed REAL DEFAULT 0, pending REAL DEFAULT 0,
                po_commitment REAL DEFAULT 0, remaining REAL DEFAULT 0,
                grain_key TEXT NOT NULL UNIQUE
            )"
        );
        $this->pdo->exec('ALTER TABLE budget_monthly_snapshots RENAME TO budget_monthly_snapshots_plain');
        $this->pdo->exec('ALTER TABLE budget_monthly_snapshots_checked RENAME TO budget_monthly_snapshots');

        $rows = [
            $this->importRow(['allocated_pba' => '100.00', 'allocated_received' => '100.00', 'net_budget' => '100.00', 'remaining' => '0.00', 'disbursed' => '100.00']),
            $this->importRow(['organization_id' => 2, 'allocated_pba' => '99999.00']),
        ];

        $threw = false;
        try {
            $this->service()->import($rows, false);
        } catch (\Throwable) {
            $threw = true;
        }

        $this->assertTrue($threw);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_rollback_deletes_inserted_rows_and_restores_updated(): void
    {
        $this->seed([
            'organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_date' => '2025-09-30',
            'allocated_pba' => 1000, 'allocated_received' => 1000, 'disbursed' => 50, 'remaining' => 950,
        ]);

        $rows = [
            $this->importRow(),
            $this->importRow(['organization_id' => 2, 'disbursed' => '10.00', 'remaining' => '990.00']),
        ];
        $result = $this->service()->import($rows, false);
        $this->assertSame(1, $result['inserted']);
        $this->assertSame(1, $result['updated']);

        $rolled = $this->service()->rollbackBatch($result['batch_id']);
        $this->assertSame(1, $rolled['deleted']);
        $this->assertSame(1, $rolled['restored']);
        $this->assertSame(0, $rolled['skipped']);

        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots WHERE organization_id = 2')->fetchColumn());
        $disbursed = (float) $this->pdo->query('SELECT disbursed FROM budget_monthly_snapshots WHERE organization_id = 1')->fetchColumn();
        $this->assertSame(50.0, $disbursed);
    }

    public function test_rollback_keeps_a_row_edited_after_import(): void
    {
        $rows = [$this->importRow(), $this->importRow(['organization_id' => 2])];
        $result = $this->service()->import($rows, false);
        $this->assertSame(2, $result['inserted']);

        $this->pdo->exec("UPDATE budget_monthly_snapshots SET disbursed = 999 WHERE organization_id = 2");

        $rolled = $this->service()->rollbackBatch($result['batch_id']);
        $this->assertSame(1, $rolled['deleted']);
        $this->assertSame(1, $rolled['skipped']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots WHERE organization_id = 1')->fetchColumn());
        $kept = (float) $this->pdo->query('SELECT disbursed FROM budget_monthly_snapshots WHERE organization_id = 2')->fetchColumn();
        $this->assertSame(999.0, $kept);
    }

    /** @test */
    public function inactive_organization_is_excluded_from_summary_and_monthly_series(): void
    {
        Database::insert('budget_monthly_snapshots', [
            'organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'allocated_received' => 1000, 'disbursed' => 400, 'remaining' => 600,
            'grain_key' => '2568|org_total|1|2025-09-30',
        ]);
        Database::insert('budget_monthly_snapshots', [
            'organization_id' => 2, 'fiscal_year' => 2568, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30', 'fiscal_month' => 9,
            'allocated_received' => 2000, 'disbursed' => 800, 'remaining' => 1200,
            'grain_key' => '2568|org_total|2|2025-09-30',
        ]);

        $this->pdo->exec('UPDATE organizations SET is_active = 0 WHERE id = 2');

        $summary = $this->service()->summary(2568, null);
        $this->assertSame(1000.0, $summary['allocated']);
        $this->assertSame(400.0, $summary['disbursed']);

        $series = $this->service()->monthlySeries(2568, null);
        $this->assertSame(400.0, $series['cumulative'][11]);
    }
}
