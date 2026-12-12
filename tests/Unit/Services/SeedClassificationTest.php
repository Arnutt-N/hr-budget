<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/seed_classify_lib.php';

/**
 * PR-02 / R02 seed classification over synthetic rows only.
 */
final class SeedClassificationTest extends TestCase
{
    public function test_real_origin_row_is_real(): void
    {
        $result = seedClassifyRow(['id' => '1', 'name' => 'งบประมาณรายจ่ายประจำปี', 'origin' => 'production']);
        $this->assertSame('real', $result['class']);
        $this->assertSame('real_origin', $result['reason']);
    }

    public function test_demo_marker_row_is_test(): void
    {
        $result = seedClassifyRow(['id' => '2', 'name' => 'Demo organization']);
        $this->assertSame('test', $result['class']);
        $this->assertSame('test_marker:demo', $result['reason']);
    }

    public function test_mock_marker_row_is_test(): void
    {
        $result = seedClassifyRow(['id' => '3', 'description' => 'mock data row']);
        $this->assertSame('test', $result['class']);
    }

    public function test_e2e_marker_row_is_test(): void
    {
        $result = seedClassifyRow(['id' => '4', 'name' => 'E2E user']);
        $this->assertSame('test', $result['class']);
    }

    public function test_thai_test_marker_row_is_test(): void
    {
        $result = seedClassifyRow(['id' => '5', 'name' => 'หน่วยงานทดสอบ']);
        $this->assertSame('test', $result['class']);
    }

    public function test_test_origin_row_is_test(): void
    {
        $result = seedClassifyRow(['id' => '6', 'name' => 'Sample row', 'source' => 'fixture']);
        $this->assertSame('test', $result['class']);
        $this->assertSame('test_origin', $result['reason']);
    }

    public function test_dev_only_email_domain_is_test(): void
    {
        $result = seedClassifyRow(['id' => '7', 'email' => 'tester@hr.local']);
        $this->assertSame('test', $result['class']);
        $this->assertSame('test_email_domain', $result['reason']);
    }

    public function test_zero_amount_alone_is_not_test_evidence(): void
    {
        // PRD R02: ห้ามตัดรายการเพราะยอดเป็นศูนย์ — zero stays pending
        // without origin evidence, and real with a real origin.
        $noOrigin = seedClassifyRow(['id' => '8', 'name' => 'งบรายจ่ายอื่น', 'amount' => '0.00']);
        $this->assertSame('pending', $noOrigin['class']);

        $realOrigin = seedClassifyRow(['id' => '9', 'name' => 'งบรายจ่ายอื่น', 'amount' => '0', 'origin' => 'live']);
        $this->assertSame('real', $realOrigin['class']);
    }

    public function test_unknown_origin_is_pending(): void
    {
        $result = seedClassifyRow(['id' => '10', 'name' => 'รายการไม่ทราบที่มา']);
        $this->assertSame('pending', $result['class']);
        $this->assertSame('unknown_origin', $result['reason']);
    }

    public function test_unrecognized_origin_is_pending(): void
    {
        $result = seedClassifyRow(['id' => '11', 'name' => 'รายการหนึ่ง', 'origin' => 'legacy-import']);
        $this->assertSame('pending', $result['class']);
        $this->assertSame('unrecognized_origin', $result['reason']);
    }

    public function test_conflicting_evidence_is_pending(): void
    {
        $result = seedClassifyRow(['id' => '12', 'name' => 'Demo row', 'origin' => 'production']);
        $this->assertSame('pending', $result['class']);
        $this->assertSame('conflicting_evidence', $result['reason']);
    }

    public function test_explicit_classification_wins(): void
    {
        $result = seedClassifyRow(['id' => '13', 'name' => 'Demo row', 'classification' => 'real']);
        $this->assertSame('real', $result['class']);
        $this->assertSame('explicit_classification', $result['reason']);
    }

    public function test_marker_inside_word_does_not_fire(): void
    {
        $result = seedClassifyRow(['id' => '14', 'name' => 'Latest contest winner', 'origin' => 'production']);
        $this->assertSame('real', $result['class']);
    }

