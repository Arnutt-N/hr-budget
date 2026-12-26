<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migration 133 and its rollback pair. The SQL is not executed
 * here; the tests pin the intent: one new สำนัก/กอง beside the unit it was renamed from,
 * which keeps its own name and history.
 */
final class InternationalLearningCenterMigrationTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const FORWARD = '133_seed_international_learning_center.sql';
    private const ROLLBACK = '133_rollback_seed_international_learning_center.sql';

    public function testAddsTheUnitOnceUnderTheOfficeOfThePermanentSecretary(): void
    {
        $sql = $this->statements(self::FORWARD);

        $this->assertStringContainsString('SET NAMES utf8mb4;', $sql);
        $this->assertStringContainsString("'division', p.id, 2, 'central'", $sql);
        $this->assertStringContainsString("p.code = 'MOJ-OPS'", $sql);
        $this->assertStringContainsString("NOT EXISTS (SELECT 1 FROM organizations WHERE code = 'OPS-ILC')", $sql);
    }

    public function testLeavesThePredecessorAlone(): void
    {
        $sql = $this->statements(self::FORWARD);

        $this->assertStringNotContainsString('OPS-VOC', $sql);
        $this->assertDoesNotMatchRegularExpression('/\b(UPDATE|DELETE|REPLACE|DROP)\b/i', $sql);
    }

    public function testRollbackStopsWhileAnyTableRefersToTheUnitAndReconcilesTheLedger(): void
    {
        $sql = $this->statements(self::ROLLBACK);

        $guard = strpos($sql, 'IF(@used > 0');
        $delete = strpos($sql, 'DELETE FROM organizations');
        $this->assertIsInt($guard);
        $this->assertIsInt($delete);
        $this->assertLessThan($delete, $guard);
        $this->assertStringContainsString("REFERENCED_TABLE_NAME = 'organizations'", $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''" . self::FORWARD . "''",
            $sql
        );
    }

    public function testManifestLists133After132(): void
    {
        $manifest = file(self::MIGRATIONS . 'migrations.manifest', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $entries = array_map('trim', $manifest);

        $before = array_search('132_capital_line_items.sql', $entries, true);
        $this->assertIsInt($before);
        $this->assertSame(self::FORWARD, $entries[$before + 1] ?? null);
    }

    /** The SQL without its comment lines. */
    private function statements(string $file): string
    {
        $lines = file(self::MIGRATIONS . $file) ?: [];

        return implode('', array_filter($lines, static fn (string $line): bool => !str_starts_with(ltrim($line), '--')));
    }
}
