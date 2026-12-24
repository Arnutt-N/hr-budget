<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 120 and its rollback pair. The SQL is not
 * executed here; these tests pin the intent: only the two department-level
 * organizations are reclassified, สำนักงานรัฐมนตรี leaves the divisions table
 * and no other table is rewritten.
 */
final class OrganizationTypeMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    public function test120ReclassifiesOnlyTheTwoOrganizations(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '120_reclassify_ministry_level_organizations.sql'));

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertSame(2, substr_count($sql, 'UPDATE organizations'), 'only two organizations are reclassified');
        $this->assertStringContainsString("WHERE o.code = 'OPS-MIN'", $sql);
        $this->assertStringContainsString("SET o.org_type = 'department'", $sql);
        $this->assertStringContainsString("WHERE code = 'MOJ-EXT-LAW'", $sql);
        $this->assertSame(1, substr_count($sql, 'DELETE FROM divisions'));
        $this->assertStringContainsString("DELETE FROM divisions WHERE code = 'OPS-MIN'", $sql);
        $this->assertStringNotContainsString('budget_line_items', $sql, 'line items are remapped in a separate migration');
    }

    public function testRollbackRestoresTheHierarchyAndDivisionsRow(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '120_rollback_reclassify_ministry_level_organizations.sql'));

        $this->assertStringContainsString("SET o.org_type = 'division'", $sql);
        $this->assertStringContainsString("WHERE code = 'MOJ-EXT-LAW'", $sql);
        $this->assertStringContainsString("SET org_type = 'office'", $sql);
        $this->assertStringContainsString("VALUES ('OPS-MIN', 'สำนักงานรัฐมนตรี', 'central', 1, 9)", $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''120_reclassify_ministry_level_organizations.sql''",
            $sql
        );
    }

    public function testManifestLists120After119(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos119 = strpos($manifest, "119_fill_division_short_names.sql\n");
        $pos120 = strpos($manifest, "120_reclassify_ministry_level_organizations.sql\n");
        self::assertNotFalse($pos119);
        self::assertNotFalse($pos120);
        self::assertGreaterThan($pos119, $pos120);
        $this->assertStringNotContainsString('rollback', $manifest);
    }
}
