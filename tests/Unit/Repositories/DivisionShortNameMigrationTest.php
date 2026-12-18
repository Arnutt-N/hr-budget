<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 119 and its rollback pair. The SQL is not
 * executed here; these tests pin the scope: only the two evidenced
 * abbreviations, only where short_name is still NULL, in the manifest, and a
 * rollback that clears only the values 119 set.
 */
final class DivisionShortNameMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    public function test119FillsOnlyEvidencedShortNamesAndNeverOverwrites(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '119_fill_division_short_names.sql'));

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertSame(2, substr_count($sql, 'UPDATE divisions'), 'only two divisions are evidenced');
        $this->assertStringContainsString("SET short_name = 'ปสจ.'\n WHERE code = 'OPS-PROV'\n   AND short_name IS NULL", $sql);
        $this->assertStringContainsString("SET short_name = 'ศปท.'\n WHERE code = 'OPS-ACT'\n   AND short_name IS NULL", $sql);
        $this->assertStringNotContainsString('budget_line_items', preg_replace('/^--.*$/m', '', $sql), 'no division_id guessing');
        $this->assertStringNotContainsString('DELETE FROM divisions', $sql);
    }

    public function testRollbackClearsOnlyTheValues119SetAndReconcilesLedger(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '119_rollback_fill_division_short_names.sql'));

        $this->assertStringContainsString("SET short_name = NULL\n WHERE code = 'OPS-PROV'\n   AND short_name = 'ปสจ.'", $sql);
        $this->assertStringContainsString("SET short_name = NULL\n WHERE code = 'OPS-ACT'\n   AND short_name = 'ศปท.'", $sql);
        $this->assertStringNotContainsString('DELETE FROM divisions', $sql);
        $this->assertStringNotContainsString('short_name = NULL;', $sql, 'never clear a short_name the owner set');
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''119_fill_division_short_names.sql''",
            $sql
        );
    }

    public function testManifestLists119After118(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos118 = strpos($manifest, "118_sync_divisions_from_organizations.sql\n");
        $pos119 = strpos($manifest, "119_fill_division_short_names.sql\n");
        self::assertNotFalse($pos118);
        self::assertNotFalse($pos119);
        self::assertGreaterThan($pos118, $pos119);
        self::assertStringNotContainsString('rollback', $manifest);
    }
}
