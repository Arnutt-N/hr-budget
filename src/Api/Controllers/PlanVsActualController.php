<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\PlanVsActualQueryDto;
use App\Helpers\ExportProvenance;
use App\Services\AccessScopeResolver;
use App\Services\PlanVsActualService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Read-only Plan-vs-Actual report API. Reads require report.view, the
 * permission the SPA route already gates on, and are scoped to the caller's
 * RBAC org subtree by PlanVsActualService (admins / 'all' grants see
 * everything; a foreign ?org_id= is a 403).
 */
final class PlanVsActualController
{
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงาน';

    public function __construct(
        private readonly PlanVsActualService $service = new PlanVsActualService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function summary(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = PlanVsActualQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'Validation failed', $exit);
                return;
            }

            $resolved = $this->resolveOrgIds($dto, $user);
            if ($resolved['forbidden']) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }

            $result = $this->service->summary($dto->fiscalYear, $resolved['orgIds'], $user, $dto->asOfDate);
            if ($result === null) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[PlanVsActualController::summary] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function hierarchy(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = PlanVsActualQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'Validation failed', $exit);
                return;
            }

            $resolved = $this->resolveOrgIds($dto, $user);
            if ($resolved['forbidden']) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }

            $result = $this->service->hierarchy(
                $dto->fiscalYear,
                $resolved['orgIds'],
                $dto->planId(),
                $user,
                $dto->asOfDate,
            );
            if ($result === null) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[PlanVsActualController::hierarchy] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function export(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = PlanVsActualQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'Validation failed', $exit);
                return;
            }

            $resolved = $this->resolveOrgIds($dto, $user);
            if ($resolved['forbidden']) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }

            $report = $this->service->summary($dto->fiscalYear, $resolved['orgIds'], $user, $dto->asOfDate, $dto->planId());
            if ($report === null) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้', $exit);
                return;
            }
            $this->streamXlsx(
                $report['rows'],
                $dto->fiscalYear,
                (string) $report['data_source'],
                $report['as_of_date'],
                (string) $report['granularity'],
                $exit,
            );
        } catch (\Throwable $e) {
            error_log("[PlanVsActualController::export] {$e->getMessage()}");
            ApiResponse::error('สร้างไฟล์ส่งออกไม่สำเร็จ', 500, null, $exit);
        }
    }

    /**
     * Resolve requested org filter IDs against caller reach and expand
     * descendants unless ?exact_orgs=1 is set.
     *
     * @param array<string,mixed> $user
     * @return array{forbidden:bool, orgIds:list<int>|null}
     */
    private function resolveOrgIds(PlanVsActualQueryDto $dto, array $user): array
    {
        $ids = $dto->orgIds();
        if ($ids === null) {
            return ['forbidden' => false, 'orgIds' => null];
        }

        $reach = $this->resolver->readOrgIds($user);
        if ($reach !== null) {
            foreach ($ids as $id) {
                if (!in_array($id, $reach, true)) {
                    return ['forbidden' => true, 'orgIds' => null];
                }
            }
        }

        if ($dto->exactOrgs) {
            return ['forbidden' => false, 'orgIds' => $ids];
        }

        $expanded = $this->resolver->expandDescendants($ids);
        if ($reach !== null) {
            $expanded = array_values(array_intersect($expanded, $reach));
        }

        return ['forbidden' => false, 'orgIds' => $expanded];
    }

    /**
     * Build + stream the report as an xlsx attachment, then exit.
     * Filename uses the integer fiscal year only (no user-controlled string).
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private function streamXlsx(
        array $rows,
        int $fiscalYear,
        string $dataSource,
        ?string $asOfDate,
        string $granularity,
        bool $exit = true,
    ): void {
        $spreadsheet = $this->buildSpreadsheet($rows, $fiscalYear, $dataSource, $asOfDate, $granularity);
        $filename = sprintf('plan_vs_actual_%d.xlsx', $fiscalYear);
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
    private function buildSpreadsheet(
        array $rows,
        int $fiscalYear,
        string $dataSource,
        ?string $asOfDate,
        string $granularity,
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Plan vs Actual');
        $spreadsheet->getProperties()
            ->setCreator('HR Budget System')
            ->setTitle('รายงานแผนงบประมาณเทียบผลเบิกจ่าย ปี ' . $fiscalYear);

        // Title row 1 names the data source and close-of-period date; the
        // column headers sit on row 2 and the data starts on row 3.
        $sheet->setCellValueExplicit('A1', ExportProvenance::line($dataSource, $asOfDate), DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        // The rows of an org_only year carry zeros where the report has no
        // amounts, so the actual columns stay blank under a note.
        $hasActuals = $granularity !== 'org_only';
        if (!$hasActuals) {
            $sheet->setCellValue('K1', 'ไม่มีข้อมูลระดับกิจกรรม คอลัมน์ผลเบิกจ่ายจึงเว้นว่าง');
            // Merged so that the note does not widen column K.
            $sheet->mergeCells('K1:S1');
        }

        $headers = [
            'A' => 'หน่วยงาน',
            'B' => 'แผนงาน',
            'C' => 'รหัสกิจกรรม',
            'D' => 'ผลผลิต/โครงการ',
            'E' => 'รหัส พ.ร.บ.',
            'F' => 'กิจกรรม',
            'G' => 'งบรายจ่าย',
            'H' => 'งบตาม พ.ร.บ.',
            'I' => 'คำนวณจากอัตรากำลัง',
            'J' => 'พิมพ์มือ',
            'K' => 'ได้รับจัดสรร',
            'L' => 'โอนเปลี่ยนแปลง',
            'M' => 'เบิกจ่าย',
            'N' => 'PO คงค้าง',
            'O' => 'ขออนุมัติ',
            'P' => 'ใช้ไป',
            'Q' => 'ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)',
            'R' => '% เทียบ พ.ร.บ.',
            'S' => '% เทียบงบสุทธิ',
            'T' => 'ณ วันที่',
        ];
        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '2', $text);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A2:T2')->applyFromArray([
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
            $sheet->setCellValueExplicit('B' . $rowNum, (string) $r['plan_name'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $rowNum, (string) $r['plan_activity_code'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $rowNum, (string) $r['project_name'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $rowNum, (string) $r['project_fiscal_code'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('F' . $rowNum, (string) $r['activity_name'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('G' . $rowNum, (string) $r['expense_type_name'], DataType::TYPE_STRING);
            $sheet->setCellValue('H' . $rowNum, $r['plan_allocated_pba']);
            $sheet->setCellValue('I' . $rowNum, $r['plan_computed_pba']);
            $sheet->setCellValue('J' . $rowNum, $r['plan_manual_pba']);
            if ($hasActuals) {
                $sheet->setCellValue('K' . $rowNum, $r['allocated_received']);
                $sheet->setCellValue('L' . $rowNum, $r['transfer']);
                $sheet->setCellValue('M' . $rowNum, $r['disbursed']);
                $sheet->setCellValue('N' . $rowNum, $r['po_commitment']);
                $sheet->setCellValue('O' . $rowNum, $r['pending']);
                $sheet->setCellValue('P' . $rowNum, $r['actual_total_used']);
                $sheet->setCellValue('Q' . $rowNum, $r['plan_vs_received_diff']);
                $sheet->setCellValue('R' . $rowNum, ((float) $r['plan_execution_pct']) / 100);
                $sheet->setCellValue('S' . $rowNum, ((float) $r['net_execution_pct']) / 100);
            }
            $sheet->setCellValueExplicit('T' . $rowNum, (string) ($r['as_of_date'] ?? ''), DataType::TYPE_STRING);

            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 3) {
            $sheet->getStyle("H3:Q{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("R3:S{$lastRow}")->getNumberFormat()->setFormatCode('0.0%');
            $sheet->getStyle("A3:T{$lastRow}")
                ->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]);
        }

        return $spreadsheet;
    }
}
