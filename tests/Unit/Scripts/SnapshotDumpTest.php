<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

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
}
