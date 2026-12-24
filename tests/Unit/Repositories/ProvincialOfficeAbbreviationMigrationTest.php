<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 122 and its rollback pair. The SQL is not
 * executed here; these tests pin the intent: one abbreviation per province,
 * nothing typed on screen is overwritten and the rollback clears only what the
 * forward run wrote.
 */
final class ProvincialOfficeAbbreviationMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const FORWARD = '122_abbreviate_provincial_offices.sql';
    private const ROLLBACK = '122_rollback_abbreviate_provincial_offices.sql';

    public function test122GivesEachProvinceOfficeItsOwnAbbreviation(): void
    {
        $map = $this->provinceMap(self::FORWARD);

        $this->assertCount(76, $map, 'every province outside กรุงเทพมหานคร');
        $this->assertCount(76, array_unique($map));
        $this->assertArrayNotHasKey('10', $map);
        $this->assertSame('ชม', $map['50']);
        // The owner's choice for these two, not what the source sheet prints.
        $this->assertSame('สก', $map['27'], 'สระแก้ว');
        $this->assertSame('สน', $map['47'], 'สกลนคร');
    }

    public function test122OnlyFillsEmptyValuesAndRemovesNothing(): void
    {
        $sql = $this->statements(self::FORWARD);

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertStringContainsString("COALESCE(abbreviation, '') = ''", $sql);
        $this->assertStringContainsString("COALESCE(branch.abbreviation, '') = ''", $sql);
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|INSERT|REPLACE|TRUNCATE|DROP)\b/i', $sql);
    }

    public function testRollbackClearsOnlyWhat122WroteAndReconcilesTheLedger(): void
    {
        $sql = $this->statements(self::ROLLBACK);

        $this->assertSame($this->provinceMap(self::FORWARD), $this->provinceMap(self::ROLLBACK));
        $this->assertStringContainsString("abbreviation = CONCAT('สยจ.', CASE province_code", $sql);
        $this->assertStringContainsString('branch.abbreviation = CONCAT(office.abbreviation', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''" . self::FORWARD . "''",
            $sql
        );
    }

    public function testManifestLists122After121(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos121 = strpos($manifest, "121_flatten_provincial_offices.sql\n");
        $pos122 = strpos($manifest, self::FORWARD . "\n");
        self::assertNotFalse($pos121);
        self::assertNotFalse($pos122);
        self::assertGreaterThan($pos121, $pos122);
    }

    /** @return array<string,string> province code => abbreviation */
    private function provinceMap(string $file): array
    {
        preg_match_all("/WHEN '(\d{2})' THEN '([^']+)'/u", $this->statements($file), $pairs);

        return array_combine($pairs[1], $pairs[2]);
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . $file));

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
