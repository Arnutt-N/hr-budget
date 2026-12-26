<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migrations 127 and 128 and their rollback pairs (#237).
 * 125 and 126 skip a target unit that is closed. 127 and 128 must finish exactly
 * the same mapping without that condition, and must never open or close a unit.
 */
final class LegacyOrganizationClosedTargetsMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const REMAP = '127_remap_legacy_organizations_closed_targets.sql';
    private const REMAP_ROLLBACK = '127_rollback_remap_legacy_organizations_closed_targets.sql';
    private const ASSIGN = '128_assign_line_item_divisions_closed_targets.sql';
    private const ASSIGN_ROLLBACK = '128_rollback_assign_line_item_divisions_closed_targets.sql';

    /** new file => the file whose work it finishes */
    private const FINISHES = [
        self::REMAP => '125_remap_legacy_organizations.sql',
        self::REMAP_ROLLBACK => '125_rollback_remap_legacy_organizations.sql',
        self::ASSIGN => '126_assign_line_item_divisions.sql',
        self::ASSIGN_ROLLBACK => '126_rollback_assign_line_item_divisions.sql',
    ];

    public function testEachFileIsItsPredecessorWithoutTheOpenTargetCondition(): void
    {
        foreach (self::FINISHES as $file => $predecessor) {
            $expected = $this->statements($predecessor);
            $expected = str_replace($predecessor, $file, $expected);
            $expected = str_replace(
                [str_replace('_rollback_', '_', $predecessor), '125', '126'],
                [str_replace('_rollback_', '_', $file), '127', '128'],
                $expected
            );
            $expected = (string) preg_replace('/\s+AND (?:active|unit)\.is_active = 1/', '', $expected);
            $expected = (string) preg_replace(
                '/ON active\.is_active = 1\s+AND active\.code/',
                'ON active.code',
                $expected
            );

            $this->assertSame($this->collapse($expected), $this->collapse($this->statements($file)), $file);
        }
    }

    public function testOnlyTheLegacyUnitHasToBeClosed(): void
    {
        $this->assertSame(1, substr_count($this->statements(self::REMAP), 'is_active'));
        $this->assertStringContainsString('legacy.is_active = 0', $this->statements(self::REMAP));
        $this->assertStringNotContainsString('is_active', $this->statements(self::ASSIGN));
    }

    public function testNoUnitIsOpenedOrClosedAndDisbursementsStayUntouched(): void
    {
        foreach (array_keys(self::FINISHES) as $file) {
            $sql = $this->statements($file);

            $this->assertNotSame('', trim($sql), $file);
            $this->assertDoesNotMatchRegularExpression(
                '/(UPDATE|INTO|FROM) (budget_trackings|disbursement_sessions)|UPDATE organizations/',
                $sql,
                $file
            );
        }
    }

    public function testManifestLists127And128After126(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $this->assertStringContainsString(
            "126_assign_line_item_divisions.sql\n" . self::REMAP . "\n" . self::ASSIGN . "\n",
            $manifest
        );
    }

    private function collapse(string $sql): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $sql));
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $path = self::MIGRATIONS . $file;
        $sql = is_file($path) ? (string) file_get_contents($path) : '';

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
