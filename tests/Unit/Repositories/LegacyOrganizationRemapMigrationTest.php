<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migrations 125 and 126 and their rollback pairs (#237).
 * The SQL is not executed here; these tests pin the intent: units are matched by
 * code, every change is logged so the rollback restores the exact old value, the
 * disbursement tables stay untouched and only the reviewed line items get a unit.
 */
final class LegacyOrganizationRemapMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const REMAP = '125_remap_legacy_organizations.sql';
    private const REMAP_ROLLBACK = '125_rollback_remap_legacy_organizations.sql';
    private const ASSIGN = '126_assign_line_item_divisions.sql';
    private const ASSIGN_ROLLBACK = '126_rollback_assign_line_item_divisions.sql';

    private const REMAPPED_COLUMNS = [
        'budget_line_items.ministry_id',
        'budget_line_items.department_id',
        'budget_line_items.division_id',
        'budget_line_items.section_id',
        'budget_requests.org_id',
        'folders.organization_id',
        'source_of_truth_mappings.organization_id',
    ];

    private const LINE_ITEMS_BY_UNIT = [
        'MOJ-EXT-LAW' => [308, 319],
        'OPS-ACT' => [327],
        'OPS-AUDIT' => [253],
        'OPS-CENTRAL' => [265, 267, 269, 270, 307],
        'OPS-CONS' => [315],
        'OPS-FIN' => [252, 255, 256, 257, 258, 259, 260, 264, 268, 271, 292, 293, 294, 298, 299, 300],
        'OPS-HR' => [249, 266],
        'OPS-HRD' => [286, 287, 288, 325],
        'OPS-ICT' => [278, 279, 326],
        'OPS-INNO' => [320, 323],
        'OPS-INTL' => [304, 305, 306],
        'OPS-LAW' => [321],
        'OPS-PROV' => [310, 313, 314, 322, 324],
        'OPS-PSDG' => [283, 284, 285],
        'OPS-STRAT' => [250, 251, 254, 261, 262, 263, 280, 281, 282, 309],
    ];

    public function test125MapsTheFourLegacyCodesToTheActiveUnits(): void
    {
        preg_match_all("/WHEN '([^']+)' THEN '([^']+)'/", $this->statements(self::REMAP), $pairs);

        $this->assertSame([
            'MN-2044' => 'MOJ',
            'DP-0869' => 'MOJ-OPS',
            'DV-5bc1' => 'OPS-HR',
            'SC-ff2b' => 'OPS-HR-PERSONNEL',
        ], array_combine($pairs[1], $pairs[2]));
    }

    public function test125LogsAndUpdatesTheSameColumns(): void
    {
        $sql = $this->statements(self::REMAP);

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertSame(self::REMAPPED_COLUMNS, $this->updatedColumns($sql));
        preg_match_all("/SELECT '(\w+)'(?: AS table_name)?, '(\w+)'/", $sql, $logged);
        $this->assertSame(
            self::REMAPPED_COLUMNS,
            array_map(static fn (string $t, string $c): string => "{$t}.{$c}", $logged[1], $logged[2])
        );
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|TRUNCATE|DROP|REPLACE)\b/i', $sql);
    }

    public function testDisbursementTablesAreNeverTouched(): void
    {
        foreach ([self::REMAP, self::REMAP_ROLLBACK, self::ASSIGN, self::ASSIGN_ROLLBACK] as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/budget_trackings|disbursement_sessions/',
                $this->statements($file),
                $file
            );
        }
    }

    public function test125RollbackRestoresEveryLoggedColumn(): void
    {
        $sql = $this->statements(self::REMAP_ROLLBACK);

        $this->assertSame(self::REMAPPED_COLUMNS, $this->updatedColumns($sql));
        $this->assertSame(7, substr_count($sql, '= log.old_org_id'));
        $this->assertReconcilesLedger(self::REMAP, $sql);
    }

    public function test126AssignsExactlyTheReviewedLineItems(): void
    {
        preg_match_all(
            "/SELECT (\d+)(?: AS id)?, .*'([A-Z]+(?:-[A-Z]+)+)'/",
            $this->statements(self::ASSIGN),
            $rows,
            PREG_SET_ORDER
        );
        $byUnit = [];
        foreach ($rows as [, $id, $code]) {
            $byUnit[$code][] = (int) $id;
        }
        ksort($byUnit);

        $this->assertCount(59, $rows);
        $this->assertSame(self::LINE_ITEMS_BY_UNIT, $byUnit);
    }

    public function test126SkipsRowsThatDifferFromTheReviewedOnes(): void
    {
        $sql = $this->statements(self::ASSIGN);

        $this->assertStringContainsString('item.fiscal_year = 2569', $sql);
        $this->assertStringContainsString('item.division_id IS NULL', $sql);
        foreach (['activity_id', 'expense_type_id', 'expense_group_id', 'expense_item_id'] as $column) {
            $this->assertStringContainsString("item.{$column} <=> reviewed.{$column}", $sql);
        }
        foreach ([
            'allocated_pba', 'allocated_received', 'transfer_in', 'transfer_out',
            'disbursed', 'po_commitment', 'remaining',
        ] as $amount) {
            $this->assertStringContainsString("COALESCE(item.{$amount}, 0) = 0", $sql);
        }
        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|TRUNCATE|DROP|REPLACE)\b/i', $sql);
    }

    public function test126RollbackRestoresTheLoggedValues(): void
    {
        $sql = $this->statements(self::ASSIGN_ROLLBACK);

        $this->assertSame(
            ['budget_line_items.department_id', 'budget_line_items.division_id'],
            $this->updatedColumns($sql)
        );
        $this->assertStringContainsString('DELETE FROM organization_remap_log WHERE migration = 126', $sql);
        $this->assertReconcilesLedger(self::ASSIGN, $sql);
    }

    public function testManifestLists125And126After124(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));

        $this->assertStringContainsString(
            "124_abbreviate_central_units.sql\n" . self::REMAP . "\n" . self::ASSIGN . "\n",
            $manifest
        );
        $this->assertStringNotContainsString('rollback', $manifest);
    }

    /** @return list<string> "table.column" per UPDATE, checked against its log filter */
    private function updatedColumns(string $sql): array
    {
        preg_match_all(
            "/UPDATE (\w+) target\s+JOIN organization_remap_log log\s+ON log\.migration = \d+\s+"
            . "AND log\.table_name = '(\w+)'\s+AND log\.column_name = '(\w+)'\s+AND log\.row_id = target\.id\s+"
            . 'SET target\.(\w+) = log\.\w+\s+WHERE target\.(\w+) (?:<=>|=) log\.\w+;/',
            $sql,
            $updates,
            PREG_SET_ORDER
        );
        $columns = [];
        foreach ($updates as [, $table, $loggedTable, $loggedColumn, $setColumn, $whereColumn]) {
            $this->assertSame([$table, $loggedColumn, $loggedColumn], [$loggedTable, $setColumn, $whereColumn]);
            $columns[] = "{$table}.{$setColumn}";
        }
        $this->assertSame(preg_match_all('/^UPDATE /m', $sql), count($columns));

        return $columns;
    }

    private function assertReconcilesLedger(string $forward, string $sql): void
    {
        $this->assertStringContainsString("DELETE FROM schema_migrations WHERE filename = ''{$forward}''", $sql);
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $path = self::MIGRATIONS . $file;
        $sql = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : '';

        return (string) preg_replace('/^\s*--.*$/m', '', $sql);
    }
}
