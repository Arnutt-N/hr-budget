<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Helpers\ExportProvenance;
use App\Services\BudgetExecutionService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Read-only budget-execution report API. Any authenticated user may read,
 * scoped to their RBAC org subtree via AccessScopeResolver (admins / 'all'
 * grants see everything; a foreign ?org= is a 403). Replaces
 * App\Controllers\BudgetExecutionController.
 */
final class BudgetExecutionController
{
    public function __construct(
        private readonly BudgetExecutionService $service = new BudgetExecutionService(),
    ) {}

    public function report(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        [$asOfDate, $asOfDateError] = $this->resolveAsOfDate();
        if ($asOfDateError !== null) {
            ApiResponse::validationFailed(['as_of_date' => $asOfDateError], 'Validation failed', $exit);
            return;
        }

        try {
            $result = $this->service->report(
                $this->resolveFiscalYear(),
                $this->resolveOrg(),
                $user,
                $this->resolveSource(),
                $asOfDate,
            );
            if ($result === null) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[BudgetExecutionController::report] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function years(): void
    {
        AuthMiddleware::require();

        try {
            ApiResponse::ok($this->service->availableYears());
        } catch (\Throwable $e) {
            error_log("[BudgetExecutionController::years] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function export(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        [$asOfDate, $asOfDateError] = $this->resolveAsOfDate();
        if ($asOfDateError !== null) {
            ApiResponse::validationFailed(['as_of_date' => $asOfDateError], 'Validation failed', $exit);
            return;
        }

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $report = $this->service->exportReport(
                $fiscalYear,
                $this->resolveOrg(),
                $user,
                $this->resolveSource(),
                $asOfDate,
            );
            if ($report === null) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            $this->streamXlsx(
                $report['rows'],
                $fiscalYear,
                (string) $report['data_source'],
                $report['as_of_date'],
                $exit,
            );
        } catch (\Throwable $e) {
            error_log("[BudgetExecutionController::export] {$e->getMessage()}");
            ApiResponse::error('สร้างไฟล์ส่งออกไม่สำเร็จ', 500, null, $exit);
        }
    }

    /**
     * Build + stream the report as an xlsx attachment, then exit.
     * Filename uses the integer fiscal year only (no user-controlled string).
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private function streamXlsx(array $rows, int $fiscalYear, string $dataSource, ?string $asOfDate, bool $exit = true): void
    {
        $spreadsheet = $this->buildSpreadsheet($rows, $fiscalYear, $dataSource, $asOfDate);
        $filename = sprintf('budget_execution_%d.xlsx', $fiscalYear);
        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, private');
        }
        (new Xlsx($spreadsheet))->save('php://output');
        if ($exit) {
            exit;
        }
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function buildSpreadsheet(array $rows, int $fiscalYear, string $dataSource, ?string $asOfDate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Budget Execution');
        $spreadsheet->getProperties()
            ->setCreator('HR Budget System')
            ->setTitle('รายงานผลการเบิกจ่ายงบประมาณ ปี ' . $fiscalYear);

        // Title row 1 names the data source and close-of-period date; the
        // column headers sit on row 2 and the data starts on row 3.
        $sheet->setCellValueExplicit('A1', ExportProvenance::line($dataSource, $asOfDate), DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'A' => 'หน่วยงาน',
            'B' => 'งบตาม พ.ร.บ.',
            'C' => 'ณ วันที่',
            'D' => 'ผลผลิต/โครงการ',
            'E' => 'กิจกรรม',
            'F' => 'งบจัดสรร',
            'G' => 'โอน/เปลี่ยนแปลง',
            'H' => 'งบสุทธิ',
            'I' => 'เบิกจ่าย',
            'J' => 'PO คงค้าง',
            'K' => 'รอเบิก',
            'L' => 'รวมใช้ไป',
            'M' => 'คงเหลือ',
            'N' => '% ใช้ไป',
        ];
        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '2', $text);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A2:N2')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4B5563']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $rowNum = 3;
        foreach ($rows as $r) {
            // Text cells are explicit strings to block spreadsheet formula
            // injection (cells starting with =, +, -, @, tab or CR are
            // evaluated as formulas on open). Ref: OWASP Cheat Sheet
            // Series, CSV Injection.
            $sheet->setCellValueExplicit('A' . $rowNum, (string) $r['org_name'], DataType::TYPE_STRING);
            // '' for a tracking year: no งบตาม พ.ร.บ. / close-of-period date.
            $sheet->setCellValue('B' . $rowNum, $r['allocated_pba']);
            $sheet->setCellValueExplicit('C' . $rowNum, (string) $r['as_of_date'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $rowNum, (string) $r['project_name'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $rowNum, (string) $r['activity_name'], DataType::TYPE_STRING);
            $sheet->setCellValue('F' . $rowNum, $r['allocated']);
            $sheet->setCellValue('G' . $rowNum, $r['transfer']);
            $sheet->setCellValue('H' . $rowNum, $r['net_budget']);
            $sheet->setCellValue('I' . $rowNum, $r['disbursed']);
            $sheet->setCellValue('J' . $rowNum, $r['po']);
            $sheet->setCellValue('K' . $rowNum, $r['pending']);
            $sheet->setCellValue('L' . $rowNum, $r['total_used']);
            $sheet->setCellValue('M' . $rowNum, $r['balance']);
            $sheet->setCellValue('N' . $rowNum, ((float) $r['used_percent']) / 100);

            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 3) {
            $sheet->getStyle("B3:B{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("F3:M{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("N3:N{$lastRow}")->getNumberFormat()->setFormatCode('0.0%');
            $sheet->getStyle("A3:N{$lastRow}")
                ->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);
        }

        return $spreadsheet;
    }

    /** Fiscal year (Buddhist era) from ?year=, else config default. */
    private function resolveFiscalYear(): int
    {
        $param = $_GET['year'] ?? null;
        if ($param !== null && ctype_digit((string) $param)) {
            return (int) $param;
        }

        $config = require __DIR__ . '/../../../config/app.php';
        return (int) ($config['fiscal_year']['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
    }

    /** Optional organization filter from ?org=; null when absent/invalid/0. */
    private function resolveOrg(): ?int
    {
        $param = $_GET['org'] ?? null;
        if ($param !== null && ctype_digit((string) $param) && (int) $param > 0) {
            return (int) $param;
        }

        return null;
    }

    /** Optional ?source=; only the literal 'tracking' changes the read path. */
    private function resolveSource(): ?string
    {
        return is_string($_GET['source'] ?? null) ? $_GET['source'] : null;
    }

    /**
     * Optional close-of-period date (?as_of_date=YYYY-MM-DD). A malformed date
     * is a 422, never a silent fallback to the latest snapshot.
     *
     * @return array{0:?string,1:?string} [date, Thai error message]
     */
    private function resolveAsOfDate(): array
    {
        $param = $_GET['as_of_date'] ?? null;
        if ($param === null) {
            return [null, null];
        }
        if (!is_string($param)) {
            return [null, 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD'];
        }

        $date = trim($param);
        if ($date === '') {
            return [null, null];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return [null, 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD'];
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            return [null, 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD'];
        }

        return [$date, null];
    }
}
