<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_preflight.php';
require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_parsers.php';

final class FiscalImportPreflightTest extends TestCase
{
    private const BUDGET_FILE = '/source/16002_รหัสงบประมาณ.xlsx';
    private const BUDGET_SHEET = '16002';
    private const ACTIVITY_FILE = '/source/16002_กิจกรรมหลัก.xls';
    private const ACTIVITY_SHEET = 'report';
    private const PARENT_CODE = '1600207001200';
    private const CHILD_CODE = '16002070012001000001';
    private const ORPHAN_CODE = '16002070013001000001';

    public function testBuildsPreflightReportFromParsedRowsWithoutSpreadsheetsOrDatabase(): void
    {
        $rows = [
            self::budgetRow(2, self::PARENT_CODE, 'งบบุคลากร', 'parent', null),
            self::budgetRow(3, self::CHILD_CODE, 'รายการใหม่', 'child', null),
            self::budgetRow(4, self::CHILD_CODE, 'รายการซ้ำ', 'unknown', 'SOURCE_DUPLICATE'),
            self::budgetRow(5, self::ORPHAN_CODE, 'ลูกไม่มีแม่', 'child', 'ORPHAN_CHILD'),
            self::budgetRow(6, 'ABC', 'รหัสไม่ถูกต้อง', 'unknown', 'INVALID_CODE'),
            self::budgetRow(7, '1600200000002', '', 'unknown', 'MISSING_NAME'),
        ];

        $report = buildFiscalImportDecisions(
            $rows,
            [
                'categories' => [self::PARENT_CODE => ['id' => 1, 'is_active' => true, 'name_th' => 'งบบุคลากร']],
                'activities' => [],
            ],
            self::config()
        );

        $this->assertSame([
            'fiscal_year' => 2569,
            'budget_file' => self::BUDGET_FILE,
            'budget_sheet' => self::BUDGET_SHEET,
            'activity_file' => self::ACTIVITY_FILE,
            'activity_sheet' => self::ACTIVITY_SHEET,
        ], $report['source']);

        $this->assertSame(6, $report['summary']['source_rows']);
        $this->assertSame(1, $report['summary']['planned_new_rows']);
        $this->assertSame(4, $report['summary']['finding_count']);
        $this->assertSame(1, $report['summary']['finding_counts']['SOURCE_DUPLICATE']);
        $this->assertSame(1, $report['summary']['finding_counts']['ORPHAN_CHILD']);
        $this->assertSame(1, $report['summary']['finding_counts']['INVALID_CODE']);
        $this->assertSame(1, $report['summary']['finding_counts']['MISSING_NAME']);

        $this->assertSame([
            'kind' => 'child',
            'code' => self::CHILD_CODE,
            'name' => 'รายการใหม่',
            'source_file' => self::BUDGET_FILE,
            'source_sheet' => self::BUDGET_SHEET,
            'row_number' => 3,
            'action' => 'insert',
            'reason_code' => null,
            'parent_code' => self::PARENT_CODE,
            'parent_id' => 1,
        ], $report['planned_rows'][1]);

        $this->assertSame([
            'parent' => [],
            'child' => [5],
            'unknown' => [4, 6, 7],
        ], array_reduce(
            $report['findings'],
            static function (array $rows, array $finding): array {
                $rows[$finding['kind']][] = $finding['row_number'];

                return $rows;
            },
            ['parent' => [], 'child' => [], 'unknown' => []]
        ));

        $this->assertSame([
            'SOURCE_DUPLICATE' => 'รหัสซ้ำในไฟล์ต้นทาง',
            'ORPHAN_CHILD' => 'ไม่พบรหัสแม่ active ในไฟล์หรือฐานข้อมูล',
            'INVALID_CODE' => 'รูปแบบรหัสไม่ถูกต้อง',
            'MISSING_NAME' => 'ไม่มีชื่อในแถว',
        ], array_column($report['findings'], 'message', 'reason_code'));

        $this->assertSame([
            'reason_code' => 'SOURCE_DUPLICATE',
            'message' => 'รหัสซ้ำในไฟล์ต้นทาง',
            'kind' => 'unknown',
            'code' => self::CHILD_CODE,
            'name' => 'รายการซ้ำ',
            'source_file' => self::BUDGET_FILE,
            'source_sheet' => self::BUDGET_SHEET,
            'row_number' => 4,
            'stored_name' => null,
        ], $report['findings'][0]);
    }

