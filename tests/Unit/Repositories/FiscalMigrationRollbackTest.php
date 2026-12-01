<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

final class FiscalMigrationRollbackTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../database/migrations/';

    public function testRollback094DoesNotDeleteExpenseTypes(): void
    {
        $sql = (string) file_get_contents(self::ROOT . '094_rollback_fiscal_code_to_expense_types.sql');

        $this->assertStringNotContainsString('DELETE FROM expense_types', $sql);
        $this->assertStringContainsString('DROP COLUMN fiscal_code', $sql);
    }

    public function testRollback096DoesNotDeleteDivisions(): void
    {
        $sql = (string) file_get_contents(self::ROOT . '096_rollback_seed_fiscal_agency_division.sql');

        $this->assertStringNotContainsString('DELETE FROM divisions', $sql);
    }
}
