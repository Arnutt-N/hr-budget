<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Core\Database;
use App\Repositories\QuarterlyPlanRepository;
use PHPUnit\Framework\TestCase;

/**
 * H8: budget_trackings.allocated/transfer default NULL, so
 * SUM(allocated + transfer) drops any row with a NULL side. Each side must be
 * COALESCE'd to 0 inside the SUM.
 */
final class QuarterlyPlanRepositoryTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            'CREATE TABLE organizations (id INTEGER PRIMARY KEY, is_active INTEGER DEFAULT 1);' .
            'INSERT INTO organizations (id) VALUES (1)'
        );
        $this->pdo->exec(
            'CREATE TABLE budget_trackings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                organization_id INTEGER,
                record_month INTEGER,
                allocated REAL, transfer REAL, disbursed REAL DEFAULT 0
             )'
        );
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function testTrackingMonthlyTotalsTreatsNullSidesAsZero(): void
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, allocated, transfer, disbursed)
             VALUES (2568, 1, 10, ?, ?, 5)'
        );
        $insert->execute([100, null]);   // 100 + 0
        $insert->execute([null, 50]);    // 0 + 50
        $insert->execute([null, null]);  // 0 + 0

        $rows = (new QuarterlyPlanRepository())->trackingMonthlyTotals(2568, null);

        self::assertCount(1, $rows);
        self::assertSame(10, (int) $rows[0]['month']);
        self::assertEquals(150.0, (float) $rows[0]['budget']);
        self::assertEquals(15.0, (float) $rows[0]['disbursed']);
    }

    public function testTrackingMonthlyTotalsExcludesInactiveOrgRowsButKeepsNullOrgRows(): void
    {
        $this->pdo->exec('INSERT INTO organizations (id, is_active) VALUES (99, 0)');
        $insert = $this->pdo->prepare(
            'INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, allocated, transfer, disbursed)
             VALUES (2568, ?, 10, ?, 0, ?)'
        );
        $insert->execute([1, 100, 5]);
        $insert->execute([99, 900, 900]);
        $insert->execute([null, 50, 20]);

        $rows = (new QuarterlyPlanRepository())->trackingMonthlyTotals(2568, null);

        self::assertCount(1, $rows);
        self::assertEquals(150.0, (float) $rows[0]['budget']);
        self::assertEquals(25.0, (float) $rows[0]['disbursed']);
    }
}
