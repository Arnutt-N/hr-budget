<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 124 and its rollback pair. The SQL is not
 * executed here; these tests pin the intent: one abbreviation per central unit,
 * a value already typed in the target database is never overwritten and the
 * rollback clears only what matches.
 */
final class CentralUnitAbbreviationMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const FORWARD = '124_abbreviate_central_units.sql';
    private const ROLLBACK = '124_rollback_abbreviate_central_units.sql';

    public function test124GivesEachCentralUnitItsOwnAbbreviation(): void
    {
        $map = $this->unitMap(self::FORWARD);

        $this->assertCount(17, $map);
        $this->assertCount(17, array_unique($map));
        $this->assertSame('ยผ.', $map['OPS-STRAT']);
        $this->assertSame('กค.', $map['OPS-FIN']);
    }

    public function test124OnlyFillsEmptyValuesAndRemovesNothing(): void
    {
        $sql = $this->statements(self::FORWARD);
        preg_match('/WHERE code IN \(([^)]*)\)/', $sql, $where);
        preg_match_all("/'(OPS-[A-Z]+)'/", $where[1] ?? '', $listed);

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertStringContainsString("COALESCE(abbreviation, '') = ''", $sql);
        $this->assertEqualsCanonicalizing(array_keys($this->unitMap(self::FORWARD)), $listed[1]);
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|INSERT|REPLACE|TRUNCATE|DROP)\b/i', $sql);
    }

    public function testRollbackClearsOnlyMatchingValuesAndReconcilesTheLedger(): void
    {
        $sql = $this->statements(self::ROLLBACK);

        $this->assertSame($this->unitMap(self::FORWARD), $this->unitMap(self::ROLLBACK));
        $this->assertStringContainsString('abbreviation = CASE code', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''" . self::FORWARD . "''",
            $sql
        );
    }

    public function testManifestLists124After123(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos123 = strpos($manifest, "123_recode_provincial_offices.sql\n");
        $pos124 = strpos($manifest, self::FORWARD . "\n");
        self::assertNotFalse($pos123);
        self::assertNotFalse($pos124);
        self::assertGreaterThan($pos123, $pos124);
    }

    /** @return array<string,string> unit code => abbreviation */
    private function unitMap(string $file): array
    {
        preg_match_all("/WHEN '(OPS-[A-Z]+)' THEN '([^']+)'/u", $this->statements($file), $pairs);

        return array_combine($pairs[1], $pairs[2]);
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $path = self::MIGRATIONS . $file;
        $sql = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : '';

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
