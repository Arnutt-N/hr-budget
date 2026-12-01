<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_preflight.php';

final class FiscalImportExitStatusTest extends TestCase
{
    public function test_exit_codes_distinguish_validation_partial_and_rollback(): void
    {
        $this->assertSame(0, FISCAL_IMPORT_EXIT_OK);
        $this->assertSame(1, FISCAL_IMPORT_EXIT_USAGE);
        $this->assertSame(2, FISCAL_IMPORT_EXIT_VALIDATION);
        $this->assertSame(3, FISCAL_IMPORT_EXIT_PARTIAL);
        $this->assertSame(4, FISCAL_IMPORT_EXIT_ROLLBACK);
    }

    public function test_summary_reports_row_counts_and_every_parser_rejection_detail(): void
    {
        $summary = buildFiscalImportSummary([
            'parents_written' => 3,
            'children_written' => 74,
            'activities_written' => 14,
            'categories_skipped' => 1,
            'activities_skipped' => 0,
            'errors' => 2,
            'findings' => [
                ['reason_code' => 'UNSUPPORTED_EXPENSE_CATEGORY', 'code' => '16002070012099900001', 'row_number' => 7, 'message' => 'หมวดหมู่รหัสงบประมาณไม่ถูกต้อง'],
                ['reason_code' => 'INVALID_CODE', 'code' => 'ABC', 'row_number' => 9, 'message' => 'รูปแบบรหัสไม่ถูกต้อง'],
            ],
        ]);

        $this->assertStringContainsString('PARTIAL IMPORT', $summary);
        $this->assertStringContainsString('Written 3 parents, 74 children, 14 activities.', $summary);
        $this->assertStringContainsString('Read 94 source rows', $summary);
        $this->assertStringContainsString('UNSUPPORTED_EXPENSE_CATEGORY', $summary);
        $this->assertStringContainsString('16002070012099900001', $summary);
        $this->assertStringContainsString('row 7', $summary);
        $this->assertStringContainsString('INVALID_CODE', $summary);
        $this->assertStringContainsString('row 9', $summary);
    }

    public function test_clean_summary_uses_complete_success_wording(): void
    {
        $summary = buildFiscalImportSummary([
            'parents_written' => 3,
            'children_written' => 75,
            'activities_written' => 15,
            'categories_skipped' => 0,
            'activities_skipped' => 0,
            'errors' => 0,
            'findings' => [],
        ]);

        $this->assertStringContainsString('IMPORT COMPLETE', $summary);
        $this->assertStringContainsString('Written 3 parents, 75 children, 15 activities.', $summary);
        $this->assertStringContainsString('Read 93 source rows', $summary);
        $this->assertStringNotContainsString('PARTIAL', $summary);
    }
}
