<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 123 and its rollback pair. The SQL is not
 * executed here; these tests pin the intent: one unique code per province,
 * each branch code built on its office's and the rollback restoring the old ones.
 */
final class ProvincialOfficeRecodeMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const FORWARD = '123_recode_provincial_offices.sql';
    private const ROLLBACK = '123_rollback_recode_provincial_offices.sql';

    public function test123GivesEveryProvinceItsOwnEnglishCode(): void
    {
        preg_match_all("/WHEN '(\d{2})' THEN '([A-Z]{3})'/", $this->statements(self::FORWARD), $pairs);
        $map = array_combine($pairs[1], $pairs[2]);

        $this->assertCount(77, $map);
        $this->assertCount(77, array_unique($map), 'organizations.code is UNIQUE');
        $this->assertSame('NBI', $map['12']);
    }

    public function test123RecodesEachBranchUnderItsOfficeCode(): void
    {
        preg_match_all("/WHEN '(\d{2})' THEN '([A-Z]{3})'/", $this->statements(self::FORWARD), $pairs);
        $provinces = array_combine($pairs[1], $pairs[2]);
        $branches = $this->branchCodes(self::FORWARD, "/WHEN 'JP-(\d{4})' THEN '(OPS-JP-[A-Z]{3}-[A-Z]+)'/");

        $this->assertCount(5, $branches);
        $this->assertCount(5, array_unique($branches));
        foreach ($branches as $district => $code) {
            $this->assertStringStartsWith('OPS-JP-' . $provinces[substr((string) $district, 0, 2)] . '-', $code);
        }
    }

    public function test123RewritesOnlyOfficeCodesAndRemovesNothing(): void
    {
        $sql = $this->statements(self::FORWARD);

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertStringContainsString("org_type = 'division'", $sql);
        $this->assertStringContainsString("code REGEXP '^JP-[0-9]{2}$'", $sql, 'branches are recoded by their own statement');
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|INSERT|REPLACE|TRUNCATE|DROP)\b/i', $sql);
    }

    public function testRollbackRebuildsTheOldCodeAndReconcilesTheLedger(): void
    {
        $sql = $this->statements(self::ROLLBACK);

        $this->assertStringContainsString("code = CONCAT('JP-', province_code)", $sql);
        $this->assertStringContainsString(
            "org_type = IF(org_type = 'division', 'province', org_type)",
            $sql,
            'a unit moved to another level after 123 keeps that level'
        );
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''" . self::FORWARD . "''",
            $sql
        );
    }

    public function testRollbackRestoresEveryBranchCode(): void
    {
        $forward = $this->branchCodes(self::FORWARD, "/WHEN 'JP-(\d{4})' THEN '(OPS-JP-[A-Z]{3}-[A-Z]+)'/");
        preg_match_all("/WHEN '(OPS-JP-[A-Z]{3}-[A-Z]+)' THEN 'JP-(\d{4})'/", $this->statements(self::ROLLBACK), $pairs);

        $this->assertCount(5, $forward);
        $this->assertSame($forward, array_combine($pairs[2], $pairs[1]));
    }

    public function testManifestLists123After122(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $pos122 = strpos($manifest, "122_abbreviate_provincial_offices.sql\n");
        $pos123 = strpos($manifest, self::FORWARD . "\n");
        self::assertNotFalse($pos122);
        self::assertNotFalse($pos123);
        self::assertGreaterThan($pos122, $pos123);
    }

    /** @return array<int,string> district geocode => new branch code */
    private function branchCodes(string $file, string $pattern): array
    {
        preg_match_all($pattern, $this->statements($file), $pairs);

        return array_combine($pairs[1], $pairs[2]);
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . $file));

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
