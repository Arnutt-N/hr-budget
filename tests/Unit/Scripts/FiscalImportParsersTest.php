<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_parsers.php';

final class FiscalImportParsersTest extends TestCase
{
    private const PARENT_CODE = '1600200000001';
    private const CHILD_CODE = '16002000000010100001';

    public function test_activity_source_year_is_read_from_header(): void
    {
        $rows = [
            ['ข้อมูลกิจกรรมหลักปีงบประมาณ พ.ศ. 2569'],
            ['หน่วยงาน 16002'],
            [],
            ['รหัส activities'],
        ];

        $this->assertSame(2569, fiscalImportSourceYear($rows));
        $this->assertNull(fiscalImportSourceYear([['ไม่มีปี']]));
    }

    public function test_budget_source_year_converts_ce_year_to_be(): void
    {
        $rows = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            ['16002', '2026', self::PARENT_CODE, 'งบบุคลากร'],
            ['16002', '2026', self::CHILD_CODE, 'รายการลูก'],
        ];

        $this->assertSame(2569, fiscalImportBudgetSourceYear($rows));
    }

    public function test_budget_source_year_keeps_be_year_unchanged(): void
    {
        $rows = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            ['16002', '2569', self::PARENT_CODE, 'งบบุคลากร'],
        ];

        $this->assertSame(2569, fiscalImportBudgetSourceYear($rows));
    }

    public function test_budget_source_year_is_null_when_unreadable(): void
    {
        $headerOnly = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
        ];
        $blankYear = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            ['16002', '', self::PARENT_CODE, 'งบบุคลากร'],
        ];
        $textYear = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            ['16002', 'สองพันยี่สิบหก', self::PARENT_CODE, 'งบบุคลากร'],
        ];

        $this->assertNull(fiscalImportBudgetSourceYear($headerOnly));
        $this->assertNull(fiscalImportBudgetSourceYear($blankYear));
        $this->assertNull(fiscalImportBudgetSourceYear($textYear));
    }

    public function test_budget_codes_stay_strings_and_preserve_leading_zeros(): void
    {
        $stringChild = '16002070012001000001';

        $rows = [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            ['16002', '2026', '1600207001200', 'แม่'],
            ['16002', '2026', $stringChild, 'ลูกสตริง'],
        ];

        $result = parseBudgetRows($rows, 'budget.xlsx', '16002');

        $this->assertArrayHasKey($stringChild, $result['children']);
        $this->assertSame($stringChild, $result['report_rows'][1]['code']);
        $this->assertIsString($result['report_rows'][1]['code']);

        // A leading-zero 20-digit string keeps its zero verbatim through
        // the cast. It parses as a child candidate but stays orphan here
        // because no parent matches its first 13 digits; it is never
        // truncated or cast to int (which would drop the zero).
        $leadingZeroChild = '01600207001200100001';
        $this->assertSame(20, strlen($leadingZeroChild));
        $rows[2] = ['16002', '2026', $leadingZeroChild, 'ลูกศูนย์นำ'];

        $leadingResult = parseBudgetRows($rows, 'budget.xlsx', '16002');

        $this->assertSame($leadingZeroChild, $leadingResult['report_rows'][1]['code']);
        $this->assertIsString($leadingResult['report_rows'][1]['code']);
        $this->assertSame($leadingZeroChild, (string) array_keys($leadingResult['children'])[0]);
        $this->assertSame('ORPHAN_CHILD', $leadingResult['report_rows'][1]['reason_code']);
    }

    public function test_budget_child_counts_by_expense_category_match_2569_shape(): void
    {
        $counts = ['010' => 1, '020' => 6, '031' => 9, '032' => 36, '041' => 6, '050' => 17];
        $parentPrefix = substr('1600207001200', 0, 12);
        $parent = $parentPrefix . '0';
        $this->assertSame(13, strlen($parent));
        $rows = [['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว']];
        $rows[] = ['16002', '2026', $parent, 'แม่'];
        foreach ($counts as $category => $total) {
            for ($i = 1; $i <= $total; $i++) {
                $code = $parentPrefix . $category . sprintf('%05d', $i);
                $this->assertSame(20, strlen($code));
                $rows[] = ['16002', '2026', $code, 'รายการ ' . $category . '-' . $i];
            }
        }

        $result = parseBudgetRows($rows, 'budget.xlsx', '16002');

        $this->assertCount(1, $result['parents']);
        $this->assertCount(75, $result['children']);

        $actual = [];
        foreach (array_keys($result['children']) as $code) {
            $category = substr($code, 12, 3);
            $actual[$category] = ($actual[$category] ?? 0) + 1;
        }
        ksort($actual);

        $this->assertSame($counts, $actual);
        $this->assertSame(
            [],
            array_filter($result['report_rows'], static fn (array $row): bool => $row['reason_code'] !== null)
        );
    }

    public function test_budget_duplicate_row_does_not_overwrite_first_name(): void
    {
        $rows = [
            ['header'],
            [null, null, self::PARENT_CODE, 'งบบุคลากร'],
            [null, null, self::CHILD_CODE, 'ชื่อแรก'],
            [null, null, self::CHILD_CODE, 'ชื่อซ้ำ'],
        ];

        $result = parseBudgetRows($rows, 'budget.xlsx', '16002');

        $this->assertSame('ชื่อแรก', $result['children'][self::CHILD_CODE]);
        $this->assertSame('SOURCE_DUPLICATE', $result['report_rows'][2]['reason_code']);
    }
}
