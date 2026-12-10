<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for the decision-gated migration 111 and its rollback
 * pair. The SQL is never executed here; these tests pin the option-A gate
 * (the forward file must stay out of migrations.manifest), the idempotent
 * 11-row seed with its ownership ledger, and the rollback's ledger-only
 * delete.
 */
final class MojDepartmentsMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    /** The 11 rows 111 adds; MOJ-OPS already exists from 068. */
    private const SEEDED_CODES = [
        'MOJ-DOP', 'MOJ-RLPD', 'MOJ-LED', 'MOJ-DJOP', 'MOJ-DOC', 'MOJ-DSI',
        'MOJ-CIFS', 'MOJ-OJA', 'MOJ-ONCB', 'MOJ-THAC', 'MOJ-TIJ',
    ];

    public function test111SeedsTheElevenNewDepartmentsIdempotently(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '111_seed_moj_12_departments.sql');

        foreach (self::SEEDED_CODES as $code) {
            $this->assertStringContainsString("'{$code}'", $sql);
        }
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_111_moj_seed', $sql);
        $this->assertSame(
            11,
            substr_count($sql, 'AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = '),
            'every department needs its own NOT EXISTS guard'
        );
        $this->assertSame(
            11,
            substr_count($sql, 'INSERT INTO migration_111_moj_seed'),
            'every seeded row must be recorded in the ownership ledger'
        );
        $this->assertStringContainsString('IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL)', $sql);
        $this->assertStringContainsString("WHERE o.code = 'MOJ'", $sql);
        $this->assertStringContainsString('START TRANSACTION;', $sql);
        $this->assertStringContainsString('COMMIT;', $sql);
        // MOJ-OPS is skipped by NOT EXISTS and must not be inserted or ledgered.
        $this->assertStringNotContainsString("SELECT 'MOJ-OPS'", $sql);
    }

    public function test111StaysUnregisteredWhileOptionAIsActive(): void
    {
        $manifest = (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest');

        $this->assertStringNotContainsString('111_seed_moj_12_departments.sql', $manifest);
    }

    public function testRollbackDeletesOnlyLedgeredSeededDepartments(): void
    {
        // Normalize line endings: git's autocrlf converts these SQL files to
        // CRLF on Windows checkouts, which must not change what the assert sees.
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '111_rollback_seed_moj_12_departments.sql'));

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_111_moj_seed', $sql);
        $this->assertStringContainsString(
            'DELETE o FROM organizations o' . "\n" . 'JOIN migration_111_moj_seed seed ON seed.organization_id = o.id',
            $sql
        );
        $this->assertStringContainsString('WHERE o.code = seed.code', $sql);
        foreach (self::SEEDED_CODES as $code) {
            $this->assertStringContainsString("'{$code}'", $sql);
        }
        // Pre-existing 068 rows are outside the ledger and outside the code list.
        $this->assertStringNotContainsString("'MOJ-OPS'", $sql);
        $this->assertStringNotContainsString("'MOJ-EXT-LAW'", $sql);
        $this->assertStringNotContainsString('DELETE FROM organizations', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS migration_111_moj_seed;', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''111_seed_moj_12_departments.sql''",
            $sql
        );
        $dropPos = strpos($sql, 'DROP TABLE IF EXISTS migration_111_moj_seed;');
        $reconcilePos = strpos($sql, "DELETE FROM schema_migrations WHERE filename = ''111_seed_moj_12_departments.sql''");
        self::assertNotFalse($dropPos);
        self::assertNotFalse($reconcilePos);
        $this->assertGreaterThan($dropPos, $reconcilePos, 'ledger reconciliation must come after the seed table drop');
    }
}
