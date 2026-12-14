<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Hand-written copies of the budget request tables drift from MySQL: one kept
 * revision at DEFAULT 0 after migration 115 set 1, another stored ceiling money
 * as TEXT so '0.00' <> 0 held in SQLite and not in MySQL. New tests build the
 * tables with Tests\Support\BudgetRequestSchema.
 */
final class BudgetRequestSchemaGuardTest extends TestCase
{
    /** Copies that predate the shared schema. Remove an entry when its file moves over; never add one. */
    private const LEGACY_COPIES = [
        'Unit/Repositories/BudgetRequestRepositoryTest.php',
        'Unit/Services/AnalyticsServiceTest.php',
        'Unit/Services/ApprovalSqliteTestCase.php',
        'Unit/Services/FileScopeTest.php',
        'Unit/Services/UserServiceTest.php',
    ];

    /** @test */
    public function only_the_shared_schema_and_its_legacy_copies_declare_budget_request_tables(): void
    {
        $this->assertSame(self::LEGACY_COPIES, self::filesDeclaringTheTables(), 'build the tables with Tests\Support\BudgetRequestSchema::create()');
    }

    /** @return list<string> paths under tests/, the shared schema itself excluded */
    private static function filesDeclaringTheTables(): array
    {
        $root = dirname(__DIR__);
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if ($file->getExtension() !== 'php' || $path === 'Support/BudgetRequestSchema.php') {
                continue;
            }
            if (preg_match('/CREATE TABLE (?:budget_requests|budget_request_items|budget_allocations|budget_request_approvals)\b/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $path;
            }
        }
        sort($found);
        return $found;
    }
}
