<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/fiscal_import_preflight.php';

final class FiscalImportRowDecisionTest extends TestCase
{
    private const PARENT = '1600207001200';
    private const PARENT_999 = '1600207001209';
    private const CHILD = '16002070012001000001';
    private const SECOND_CHILD = '16002070012002000001';
    private const CHILD_999 = '16002070012099900001';
    private const ORPHAN = '16002070013001000001';
    private const ACTIVITY = '16002690001800000';

    public function test_existing_active_parent_allows_child_and_is_not_reinserted(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => 'งบบุคลากร'],
        ]);

        $this->assertSame('skip', $this->actionFor($decisions, self::PARENT));
        $this->assertSame('insert', $this->actionFor($decisions, self::CHILD));
        $this->assertSame(self::PARENT, $this->plannedRow($decisions, self::CHILD)['parent_code']);
        $this->assertSame(7, $this->plannedRow($decisions, self::CHILD)['parent_id']);
    }

    public function test_inactive_parent_blocks_child_with_a_row_level_finding(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => false, 'name_th' => 'งบบุคลากร'],
        ]);

        $this->assertSame('INACTIVE_PARENT', $this->reasonFor($decisions, self::CHILD));
        $this->assertSame(4, $this->findingFor($decisions, 'INACTIVE_PARENT')['row_number']);
        $this->assertNull($this->plannedRow($decisions, self::CHILD));
    }

    public function test_expense_category_999_is_rejected_before_any_insert(): void
    {
        $decisions = $this->decisions([
            self::PARENT_999 => ['id' => 9, 'is_active' => true, 'name_th' => 'หมวด 999'],
        ]);

        $this->assertSame('UNSUPPORTED_EXPENSE_CATEGORY', $this->reasonFor($decisions, self::CHILD_999));
        $this->assertNull($this->plannedRow($decisions, self::CHILD_999));
        $this->assertSame(6, $this->findingFor($decisions, 'UNSUPPORTED_EXPENSE_CATEGORY')['row_number']);
    }

    public function test_expense_category_999_is_rejected_even_when_code_already_exists_in_db(): void
    {
        $decisions = $this->decisions([
            self::CHILD_999 => ['id' => 12, 'is_active' => true, 'name_th' => 'รายการ 999'],
            self::PARENT_999 => ['id' => 9, 'is_active' => true, 'name_th' => 'หมวด 999'],
        ]);

        $this->assertSame('UNSUPPORTED_EXPENSE_CATEGORY', $this->reasonFor($decisions, self::CHILD_999));
        $this->assertNull($this->actionFor($decisions, self::CHILD_999));
    }

    public function test_parser_orphan_reason_does_not_hide_invalid_expense_category(): void
    {
        $rows = [
            [
                'source_file' => 'budget.xlsx',
                'source_sheet' => '16002',
                'row_number' => 5,
                'code' => self::CHILD_999,
                'name' => 'รายการ 999',
                'kind' => 'child',
                'reason_code' => 'ORPHAN_CHILD',
            ],
        ];

        $decisions = buildFiscalImportDecisions($rows, ['categories' => [], 'activities' => []], $this->config());

        $this->assertSame('UNSUPPORTED_EXPENSE_CATEGORY', $decisions['findings'][0]['reason_code']);
    }

    public function test_existing_code_is_skipped_even_when_parent_is_missing(): void
    {
        $decisions = $this->decisions([
            self::ORPHAN => ['id' => 8, 'is_active' => true, 'name_th' => 'ลูกไม่มีแม่'],
        ]);

        $this->assertSame('skip', $this->actionFor($decisions, self::ORPHAN));
        $this->assertNull($this->findingFor($decisions, 'ORPHAN_CHILD'));
    }

    public function test_matching_category_name_skips_and_keeps_stored_name(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => 'งบบุคลากร'],
        ]);

        $planned = $this->plannedRow($decisions, self::PARENT);
        $this->assertNotNull($planned);
        $this->assertSame('skip', $planned['action']);
        $this->assertSame('งบบุคลากร', $planned['stored_name']);
        $this->assertSame('งบบุคลากร', $planned['name']);
        $this->assertSame(
            'SKIP parent ' . self::PARENT . ' stored=งบบุคลากร file=งบบุคลากร',
            fiscalImportSkipReportLine($planned)
        );
    }

    public function test_existing_category_with_a_different_name_is_a_conflict(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => 'ชื่อเดิมในฐาน'],
        ]);

        $this->assertSame('CATEGORY_CONFLICT', $this->reasonFor($decisions, self::PARENT));
        $this->assertNull($this->plannedRow($decisions, self::PARENT));
        $this->assertSame('งบบุคลากร', $this->findingFor($decisions, 'CATEGORY_CONFLICT')['name']);
        $this->assertSame('ชื่อเดิมในฐาน', $this->findingFor($decisions, 'CATEGORY_CONFLICT')['stored_name']);
        $this->assertSame(
            'รหัสงบประมาณมีชื่อต่างจากไฟล์ต้นทาง (ชื่อในฐาน: ชื่อเดิมในฐาน)',
            $this->findingFor($decisions, 'CATEGORY_CONFLICT')['message']
        );
    }

    public function test_existing_child_with_a_different_name_is_a_conflict(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => 'งบบุคลากร'],
            self::CHILD => ['id' => 8, 'is_active' => true, 'name_th' => 'ชื่อเดิมในฐาน'],
        ]);

        $this->assertSame('CATEGORY_CONFLICT', $this->reasonFor($decisions, self::CHILD));
        $this->assertNull($this->plannedRow($decisions, self::CHILD));
        $this->assertSame('ชื่อเดิมในฐาน', $this->findingFor($decisions, 'CATEGORY_CONFLICT')['stored_name']);
    }

    public function test_category_context_without_a_stored_name_is_a_conflict(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true],
        ]);

        $this->assertSame('CATEGORY_CONFLICT', $this->reasonFor($decisions, self::PARENT));
        $this->assertSame('', $this->findingFor($decisions, 'CATEGORY_CONFLICT')['stored_name']);
    }

    public function test_category_with_an_empty_stored_name_reports_the_empty_name(): void
    {
        $decisions = $this->decisions([
            self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => ''],
        ]);

        $this->assertSame('CATEGORY_CONFLICT', $this->reasonFor($decisions, self::PARENT));
        $this->assertSame(
            'รหัสงบประมาณมีชื่อต่างจากไฟล์ต้นทาง (ชื่อในฐาน: )',
            $this->findingFor($decisions, 'CATEGORY_CONFLICT')['message']
        );
    }

    public function test_matching_activity_name_skips_and_keeps_stored_name(): void
    {
        $decisions = buildFiscalImportDecisions(
            $this->rows(),
            [
                'categories' => [],
                'activities' => [
                    self::ACTIVITY => [
                        'fiscal_year' => 2569,
                        'name_th' => 'กิจกรรมหลัก',
                        'is_active' => true,
                        'deleted_at' => null,
                    ],
                ],
            ],
            $this->config()
        );

        $planned = $this->plannedRow($decisions, self::ACTIVITY);
        $this->assertNotNull($planned);
        $this->assertSame('skip', $planned['action']);
        $this->assertSame('กิจกรรมหลัก', $planned['stored_name']);
        $this->assertSame(
            'SKIP activity ' . self::ACTIVITY . ' stored=กิจกรรมหลัก file=กิจกรรมหลัก',
            fiscalImportSkipReportLine($planned)
        );
    }

    public function test_preview_and_write_use_the_same_decision_set(): void
    {
        $context = [
            'categories' => [
                self::PARENT => ['id' => 7, 'is_active' => true, 'name_th' => 'งบบุคลากร'],
                self::CHILD => ['id' => 8, 'is_active' => true, 'name_th' => 'รายการปกติ'],
            ],
            'activities' => [
                self::ACTIVITY => ['fiscal_year' => 2569, 'name_th' => 'กิจกรรมหลัก', 'is_active' => true, 'deleted_at' => null],
            ],
        ];

        $preview = buildFiscalImportDecisions($this->rows(), $context, $this->config());
        $write = buildFiscalImportDecisions($this->rows(), $context, $this->config());

        $this->assertSame($preview['planned_rows'], $write['planned_rows']);
        $this->assertSame($preview['findings'], $write['findings']);
        $this->assertSame($preview['summary'], $write['summary']);
    }

    /** @param array<string,array{id:int,is_active:bool,name_th?:string}> $categories */
    private function decisions(array $categories): array
    {
        return buildFiscalImportDecisions(
            $this->rows(),
            ['categories' => $categories, 'activities' => []],
            $this->config()
        );
    }

    /** @return list<array<string,mixed>> */
    private function rows(): array
    {
        $fixture = require dirname(__DIR__, 2) . '/Fixtures/fiscal_import_rows.php';

        return $fixture['rows']();
    }

    /** @return array<string,mixed> */
    private function config(): array
    {
        $fixture = require dirname(__DIR__, 2) . '/Fixtures/fiscal_import_rows.php';

        return $fixture['config']();
    }

    /** @param array<string,mixed> $decisions */
    private function actionFor(array $decisions, string $code): ?string
    {
        foreach ($decisions['planned_rows'] as $row) {
            if ($row['code'] === $code) {
                return $row['action'];
            }
        }

        return null;
    }

    /** @param array<string,mixed> $decisions */
    private function plannedRow(array $decisions, string $code): ?array
    {
        foreach ($decisions['planned_rows'] as $row) {
            if ($row['code'] === $code) {
                return $row;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $decisions */
    private function reasonFor(array $decisions, string $code): ?string
    {
        foreach ($decisions['findings'] as $finding) {
            if ($finding['code'] === $code) {
                return $finding['reason_code'];
            }
        }

        foreach ($decisions['planned_rows'] as $row) {
            if ($row['code'] === $code) {
                return $row['reason_code'] ?? null;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $decisions */
    private function findingFor(array $decisions, string $reason): ?array
    {
        foreach ($decisions['findings'] as $finding) {
            if ($finding['reason_code'] === $reason) {
                return $finding;
            }
        }

        return null;
    }
}
