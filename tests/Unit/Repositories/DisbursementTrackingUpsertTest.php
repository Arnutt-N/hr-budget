<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Core\Database;
use App\Repositories\DisbursementRecordRepository;
use PHPUnit\Framework\TestCase;

/**
 * upsertTracking() must be a true upsert keyed on (disbursement_record_id,
 * expense_item_id) — concurrent writers used to race the old
 * SELECT-then-INSERT.
 */
final class DisbursementTrackingUpsertTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE budget_trackings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                disbursement_record_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER, expense_group_id INTEGER,
                expense_item_id INTEGER, fiscal_year INTEGER, record_month INTEGER,
                organization_id INTEGER,
                allocated TEXT DEFAULT '0', transfer TEXT DEFAULT '0',
                disbursed TEXT DEFAULT '0', pending TEXT DEFAULT '0', po TEXT DEFAULT '0',
                UNIQUE (disbursement_record_id, expense_item_id)
            )"
        );
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'disbursement_record_id' => 3,
            'activity_id' => 31,
            'expense_type_id' => 1,
            'expense_group_id' => 2,
            'expense_item_id' => 10,
            'fiscal_year' => 2569,
            'record_month' => 10,
            'organization_id' => 5,
            'allocated' => '100.00',
            'transfer' => '0.00',
            'disbursed' => '10.00',
            'pending' => '0.00',
            'po' => '0.00',
        ], $overrides);
    }

    public function test_insert_then_update_keeps_one_row(): void
    {
        $repo = new DisbursementRecordRepository();
        $repo->upsertTracking($this->row());
        $repo->upsertTracking($this->row(['allocated' => '250.00', 'disbursed' => '99.00']));

        $rows = $this->pdo->query('SELECT * FROM budget_trackings')->fetchAll(\PDO::FETCH_ASSOC);
        $this->assertCount(1, $rows);
        $this->assertEquals(250.0, (float) $rows[0]['allocated']);
        $this->assertEquals(99.0, (float) $rows[0]['disbursed']);
        // Identity columns stay from the first insert.
        $this->assertSame(31, (int) $rows[0]['activity_id']);
    }

    public function test_distinct_items_get_separate_rows(): void
    {
        $repo = new DisbursementRecordRepository();
        $repo->upsertTracking($this->row());
        $repo->upsertTracking($this->row(['expense_item_id' => 11]));

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM budget_trackings')->fetchColumn();
        $this->assertSame(2, $count);
    }
}