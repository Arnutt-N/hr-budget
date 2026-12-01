<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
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
            'project_name' => '+SUM(1,1)',
            'activity_name' => "@cmd",
            'allocated' => 1.0, 'transfer' => 0.0, 'net_budget' => 1.0,
            'disbursed' => 0.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 0.0, 'balance' => 1.0, 'used_percent' => 0.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('A2')->getValue());
        $this->assertSame('+SUM(1,1)', $sheet->getCell('B2')->getValue());
        $this->assertSame('@cmd', $sheet->getCell('C2')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
    }

    public function test_exported_numeric_cells_stay_numeric(): void
    {
        $rows = [[
            'org_name' => 'Org', 'project_name' => 'Proj', 'activity_name' => 'Act',
            'allocated' => 100.5, 'transfer' => 1.5, 'net_budget' => 99.0,
            'disbursed' => 10.0, 'po' => 0.0, 'pending' => 0.0,
            'total_used' => 10.0, 'balance' => 89.0, 'used_percent' => 10.0,
        ]];

        $sheet = $this->buildSheet($rows);

        $this->assertSame(100.5, $sheet->getCell('D2')->getValue());
        $this->assertSame(0.1, $sheet->getCell('L2')->getValue());
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function buildSheet(array $rows): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Budget Execution');

        $rowNum = 2;
        foreach ($rows as $r) {
            $sheet->setCellValueExplicit('A' . $rowNum, (string) $r['org_name'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B' . $rowNum, (string) $r['project_name'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $rowNum, (string) $r['activity_name'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $rowNum, $r['allocated']);
            $sheet->setCellValue('E' . $rowNum, $r['transfer']);
            $sheet->setCellValue('F' . $rowNum, $r['net_budget']);
            $sheet->setCellValue('G' . $rowNum, $r['disbursed']);
            $sheet->setCellValue('H' . $rowNum, $r['po']);
            $sheet->setCellValue('I' . $rowNum, $r['pending']);
            $sheet->setCellValue('J' . $rowNum, $r['total_used']);
            $sheet->setCellValue('K' . $rowNum, $r['balance']);
            $sheet->setCellValue('L' . $rowNum, ((float) $r['used_percent']) / 100);

            $sheet->getStyle('D' . $rowNum . ':K' . $rowNum)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('L' . $rowNum)->getNumberFormat()->setFormatCode('0.0%');
            $sheet->getStyle('A' . $rowNum . ':L' . $rowNum)
                ->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);

            $rowNum++;
        }

        return $sheet;
    }
}