    public function testOrphanChildStopsInsertAndNeverReachesPlannedRows(): void
    {
        $rows = [
            self::budgetRow(2, self::PARENT_CODE, 'งบบุคลากร', 'parent', null),
            self::budgetRow(3, self::ORPHAN_CODE, 'ลูกไม่มีแม่', 'child', null),
        ];

        $report = buildFiscalImportDecisions(
            $rows,
            ['categories' => [self::PARENT_CODE => ['id' => 1, 'is_active' => true, 'name_th' => 'งบบุคลากร']], 'activities' => []],
            self::config()
        );

        $this->assertSame(1, $report['summary']['finding_counts']['ORPHAN_CHILD']);
        $this->assertSame(
            [],
            array_values(array_filter(
                $report['planned_rows'],
                static fn (array $row): bool => $row['code'] === self::ORPHAN_CODE
            ))
        );
        $this->assertSame(
            self::ORPHAN_CODE,
            $report['findings'][0]['code']
        );
        $this->assertSame('ORPHAN_CHILD', $report['findings'][0]['reason_code']);
    }

    public function testCountsParserRejectionsWithoutDoubleCountingOrphans(): void
    {
        $rows = [
            self::budgetRow(2, self::PARENT_CODE, 'งบบุคลากร', 'parent', null),
            self::budgetRow(3, self::CHILD_CODE, 'รายการใหม่', 'child', 'ORPHAN_CHILD'),
            self::budgetRow(4, '', '', 'unknown', 'INVALID_CODE'),
            self::budgetRow(5, self::CHILD_CODE, 'รายการซ้ำ', 'unknown', 'SOURCE_DUPLICATE'),
        ];

        $this->assertSame(2, countParserRejections($rows, []));
    }

    public function testWriteSummaryMarksPartialImportAndCountsUnwrittenRows(): void
    {
        $partial = buildFiscalImportSummary([
            'parents_written' => 15,
            'children_written' => 74,
            'activities_written' => 15,
            'categories_skipped' => 0,
            'activities_skipped' => 0,
            'errors' => 1,
        ]);

        $this->assertStringContainsString('PARTIAL IMPORT', $partial);
        $this->assertStringContainsString('Written 15 parents, 74 children, 15 activities.', $partial);
        $this->assertStringContainsString('Read 105 source rows.', $partial);

        $clean = buildFiscalImportSummary([
            'parents_written' => 15,
            'children_written' => 75,
            'activities_written' => 15,
            'categories_skipped' => 0,
            'activities_skipped' => 0,
            'errors' => 0,
        ]);

        $this->assertStringNotContainsString('PARTIAL', $clean);
        $this->assertStringContainsString('IMPORT COMPLETE', $clean);
    }

    /**
     * @return array<string,mixed>
     */
    private static function budgetRow(
        int $rowNumber,
        string $code,
        string $name,
        string $kind,
        ?string $reasonCode
    ): array {
        return [
            'source_file' => self::BUDGET_FILE,
            'source_sheet' => self::BUDGET_SHEET,
            'row_number' => $rowNumber,
            'code' => $code,
            'name' => $name,
            'kind' => $kind,
            'reason_code' => $reasonCode,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function config(): array
    {
        return [
            'budget_file' => self::BUDGET_FILE,
            'budget_sheet' => self::BUDGET_SHEET,
            'activity_file' => self::ACTIVITY_FILE,
            'activity_sheet' => self::ACTIVITY_SHEET,
            'fiscal_year' => 2569,
        ];
    }
}
