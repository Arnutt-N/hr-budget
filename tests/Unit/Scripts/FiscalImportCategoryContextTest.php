<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_preflight.php';

final class FiscalImportCategoryContextTest extends TestCase
{
    private const PARENT = '1600207001200';
    private const CHILD = '16002070012001000001';

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE budget_categories (
                id INTEGER PRIMARY KEY,
                fiscal_code TEXT,
                name_th TEXT,
                is_active INTEGER DEFAULT 1
            )'
        );
    }

    public function test_context_codes_include_parent_inferred_from_child(): void
    {
        $this->assertSame(
            [self::PARENT, self::CHILD],
            categoryContextCodes([self::PARENT], [self::CHILD])
        );
        $this->assertSame(
            [self::CHILD, self::PARENT],
            categoryContextCodes([], [self::CHILD])
        );
    }

    public function test_database_only_active_parent_is_found_for_a_child(): void
    {
        $this->pdo->exec(
            "INSERT INTO budget_categories (id, fiscal_code, name_th, is_active) VALUES (9, '" . self::PARENT . "', 'งบบุคลากร', 1)"
        );

        $context = existingCategoryContext($this->pdo, categoryContextCodes([], [self::CHILD]));

        $this->assertArrayHasKey(self::PARENT, $context);
        $this->assertTrue($context[self::PARENT]['is_active']);
        $this->assertSame('งบบุคลากร', $context[self::PARENT]['name_th']);
        $this->assertNull(fiscalImportRowDecisionReason(
            ['name' => 'รายการ'],
            'child',
            self::CHILD,
            $context,
            [],
            [],
            2569
        ));
    }

    public function test_child_with_no_parent_anywhere_stays_orphan(): void
    {
        $context = existingCategoryContext($this->pdo, categoryContextCodes([], [self::CHILD]));

        $this->assertSame('ORPHAN_CHILD', fiscalImportRowDecisionReason(
            ['name' => 'รายการ'],
            'child',
            self::CHILD,
            $context,
            [],
            [],
            2569
        ));
    }
}
