<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 121 and its rollback pair. The SQL is not
 * executed here; these tests pin the intent: region nodes are closed rather than
 * deleted, every organization keeps its id, budget rows are not rewritten and
 * the rollback can be followed by a forward run.
 */
final class ProvincialOfficeMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    public function test121ClosesTheRegionNodesWithoutDeletingAnything(): void
    {
        $sql = $this->statements('121_flatten_provincial_offices.sql');

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertMatchesRegularExpression(
            "/UPDATE organizations\s+SET is_active = 0,\s+org_type = 'section'\s+WHERE code LIKE 'PROV-RGN-%';/",
            $sql
        );
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|INSERT|REPLACE|TRUNCATE|DROP)\b/i', $sql, 'no row is removed or re-created, so every id stays');
        $this->assertStringNotContainsString('budget_line_items', $sql);
    }

    public function test121MovesOfficesUnderTheOfficeOfThePermanentSecretary(): void
    {
        $sql = $this->statements('121_flatten_provincial_offices.sql');

        $this->assertStringContainsString("ops.code = 'MOJ-OPS'", $sql);
        $this->assertStringContainsString('office.parent_id = ops.id', $sql);
        $this->assertStringContainsString('office.level = ops.level + 1', $sql);
        $this->assertStringContainsString('branch.level = office.level + 1', $sql);
        $this->assertStringContainsString("COALESCE(o.abbreviation, '') = ''", $sql, 'an existing abbreviation is never overwritten');
    }

    public function testRollbackRestoresTheRegionLevelAndReconcilesTheLedger(): void
    {
        $sql = $this->statements('121_rollback_flatten_provincial_offices.sql');

        $this->assertMatchesRegularExpression(
            "/SET is_active = 1,\s+org_type = 'division'\s+WHERE code LIKE 'PROV-RGN-%';/",
            $sql
        );
        foreach (['N', 'NE', 'C', 'E', 'W', 'S'] as $region) {
            $this->assertStringContainsString("THEN 'PROV-RGN-{$region}'", $sql);
        }
        $this->assertStringContainsString('office.parent_id = region_node.id', $sql);
        $this->assertStringContainsString('office.sort_order = MOD(office.sort_order, 100)', $sql);
        $this->assertStringContainsString('branch.level = office.level + 1', $sql);
        $this->assertStringContainsString('SET o.abbreviation = NULL', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''121_flatten_provincial_offices.sql''",
            $sql
        );
        $this->assertStringNotContainsString('budget_line_items', $sql);
    }

    public function testManifestLists121After120(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos120 = strpos($manifest, "120_reclassify_ministry_level_organizations.sql\n");
        $pos121 = strpos($manifest, "121_flatten_provincial_offices.sql\n");
        self::assertNotFalse($pos120);
        self::assertNotFalse($pos121);
        self::assertGreaterThan($pos120, $pos121);
        $this->assertStringNotContainsString('rollback', $manifest);
    }

    /** The SQL without its comment lines, which describe tables the statements leave alone. */
    private function statements(string $file): string
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . $file));

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
