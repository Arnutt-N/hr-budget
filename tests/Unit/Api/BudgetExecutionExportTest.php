<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use PHPUnit\Framework\TestCase;

/**
 * The export must write org/project/activity names as explicit strings so a
 * leading '=','+','-','@', tab or CR cannot execute as a formula when the
 * workbook is opened (formula injection).
 */
final class BudgetExecutionExportTest extends TestCase
{
    public function test_exported_text_cells_are_explicit_strings(): void
    {
        $rows = [[
            'org_name' => '=HYPERLINK("http://evil")',
            'allocated_pba' => '',
            'as_of_date' => '',
            'project_name' => '+SUM(1,1)',
            'activity_name' => "@cmd",
            'allocated' => 1.0, 'act_returned' => 0.0, 'transfer' => 0.0, 'net_budget' => 1.0,
            'disbursed' => 0.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 0.0, 'balance' => 1.0, 'used_percent' => 0.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('A3')->getValue());
        $this->assertSame('+SUM(1,1)', $sheet->getCell('D3')->getValue());
        $this->assertSame('@cmd', $sheet->getCell('E3')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('A3')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('C3')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('D3')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('E3')->getDataType());
    }

    public function test_exported_numeric_cells_stay_numeric(): void
    {
        $rows = [[
            'org_name' => 'Org', 'allocated_pba' => 900.0, 'as_of_date' => '2025-09-30',
            'project_name' => 'Proj', 'activity_name' => 'Act',
            'allocated' => 100.5, 'act_returned' => -3.0, 'transfer' => 1.5, 'net_budget' => 99.0,
            'disbursed' => 10.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 10.0, 'balance' => 89.0, 'used_percent' => 10.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame(900.0, $sheet->getCell('B3')->getValue());
        $this->assertSame(100.5, $sheet->getCell('F3')->getValue());
        $this->assertSame(-3.0, $sheet->getCell('G3')->getValue());
        $this->assertSame(1.5, $sheet->getCell('H3')->getValue());
        $this->assertSame(0.1, $sheet->getCell('O3')->getValue());
    }

    public function test_snapshot_export_names_the_source_and_as_of_date(): void
    {
        $sheet = $this->buildSheet([], 'snapshot', '2027-09-30');

        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลสะสมจาก snapshot ณ วันที่ 30 ก.ย. 2570',
            $sheet->getCell('A1')->getValue()
        );
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
            $sheet->getCell('A1')->getDataType()
        );
        $this->assertSame('หน่วยงาน', $sheet->getCell('A2')->getValue());
    }

    public function test_column_names_match_the_web_page(): void
    {
        $this->assertSame(
            ['หน่วยงาน', 'งบตาม พ.ร.บ.', 'ณ วันที่', 'ผลผลิต/โครงการ', 'กิจกรรม', 'ได้รับจัดสรร', 'พ.ร.บ. โอนกลับ',
                'โอนเปลี่ยนแปลง', 'งบสุทธิ', 'เบิกจ่าย', 'PO คงค้าง', 'ขออนุมัติ', 'ใช้ไป', 'คงเหลือ', '% ใช้ไป'],
            $this->buildSheet([])->rangeToArray('A2:O2')[0]
        );
    }

    public function test_tracking_export_names_the_source(): void
    {
        $sheet = $this->buildSheet([], 'tracking', null);

        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลจากบันทึกการเบิกจ่ายรายเดือน',
            $sheet->getCell('A1')->getValue()
        );
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
            $sheet->getCell('A1')->getDataType()
        );
    }

    public function test_export_names_the_view_when_the_year_has_two(): void
    {
        $title = (string) $this->buildSheet([], 'snapshot', '2027-09-30', 'spender')->getCell('A1')->getValue();

        $this->assertStringEndsWith('มุมมอง: ตามผู้ใช้เงิน', $title);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function buildSheet(array $rows, string $dataSource = 'snapshot', ?string $asOfDate = null, ?string $view = null): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $method = new \ReflectionMethod(BudgetExecutionController::class, 'buildSpreadsheet');
        $spreadsheet = $method->invoke(new BudgetExecutionController(), $rows, 2569, $dataSource, $asOfDate, $view);
        return $spreadsheet->getActiveSheet();
    }
}
