<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\PlanVsActualController;
use PHPUnit\Framework\TestCase;

/**
 * The Plan-vs-Actual export must write names/codes as explicit strings so a
 * leading '=','+','-','@', tab or CR cannot execute as a formula when the
 * workbook is opened (formula injection), and money/percent cells must stay
 * numeric.
 */
final class PlanVsActualExportTest extends TestCase
{
    public function test_exported_text_cells_are_explicit_strings(): void
    {
        $sheet = $this->buildSheet([$this->row([
            'org_name' => '=HYPERLINK("http://evil")',
            'plan_name' => '+SUM(1,1)',
            'plan_activity_code' => '-16002690001800000',
            'project_name' => '@cmd',
            'project_fiscal_code' => '16002070012001000001',
            'activity_name' => '=1+1',
            'expense_type_name' => "\t=cmd",
            'as_of_date' => '2027-03-31',
        ])]);

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'T'] as $col) {
            $this->assertSame(
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
                $sheet->getCell($col . '3')->getDataType(),
                "column {$col} must be an explicit string"
            );
        }
        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('A3')->getValue());
        $this->assertSame('@cmd', $sheet->getCell('D3')->getValue());
    }

    public function test_exported_money_cells_stay_numeric(): void
    {
        $sheet = $this->buildSheet([$this->row([
            'plan_allocated_pba' => 1200.0,
            'plan_computed_pba' => 1000.0,
            'plan_manual_pba' => 200.0,
            'allocated_received' => 900.0,
            'transfer' => 100.0,
            'disbursed' => 250.0,
            'po_commitment' => 50.0,
            'pending' => 10.0,
            'actual_total_used' => 310.0,
            'plan_vs_received_diff' => -300.0,
            'plan_execution_pct' => 20.8,
            'net_execution_pct' => 31.0,
        ])]);

        $this->assertSame(1200.0, $sheet->getCell('H3')->getValue());
        $this->assertSame(250.0, $sheet->getCell('M3')->getValue());
        $this->assertSame(310.0, $sheet->getCell('P3')->getValue());
        $this->assertSame(-300.0, $sheet->getCell('Q3')->getValue());
        // Percent cells are stored as fractions so the 0.0% format applies.
        $this->assertEqualsWithDelta(0.208, $sheet->getCell('R3')->getValue(), 1e-9);
        $this->assertEqualsWithDelta(0.31, $sheet->getCell('S3')->getValue(), 1e-9);
    }

    public function test_column_names_match_the_execution_report(): void
    {
        $this->assertSame(
            ['หน่วยงาน', 'แผนงาน', 'รหัสกิจกรรม', 'ผลผลิต/โครงการ', 'รหัส พ.ร.บ.', 'กิจกรรม', 'งบรายจ่าย',
                'งบตาม พ.ร.บ.', 'คำนวณจากอัตรากำลัง', 'พิมพ์มือ', 'ได้รับจัดสรร', 'โอนเปลี่ยนแปลง', 'เบิกจ่าย',
                'PO คงค้าง', 'ขออนุมัติ', 'ใช้ไป', 'ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)', '% เทียบ พ.ร.บ.',
                '% เทียบงบสุทธิ', 'ณ วันที่'],
            $this->buildSheet([])->rangeToArray('A2:T2')[0]
        );
    }

    public function test_snapshot_export_names_the_source_and_as_of_date(): void
    {
        $sheet = $this->buildSheet([], 'snapshot', '2027-03-31');

        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลสะสมจาก snapshot ณ วันที่ 31 มี.ค. 2570',
            $sheet->getCell('A1')->getValue()
        );
        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
            $sheet->getCell('A1')->getDataType()
        );
    }

    public function test_tracking_export_names_the_source(): void
    {
        $sheet = $this->buildSheet([], 'tracking', null);

        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลจากบันทึกการเบิกจ่ายรายเดือน',
            $sheet->getCell('A1')->getValue()
        );
    }

    public function test_export_without_snapshots_names_the_missing_source(): void
    {
        $sheet = $this->buildSheet([], 'none', null);

        $this->assertSame('แหล่งข้อมูล: ยังไม่มีผลเบิกจ่ายสะสม', $sheet->getCell('A1')->getValue());
    }

    public function test_year_without_activity_data_leaves_the_actual_cells_blank(): void
    {
        $sheet = $this->buildSheet([$this->row(['plan_allocated_pba' => 1200.0])], granularity: 'org_only');

        $this->assertSame(1200.0, $sheet->getCell('H3')->getValue());
        $this->assertSame([array_fill(0, 9, null)], $sheet->rangeToArray('K3:S3'));
        $this->assertSame('ไม่มีข้อมูลระดับกิจกรรม คอลัมน์ผลเบิกจ่ายจึงเว้นว่าง', $sheet->getCell('K1')->getValue());
    }

    public function test_year_with_activity_data_keeps_zero_amounts_and_has_no_note(): void
    {
        $sheet = $this->buildSheet([$this->row([])]);

        $this->assertSame(0.0, $sheet->getCell('M3')->getValue());
        $this->assertNull($sheet->getCell('K1')->getValue());
    }

    /** @param array<string,mixed> $overrides @return array<string,mixed> */
    private function row(array $overrides): array
    {
        return array_merge([
            'org_name' => 'กองการเจ้าหน้าที่',
            'plan_name' => 'แผนงาน',
            'plan_activity_code' => '16002690001800000',
            'project_name' => 'โครงการ',
            'project_fiscal_code' => '16002070012001000001',
            'activity_name' => 'กิจกรรม',
            'expense_type_name' => 'งบบุคลากร',
            'plan_allocated_pba' => 0.0,
            'plan_computed_pba' => 0.0,
            'plan_manual_pba' => 0.0,
            'allocated_received' => 0.0,
            'transfer' => 0.0,
            'disbursed' => 0.0,
            'po_commitment' => 0.0,
            'pending' => 0.0,
            'actual_total_used' => 0.0,
            'plan_vs_received_diff' => 0.0,
            'plan_execution_pct' => 0.0,
            'net_execution_pct' => 0.0,
            'as_of_date' => null,
        ], $overrides);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function buildSheet(
        array $rows,
        string $dataSource = 'snapshot',
        ?string $asOfDate = null,
        string $granularity = 'activity',
    ): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet {
        $method = new \ReflectionMethod(PlanVsActualController::class, 'buildSpreadsheet');
        $spreadsheet = $method->invoke(new PlanVsActualController(), $rows, 2570, $dataSource, $asOfDate, $granularity);

        return $spreadsheet->getActiveSheet();
    }
}