    public function test_registry_counts_and_reversible_ids(): void
    {
        $registry = seedBuildRegistry([
            'organizations' => [
                ['id' => '1', 'name' => 'สป.ยธ.', 'origin' => 'production'],
                ['id' => '2', 'name' => 'Demo org'],
                ['id' => '3', 'name' => 'รายการไม่ทราบที่มา'],
            ],
            'users' => [
                ['id' => '41', 'email' => 'tester@hr.local'],
                ['id' => '42', 'name' => 'ผู้ใช้จริง', 'source' => 'official'],
            ],
        ]);

        $this->assertSame(['real' => 2, 'test' => 2, 'pending' => 1], $registry['total']);
        $this->assertSame([1], $registry['tables']['organizations']['ids']['real']);
        $this->assertSame([2], $registry['tables']['organizations']['ids']['test']);
        $this->assertSame([3], $registry['tables']['organizations']['ids']['pending']);
        $this->assertSame([41], $registry['tables']['users']['ids']['test']);
        $this->assertSame([42], $registry['tables']['users']['ids']['real']);
    }

    public function test_registry_skips_frozen_tables(): void
    {
        $registry = seedBuildRegistry([
            'budgets' => [
                ['id' => '1', 'name' => 'Demo budget'],
            ],
            'budget_allocations' => [
                ['id' => '2', 'origin' => 'production'],
            ],
            'budget_records' => [
                ['id' => '3', 'name' => 'Demo record'],
            ],
            'organizations' => [
                ['id' => '4', 'origin' => 'live'],
            ],
        ]);

        $this->assertSame(['budgets', 'budget_allocations', 'budget_records'], $registry['skipped_frozen']);
        $this->assertArrayNotHasKey('budgets', $registry['tables']);
        $this->assertArrayNotHasKey('budget_allocations', $registry['tables']);
        $this->assertArrayNotHasKey('budget_records', $registry['tables']);
        $this->assertSame(['real' => 1, 'test' => 0, 'pending' => 0], $registry['total']);
    }

    public function test_rows_from_synthetic_sql_dump(): void
    {
        $sql = <<<'SQL'
CREATE TABLE `organizations` (
  `id` int NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `origin` varchar(50) DEFAULT NULL
) ENGINE=InnoDB;
INSERT INTO `organizations` VALUES (1,'สป.ยธ.','production'),(2,'Demo org',NULL),(3,'รายการไม่ทราบที่มา',NULL);
SQL;

        $rows = seedRowsFromSql($sql);
        $registry = seedBuildRegistry($rows);

        $this->assertSame(['real' => 1, 'test' => 1, 'pending' => 1], $registry['total']);
        $this->assertSame([1], $registry['tables']['organizations']['ids']['real']);
        $this->assertSame([2], $registry['tables']['organizations']['ids']['test']);
        $this->assertSame([3], $registry['tables']['organizations']['ids']['pending']);
    }

    public function test_ledger_helper_reports_missing_112_and_113(): void
    {
        $manifest = [
            '110_create_budget_quarterly_plans.sql',
            '112_drop_kpi_triggers_and_perf_indexes.sql',
            '113_soft_delete_active_uniques.sql',
        ];
        $applied = ['110_create_budget_quarterly_plans.sql'];

        $missing = seedMigrationLedgerMissing($manifest, $applied);

        $this->assertSame(
            [
                '112_drop_kpi_triggers_and_perf_indexes.sql',
                '113_soft_delete_active_uniques.sql',
            ],
            $missing
        );
    }

    public function test_ledger_helper_skips_manifest_comments_and_blanks(): void
    {
        $manifest = [
            '# One forward migration per line, in apply order.',
            '',
            '112_drop_kpi_triggers_and_perf_indexes.sql',
        ];

        $this->assertSame([], seedMigrationLedgerMissing($manifest, $manifest));
        $this->assertSame(
            ['112_drop_kpi_triggers_and_perf_indexes.sql'],
            seedMigrationLedgerMissing($manifest, [])
        );
    }

    public function test_ledger_helper_reports_empty_when_all_applied(): void
    {
        $manifest = [
            '112_drop_kpi_triggers_and_perf_indexes.sql',
            '113_soft_delete_active_uniques.sql',
        ];

        $this->assertSame([], seedMigrationLedgerMissing($manifest, $manifest));
    }
}
