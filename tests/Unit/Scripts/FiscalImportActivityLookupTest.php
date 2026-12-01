<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_preflight.php';

final class FiscalImportActivityLookupTest extends TestCase
{
    private const ACTIVITY = '16002690001800000';

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE plans (
                id INTEGER PRIMARY KEY,
                activity_code TEXT,
                name_th TEXT,
                fiscal_year INTEGER,
                is_active INTEGER DEFAULT 1,
                deleted_at TEXT
            )'
        );
    }

    public function test_same_code_in_another_fiscal_year_is_not_treated_as_existing(): void
    {
        $this->insert(self::ACTIVITY, 'กิจกรรมหลัก', 2569);

        $found = findExistingActivities($this->pdo, [self::ACTIVITY], 2570);

        $this->assertSame([], $found);
    }

    public function test_same_year_returns_name_and_conflict_can_be_detected(): void
    {
        $this->insert(self::ACTIVITY, 'กิจกรรมหลัก', 2569);

        $found = findExistingActivities($this->pdo, [self::ACTIVITY], 2569);

        $this->assertArrayHasKey(self::ACTIVITY, $found);
        $this->assertSame('กิจกรรมหลัก', $found[self::ACTIVITY]['name_th']);
        $this->assertSame('ACTIVITY_CONFLICT', fiscalActivityDecision('กิจกรรมอื่น', $found[self::ACTIVITY]));
        $this->assertSame('skip', fiscalActivityDecision('กิจกรรมหลัก', $found[self::ACTIVITY]));
    }

    public function test_inactive_or_deleted_activity_is_not_treated_as_existing(): void
    {
        $this->insert(self::ACTIVITY, 'กิจกรรมหลัก', 2569, 0, null);
        $this->insert(self::ACTIVITY, 'ถูกลบ', 2569, 1, '2569-01-01');

        $found = findExistingActivities($this->pdo, [self::ACTIVITY], 2569);

        $this->assertSame([], $found);
    }

    private function insert(
        string $code,
        string $name,
        int $year,
        int $isActive = 1,
        ?string $deletedAt = null
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO plans (activity_code, name_th, fiscal_year, is_active, deleted_at) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$code, $name, $year, $isActive, $deletedAt]);
    }
}
