<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Repositories\BudgetSnapshotRepository;

/**
 * budget_monthly_snapshots fixture for the aggregate-reader tests: the
 * migration 103 column set (constraints dropped) plus a row-insert helper.
 *
 * The aggregate readers consult this table on every call, so even a
 * tracking-only test needs the table to exist or hasSnapshots() fails with
 * "no such table".
 */
trait BudgetSnapshotFixture
{
    private function createBudgetMonthlySnapshotsTable(\PDO $pdo): void
    {
        $pdo->exec(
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
    }

    /** @param array<string,mixed> $overrides */
    private function seedSnapshot(\PDO $pdo, array $overrides): void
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
        $row['grain_key'] = BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'],
            (string) $row['snapshot_scope'],
            $row['organization_id'] === null ? null : (int) $row['organization_id'],
            (string) $row['snapshot_date'],
            null,
            $row['plan_id'],
            $row['project_id'],
            $row['activity_id'],
            $row['expense_type_id'],
            $row['expense_item_id'],
            $row['holder_organization_id'] ?? null,
            $row['transfer_channel'] ?? null,
            $row['line_name'] ?? null,
        );
        $cols = implode(', ', array_keys($row));
        $ph = implode(', ', array_fill(0, count($row), '?'));
        $pdo->prepare("INSERT INTO budget_monthly_snapshots ({$cols}) VALUES ({$ph})")
            ->execute(array_values($row));
    }

    /**
     * One org's 12 cumulative close-of-period rows for a fiscal year, \
     * disbursed running 10, 20, ... 120 (Oct → Sep).
     */
    private function seedSnapshotYear(\PDO $pdo, int $fiscalYear = 2568, int $organizationId = 1): void
    {
        $dates = [
            '2024-10-31', '2024-11-30', '2024-12-31', '2025-01-31',
            '2025-02-28', '2025-03-31', '2025-04-30', '2025-05-31',
            '2025-06-30', '2025-07-31', '2025-08-31', '2025-09-30',
        ];
        foreach ($dates as $index => $date) {
            $this->seedSnapshot($pdo, [
                'organization_id' => $organizationId,
                'fiscal_year' => $fiscalYear,
                'snapshot_date' => $date,
                'fiscal_month' => (int) substr($date, 5, 2),
                'allocated_pba' => 900,
                'allocated_received' => 1000,
                'disbursed' => ($index + 1) * 10,
            ]);
        }
    }
}
