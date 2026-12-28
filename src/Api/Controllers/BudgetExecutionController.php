<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\OrgIdsParser;
use App\Helpers\ExportProvenance;
use App\Services\AccessScopeResolver;
use App\Services\BudgetExecutionService;
use App\Services\BudgetSnapshotViews;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Budget-execution report API. Any authenticated user may read,
 * scoped to their RBAC org subtree via AccessScopeResolver (admins / 'all'
 * grants see everything; a foreign ?org= is a 403). Replaces
 * App\Controllers\BudgetExecutionController. The only write is the default view of
 * the report, for admins.
 */
final class BudgetExecutionController
{
    public function __construct(
        private readonly BudgetExecutionService $service = new BudgetExecutionService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function report(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        [$asOfDate, $asOfDateError] = $this->resolveAsOfDate();
        if ($asOfDateError !== null) {
            ApiResponse::validationFailed(['as_of_date' => $asOfDateError], 'Validation failed', $exit);
            return;
        }
        [$view, $viewError] = $this->resolveView($_GET['view'] ?? null);
        if ($viewError !== null) {
            ApiResponse::validationFailed(['view' => $viewError], 'Validation failed', $exit);
            return;
        }

        try {
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            $result = $this->service->report(
                $this->resolveFiscalYear(),
                $resolved['orgIds'],
                $user,
                $this->resolveSource(),
                $asOfDate,
                $view,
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

    /** The view the report opens with, for everyone. */
    public function updateDefaultView(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'masterdata.manage')) {
            ApiResponse::forbidden('เฉพาะผู้ดูแลระบบเท่านั้นที่ตั้งค่าเริ่มต้นของรายงานได้', $exit);
            return;
        }

        $body = json_decode((string) file_get_contents('php://input'), true);
        [$view, $viewError] = $this->resolveView(is_array($body) ? ($body['view'] ?? null) : null);
        if ($view === null) {
            ApiResponse::validationFailed(['view' => $viewError ?? 'กรุณาระบุมุมมอง'], 'Validation failed', $exit);
            return;
        }

        try {
            $this->service->setDefaultView($view, (int) ($user['id'] ?? 0));
            ApiResponse::ok(['default_view' => $view], [], $exit);
        } catch (\Throwable $e) {
            error_log("[BudgetExecutionController::updateDefaultView] {$e->getMessage()}");
            ApiResponse::error('บันทึกค่าเริ่มต้นไม่สำเร็จ', 500, null, $exit);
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
        [$view, $viewError] = $this->resolveView($_GET['view'] ?? null);
        if ($viewError !== null) {
            ApiResponse::validationFailed(['view' => $viewError], 'Validation failed', $exit);
            return;
        }

        try {
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            $fiscalYear = $this->resolveFiscalYear();
            $report = $this->service->exportReport(
                $fiscalYear,
                $resolved['orgIds'],
                $user,
                $this->resolveSource(),
                $asOfDate,
                $view,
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
                $report['view'],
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
    private function streamXlsx(array $rows, int $fiscalYear, string $dataSource, ?string $asOfDate, ?string $view, bool $exit = true): void
    {
        $spreadsheet = $this->buildSpreadsheet($rows, $fiscalYear, $dataSource, $asOfDate, $view);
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
    private function buildSpreadsheet(array $rows, int $fiscalYear, string $dataSource, ?string $asOfDate, ?string $view = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Budget Execution');
        $spreadsheet->getProperties()
            ->setCreator('HR Budget System')
            ->setTitle('รายงานผลการเบิกจ่ายงบประมาณ ปี ' . $fiscalYear);

        // Title row 1 names the data source and close-of-period date; the
        // column headers sit on row 2 and the data starts on row 3.
        $provenance = ExportProvenance::line($dataSource, $asOfDate);
        if ($view !== null) {
            $provenance .= ' · มุมมอง: ' . BudgetSnapshotViews::LABELS[$view];
        }
        $sheet->setCellValueExplicit('A1', $provenance, DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'A' => 'หน่วยงาน',
            'B' => 'งบตาม พ.ร.บ.',
            'C' => 'ณ วันที่',
            'D' => 'ผลผลิต/โครงการ',
            'E' => 'กิจกรรม',
            'F' => 'ได้รับจัดสรร',
            'G' => 'พ.ร.บ. โอนกลับ',
            'H' => 'โอนเปลี่ยนแปลง',
            'I' => 'งบสุทธิ',
            'J' => 'เบิกจ่าย',
            'K' => 'PO คงค้าง',
            'L' => 'ขออนุมัติ',
            'M' => 'ใช้ไป',
            'N' => 'คงเหลือ',
            'O' => '% ใช้ไป',
        ];
        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '2', $text);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A2:O2')->applyFromArray([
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
            $sheet->setCellValue('G' . $rowNum, $r['act_returned']);
            $sheet->setCellValue('H' . $rowNum, $r['transfer']);
            $sheet->setCellValue('I' . $rowNum, $r['net_budget']);
            $sheet->setCellValue('J' . $rowNum, $r['disbursed']);
            $sheet->setCellValue('K' . $rowNum, $r['po']);
            $sheet->setCellValue('L' . $rowNum, $r['pending']);
            $sheet->setCellValue('M' . $rowNum, $r['total_used']);
            $sheet->setCellValue('N' . $rowNum, $r['balance']);
            $sheet->setCellValue('O' . $rowNum, ((float) $r['used_percent']) / 100);

            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 3) {
            $sheet->getStyle("B3:B{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("F3:N{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("O3:O{$lastRow}")->getNumberFormat()->setFormatCode('0.0%');
            $sheet->getStyle("A3:O{$lastRow}")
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

    /**
     * Optional multi-org (?org_ids=19,8,49) or legacy single-org (?org= / ?org_id=)
     * filter. Mirrors DashboardController::resolveOrgFilter(): validates strictly,
     * checks every requested id against caller reach, and expands descendants unless
     * ?exact_orgs=1 is specified.
     *
     * @param array<string,mixed> $user
     * @return array{status:'ok'|'invalid'|'forbidden', orgIds:list<int>|null, field?:string, error?:string}
     */
    private function resolveOrgFilter(array $user): array
    {
        $orgIdsRaw = isset($_GET['org_ids']) && is_string($_GET['org_ids']) ? $_GET['org_ids'] : null;
        $legacyOrgRaw = null;
        if (isset($_GET['org']) && is_string($_GET['org']) && trim($_GET['org']) !== '') {
            $legacyOrgRaw = $_GET['org'];
        } elseif (isset($_GET['org_id']) && is_string($_GET['org_id']) && trim($_GET['org_id']) !== '') {
            $legacyOrgRaw = $_GET['org_id'];
        }
        $exactOrgs = ($_GET['exact_orgs'] ?? null) === '1';

        $parsed = OrgIdsParser::parse($orgIdsRaw, $legacyOrgRaw);
        if (!$parsed['ok']) {
            return [
                'status' => 'invalid',
                'orgIds' => null,
                'field' => $parsed['field'] ?? 'org_ids',
                'error' => $parsed['error'] ?? 'รหัสหน่วยงานไม่ถูกต้อง',
            ];
        }

        if ($parsed['ids'] === null) {
            return ['status' => 'ok', 'orgIds' => null];
        }

        $reach = $this->resolver->readOrgIds($user);
        if ($reach !== null) {
            foreach ($parsed['ids'] as $id) {
                if (!in_array($id, $reach, true)) {
                    return ['status' => 'forbidden', 'orgIds' => null];
                }
            }
        }

        if ($exactOrgs) {
            return ['status' => 'ok', 'orgIds' => $parsed['ids']];
        }

        $expanded = $this->resolver->expandDescendants($parsed['ids']);
        if ($reach !== null) {
            $expanded = array_values(array_intersect($expanded, $reach));
        }

        return ['status' => 'ok', 'orgIds' => $expanded];
    }

    /** Optional ?source=; only the literal 'tracking' changes the read path. */
    private function resolveSource(): ?string
    {
        return is_string($_GET['source'] ?? null) ? $_GET['source'] : null;
    }

    /**
     * Owner or spender view; an unknown one is a 422, never a silent default.
     *
     * @return array{0:?string,1:?string} [view, Thai error message]
     */
    private function resolveView(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [null, null];
        }

        return in_array($value, BudgetSnapshotViews::ALL, true) ? [$value, null] : [null, 'มุมมองไม่ถูกต้อง'];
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
