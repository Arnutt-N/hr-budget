<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Core\Database;
use App\Repositories\BudgetSnapshotRepository;
use PHPUnit\Framework\TestCase;

/**
 * Snapshot reads must take MAX(snapshot_date) per grain, never SUM across
 * snapshot_date (PRP-1 §2). Money columns are REAL here so SQLite and MySQL
 * agree on floats in the assertions.
 */
final class BudgetSnapshotRepositoryTest extends TestCase
{
    private \PDO $pdo;
    private BudgetSnapshotRepository $repo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE organizations (id INTEGER PRIMARY KEY, is_active INTEGER DEFAULT 1);
             INSERT INTO organizations (id) VALUES (1), (2), (3), (10);"
        );
        $this->pdo->exec(
            "CREATE TABLE budget_monthly_snapshots (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                holder_organization_id INTEGER, transfer_channel TEXT, act_returned REAL DEFAULT 0,
                allocation_id INTEGER,
                organization_id INTEGER,
                fiscal_year INTEGER NOT NULL,
                snapshot_scope TEXT NOT NULL DEFAULT 'org_total',
                snapshot_date TEXT NOT NULL,
                fiscal_month INTEGER,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER, expense_item_id INTEGER, line_name TEXT, line_group TEXT,
                import_batch_id TEXT, updated_at TEXT,
                allocated_pba REAL DEFAULT 0,
                allocated_received REAL DEFAULT 0,
                transfer REAL DEFAULT 0,
                disbursed REAL DEFAULT 0,
                pending REAL DEFAULT 0,
                po_commitment REAL DEFAULT 0,
                remaining REAL DEFAULT 0,
                grain_key TEXT NOT NULL UNIQUE
            )"
        );
        $this->repo = new BudgetSnapshotRepository();
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    /** @param array<string,mixed> $overrides */
    private function seed(array $overrides): void
    {
        $row = array_merge([
            'allocation_id' => null,
            'organization_id' => 1,
            'fiscal_year' => 2568,
            'snapshot_scope' => 'org_total',
            'snapshot_date' => '2025-09-30',
            'fiscal_month' => null,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'import_batch_id' => null, 'updated_at' => null,
            'allocated_pba' => 0, 'allocated_received' => 0, 'transfer' => 0,
            'disbursed' => 0, 'pending' => 0, 'po_commitment' => 0, 'remaining' => 0,
        ], $overrides);
        $row['grain_key'] = BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'],
            (string) $row['snapshot_scope'],
            $row['organization_id'] === null ? null : (int) $row['organization_id'],
            (string) $row['snapshot_date'],
            $row['allocation_id'] === null ? null : (int) $row['allocation_id'],
            $row['plan_id'] === null ? null : (int) $row['plan_id'],
            $row['project_id'] === null ? null : (int) $row['project_id'],
            $row['activity_id'] === null ? null : (int) $row['activity_id'],
            $row['expense_type_id'] === null ? null : (int) $row['expense_type_id'],
            $row['expense_item_id'] === null ? null : (int) $row['expense_item_id'],
        );

        $columns = implode(', ', array_keys($row));
        $placeholders = implode(', ', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO budget_monthly_snapshots ({$columns}) VALUES ({$placeholders})")
            ->execute(array_values($row));
    }

    public function test_latest_org_summary_uses_each_orgs_last_date_only(): void
    {
        // Org 1: October 100, then September 900 (must be 900, not 1000).
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2024-10-31', 'disbursed' => 100]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 900]);
        // Org 2: single row, included.
        $this->seed(['organization_id' => 2, 'snapshot_date' => '2025-09-30', 'disbursed' => 50]);

        $summary = $this->repo->latestOrgSummary(2568, null);

        $this->assertSame(950.0, $summary['disbursed']);
        $this->assertSame('2025-09-30', $summary['as_of_date']);
    }

    public function test_available_years_and_dates_exclude_snapshots_of_inactive_orgs(): void
    {
        $this->pdo->exec('INSERT INTO organizations (id, is_active) VALUES (99, 0)');
        $this->seed(['organization_id' => 1, 'fiscal_year' => 2568, 'snapshot_date' => '2025-09-30', 'disbursed' => 100]);
        $this->seed(['organization_id' => 99, 'fiscal_year' => 2568, 'snapshot_date' => '2025-06-30', 'disbursed' => 999]);
        $this->seed(['organization_id' => 99, 'fiscal_year' => 2567, 'snapshot_date' => '2024-09-30', 'disbursed' => 999]);

        $this->assertSame([2568], $this->repo->availableFiscalYears(null));
        $this->assertSame(['2025-09-30'], $this->repo->availableDates(2568, null));
        $this->assertSame([], $this->repo->availableDates(2567, null));
    }

    public function test_latest_org_summary_as_of_bound_excludes_later_rows(): void
    {
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-01-31', 'disbursed' => 10]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 90]);

        $summary = $this->repo->latestOrgSummary(2568, null, '2025-01-31');

        $this->assertSame(10.0, $summary['disbursed']);
        $this->assertSame('2025-01-31', $summary['as_of_date']);
    }

    public function test_latest_org_summary_qualifies_the_org_scope_column(): void
    {
        // The joined subquery also carries organization_id; an unqualified
        // fragment is ambiguous in MySQL when orgIds is a non-empty list.
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 10]);
        $this->seed(['organization_id' => 2, 'snapshot_date' => '2025-09-30', 'disbursed' => 900]);

        $summary = $this->repo->latestOrgSummary(2568, [1]);

        $this->assertSame(10.0, $summary['disbursed']);
    }

    public function test_empty_org_ids_deny_all(): void
    {
        $this->seed(['organization_id' => 1, 'disbursed' => 900]);

        $summary = $this->repo->latestOrgSummary(2568, []);

        $this->assertSame(0.0, $summary['disbursed']);
        $this->assertNull($summary['as_of_date']);
        $this->assertFalse($this->repo->hasSnapshots(2568, []));
        $this->assertSame([], $this->repo->availableDates(2568, []));
    }

    public function test_monthly_org_series_buckets_by_month_and_carries_orgs_forward(): void
    {
        // Org 1 twice in October: the later date wins.
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2024-10-10', 'disbursed' => 20]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2024-10-31', 'disbursed' => 100]);
        $this->seed(['organization_id' => 2, 'snapshot_date' => '2024-10-31', 'disbursed' => 5]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2024-11-30', 'disbursed' => 150]);

        $series = $this->repo->monthlyOrgSeries(2568, null);

        $this->assertSame(105.0, $series[10]['disbursed']);
        // Org 2 has no November row, so its last known YTD (5) is carried
        // forward: 150 + 5. Dropping it would make November's delta negative
        // against October's two-org base and break SUM(deltas) == YTD.
        $this->assertSame(155.0, $series[11]['disbursed']);
        $this->assertSame('2024-10-31', $series[10]['as_of_date']);
        $this->assertSame('2024-11-30', $series[11]['as_of_date']);
    }

    public function test_latest_date_ignores_unusable_legacy_rows(): void
    {
        // as_of_date must agree with what the readers can see: a later legacy
        // row would otherwise report a date newer than the summary's own.
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 100]);
        $this->seed(['organization_id' => null, 'snapshot_date' => '2025-12-31', 'disbursed' => 999]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-12-31', 'plan_id' => 5, 'disbursed' => 999]);

        $this->assertSame('2025-09-30', $this->repo->latestDate(2568, null));
    }

    public function test_latest_activity_breakdown_one_row_per_grain_and_scopes(): void
    {
        $this->seed(['snapshot_scope' => 'activity_item', 'activity_id' => 7, 'expense_item_id' => 3,
            'organization_id' => 1, 'snapshot_date' => '2025-01-31', 'disbursed' => 40]);
        $this->seed(['snapshot_scope' => 'activity_item', 'activity_id' => 7, 'expense_item_id' => 3,
            'organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 80]);
        // A different org is filtered out by the scope fragment.
        $this->seed(['snapshot_scope' => 'activity_item', 'activity_id' => 7, 'expense_item_id' => 3,
            'organization_id' => 2, 'snapshot_date' => '2025-09-30', 'disbursed' => 999]);

        $filter = ['sql' => 'organization_id IN (?)', 'params' => [1]];
        $rows = $this->repo->latestActivityBreakdown(2568, null, $filter);

        $this->assertCount(1, $rows);
        $this->assertSame(80.0, $rows[0]['disbursed']);
        $this->assertSame('2025-09-30', $rows[0]['as_of_date']);
    }

    public function test_summary_and_series_ignore_dimension_bearing_org_total_rows(): void
    {
        // A malformed org_total row that carries a plan_id shares the org's
        // latest date; summed alongside the real row it inflates the headline.
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'disbursed' => 100]);
        $this->seed(['organization_id' => 1, 'snapshot_date' => '2025-09-30', 'plan_id' => 15, 'disbursed' => 999]);

        $summary = $this->repo->latestOrgSummary(2568, null);
        $this->assertSame(100.0, $summary['disbursed']);

        $series = $this->repo->monthlyOrgSeries(2568, null);
        $this->assertSame(100.0, $series[9]['disbursed']);
    }

    public function test_upsert_batch_inserts_then_updates_one_row(): void
    {
        $row = [
            'fiscal_year' => 2568,
            'snapshot_scope' => 'org_total',
            'organization_id' => 1,
            'fiscal_month' => 10,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'snapshot_date' => '2024-10-31',
            'allocated_pba' => '0.00', 'allocated_received' => '100.00', 'transfer' => '0.00',
            'disbursed' => '10.00', 'pending' => '0.00', 'po_commitment' => '0.00', 'remaining' => '90.00',
            'grain_key' => BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2024-10-31'),
        ];

        $first = $this->repo->upsertBatch([$row], 'batch-1');
        $this->assertSame(['inserted' => 1, 'updated' => 0], $first);

        $row['disbursed'] = '55.00';
        $second = $this->repo->upsertBatch([$row], 'batch-2');
        $this->assertSame(['inserted' => 0, 'updated' => 1], $second);

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn();
        $this->assertSame(1, $count);
        $this->assertEquals(55.0, (float) $this->pdo->query('SELECT disbursed FROM budget_monthly_snapshots')->fetchColumn());
    }

    public function test_upsert_batch_counts_duplicate_grain_key_once(): void
    {
        // Same grain_key twice in one batch: first row inserts, second updates.
        // M7: the in-batch key must be recorded after the first insert.
        $row = [
            'fiscal_year' => 2568,
            'snapshot_scope' => 'org_total',
            'organization_id' => 1,
            'fiscal_month' => 10,
            'plan_id' => null, 'project_id' => null, 'activity_id' => null,
            'expense_type_id' => null, 'expense_item_id' => null,
            'snapshot_date' => '2024-10-31',
            'allocated_pba' => '0.00', 'allocated_received' => '100.00', 'transfer' => '0.00',
            'disbursed' => '10.00', 'pending' => '0.00', 'po_commitment' => '0.00', 'remaining' => '90.00',
            'grain_key' => BudgetSnapshotRepository::grainKey(2568, 'org_total', 1, '2024-10-31'),
        ];
        $dupe = $row;
        $dupe['disbursed'] = '55.00';

        $counts = $this->repo->upsertBatch([$row, $dupe], 'batch-1');

        $this->assertSame(['inserted' => 1, 'updated' => 1], $counts);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM budget_monthly_snapshots')->fetchColumn());
    }
}
