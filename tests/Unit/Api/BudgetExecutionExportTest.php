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
            'allocated' => 1.0, 'transfer' => 0.0, 'net_budget' => 1.0,
            'disbursed' => 0.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 0.0, 'balance' => 1.0, 'used_percent' => 0.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('A2')->getValue());
        $this->assertSame('+SUM(1,1)', $sheet->getCell('D2')->getValue());
        $this->assertSame('@cmd', $sheet->getCell('E2')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('E2')->getDataType());
    }

    public function test_exported_numeric_cells_stay_numeric(): void
    {
        $rows = [[
            'org_name' => 'Org', 'allocated_pba' => 900.0, 'as_of_date' => '2025-09-30',
            'project_name' => 'Proj', 'activity_name' => 'Act',
            'allocated' => 100.5, 'transfer' => 1.5, 'net_budget' => 99.0,
            'disbursed' => 10.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 10.0, 'balance' => 89.0, 'used_percent' => 10.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame(900.0, $sheet->getCell('B2')->getValue());
        $this->assertSame(100.5, $sheet->getCell('F2')->getValue());
        $this->assertSame(0.1, $sheet->getCell('N2')->getValue());
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function buildSheet(array $rows): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $method = new \ReflectionMethod(BudgetExecutionController::class, 'buildSpreadsheet');
        $spreadsheet = $method->invoke(new BudgetExecutionController(), $rows, 2569);
        return $spreadsheet->getActiveSheet();
    }
}
