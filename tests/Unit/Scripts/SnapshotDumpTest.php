<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/thai_text_audit_lib.php';

/**
 * database/hr_budget_only.sql is imported by CI, the contract check and the
 * isolated MySQL script with the target database named on the command line.
 * An embedded CREATE DATABASE or USE line would silently override that target
 * and land the import in hr_budget, so the dump must never carry one.
 */
final class SnapshotDumpTest extends TestCase
{
    public function test_snapshot_embeds_no_create_database_or_use(): void
    {
        $path = dirname(__DIR__, 3) . '/database/hr_budget_only.sql';
        $handle = fopen($path, 'rb');
        self::assertIsResource($handle);

        $found = [];
        try {
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^(CREATE DATABASE|USE )/i', $line) === 1) {
                    $found[] = trim($line);
                }
            }
        } finally {
            fclose($handle);
        }

        self::assertSame([], $found, 'database/hr_budget_only.sql must not embed CREATE DATABASE or USE');
    }

    /** Real Thai at volume: whatever the audit flags here would be a false positive or new damage. */
    public function test_no_snapshot_string_is_flagged_by_the_thai_audit(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/hr_budget_only.sql');
        preg_match_all("/'(?:[^'\\\\]++|\\\\.|'')*+'/s", $sql, $literals);

        self::assertGreaterThan(1000, count($literals[0]));
        // Count only: the dump holds a users table and a failure must not print it.
        self::assertSame(0, count(array_filter($literals[0], thaiTextIsCorrupted(...))));
    }

    /**
     * A dump taken or reloaded through a non-UTF-8 connection turns every byte of
     * a Thai character into '?', so one lost character reads as '???'.
     */
    public function test_snapshot_keeps_its_thai_text(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/hr_budget_only.sql');

        self::assertTrue(mb_check_encoding($sql, 'UTF-8'), 'the snapshot must be valid UTF-8');
        self::assertStringNotContainsString("\u{FFFD}", $sql);
        self::assertSame(
            0,
            preg_match_all('/\?{3,}/', $sql),
            'database/hr_budget_only.sql holds runs of "?" where Thai text was lost'
        );
        // UTF-8 bytes read as a single-byte code page leave C1 control characters behind.
        self::assertSame(
            0,
            preg_match_all('/[\x{0080}-\x{009F}]/u', $sql),
            'database/hr_budget_only.sql holds double-encoded Thai text'
        );
    }
}
