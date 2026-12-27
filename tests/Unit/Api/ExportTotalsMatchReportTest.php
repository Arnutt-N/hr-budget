<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use App\Api\Controllers\PlanVsActualController;
use App\Core\Database;
use App\Services\BudgetExecutionService;
use App\Services\PlanVsActualService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Services\BudgetSnapshotFixture;

/**
 * The xlsx export must carry the same totals as the API report under the same
 * filters, for a snapshot year and a tracking year, and must state the source
 * the report resolved to.
 */
final class ExportTotalsMatchReportTest extends TestCase
{
    use BudgetSnapshotFixture;

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);

        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT, parent_id INTEGER, is_active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)');
        $this->pdo->exec('CREATE TABLE activities (id INTEGER PRIMARY KEY, project_id INTEGER, name_th TEXT)');
        $this->pdo->exec('CREATE TABLE plans (id INTEGER PRIMARY KEY, name_th TEXT, activity_code TEXT)');
        $this->pdo->exec('CREATE TABLE expense_types (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)');
        $this->pdo->exec("CREATE TABLE disbursement_sessions (
            id INTEGER PRIMARY KEY, organization_id INTEGER, fiscal_year INTEGER, record_month INTEGER
        )");
        $this->pdo->exec('CREATE TABLE disbursement_records (
            id INTEGER PRIMARY KEY, session_id INTEGER, activity_id INTEGER
        )');
        $this->pdo->exec("CREATE TABLE budget_trackings (
            id INTEGER PRIMARY KEY, disbursement_record_id INTEGER,
            allocated REAL, transfer REAL, disbursed REAL, po REAL, pending REAL
        )");
        $this->pdo->exec("CREATE TABLE budget_line_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fiscal_year INTEGER NOT NULL,
            plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
            ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER,
            allocated_pba REAL DEFAULT 0, source TEXT DEFAULT 'manual', deleted_at TEXT
        )");
        $this->pdo->exec('CREATE TABLE user_access_grants (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, role_id INTEGER,
            scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
        )');
        $this->pdo->exec('CREATE TABLE roles (
            id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1
        )');
        $this->pdo->exec('CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)');
        $this->pdo->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT)');

        $this->pdo->exec("INSERT INTO organizations (id, name_th, parent_id) VALUES
            (1, 'กองการเจ้าหน้าที่', NULL), (2, 'กองคลัง', NULL)");
        $this->pdo->exec("INSERT INTO projects (id, name_th, fiscal_code) VALUES
            (1, 'โครงการพัฒนาบุคลากร', '16002070012001000001'),
            (2, 'โครงการสวัสดิการ', '16002070012001000002')");
        $this->pdo->exec("INSERT INTO activities (id, project_id, name_th) VALUES
            (1, 1, 'อบรม'), (2, 1, 'สัมมนา'), (3, 2, 'ตรวจสุขภาพ')");
        $this->pdo->exec("INSERT INTO plans (id, name_th, activity_code) VALUES
            (1, 'แผนงานพัฒนากำลังคน', '16002690001800000')");
        $this->pdo->exec("INSERT INTO expense_types (id, name_th, fiscal_code) VALUES
            (1, 'งบบุคลากร', '010')");
        $this->pdo->exec("INSERT INTO budget_line_items
            (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
             ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
            (2570, 1, 1, 1, 1, 10, 11, 12, 1, 1200, 'manual', NULL)");

        // Tracking year 2569: two orgs, two projects.
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES
            (1, 1, 2569, 11), (2, 1, 2569, 2), (3, 2, 2569, 5)");
        $this->pdo->exec("INSERT INTO disbursement_records (id, session_id, activity_id) VALUES
            (1, 1, 1), (2, 2, 2), (3, 3, 3)");
        $this->pdo->exec("INSERT INTO budget_trackings
            (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES
            (1, 1, 1000, 100, 200, 50, 30),
            (2, 2, 2000, 0,   500, 0,  0),
            (3, 3, 800,  0,   300, 20, 10)");

        // Snapshot year 2570: activity_item rows at two close dates.
        foreach (['2026-12-31' => 100, '2027-03-31' => 250] as $date => $disbursed) {
            $this->seedSnapshot($this->pdo, [
                'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
                'snapshot_date' => $date, 'fiscal_month' => (int) substr($date, 5, 2),
                'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
                'allocated_pba' => 900, 'allocated_received' => 1000,
                'act_returned' => -20, 'transfer' => 100,
                'disbursed' => $disbursed, 'po_commitment' => 50, 'pending' => 10,
                'remaining' => 1000 - 20 + 100 - $disbursed - 60,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_budget_execution_snapshot_export_totals_equal_report_stats(): void
    {
        $report = (new BudgetExecutionService())->report(2570, null);
        $this->assertSame('snapshot', $report['data_source']);

        $sheet = $this->budgetExecutionSheet(2570, null);
        $totals = $this->sumColumns($sheet, [
            'B' => 'allocated_pba', 'F' => 'allocated', 'G' => 'act_returned', 'H' => 'transfer',
            'I' => 'total_budget', 'J' => 'disbursed', 'K' => 'po',
            'L' => 'pending', 'M' => 'total_used', 'N' => 'remaining',
        ]);
        $stats = $report['stats'];

        $this->assertEqualsWithDelta($stats['allocated_pba'], $totals['allocated_pba'], 1e-6);
        $this->assertNotSame(0.0, $stats['act_returned']);
        $this->assertEqualsWithDelta($stats['act_returned'], $totals['act_returned'], 1e-6);
        $this->assertEqualsWithDelta($stats['allocated'], $totals['allocated'], 1e-6);
        $this->assertEqualsWithDelta($stats['transfer'], $totals['transfer'], 1e-6);
        $this->assertEqualsWithDelta($stats['total_budget'], $totals['total_budget'], 1e-6);
        $this->assertEqualsWithDelta($stats['disbursed'], $totals['disbursed'], 1e-6);
        $this->assertEqualsWithDelta($stats['po'], $totals['po'], 1e-6);
        $this->assertEqualsWithDelta($stats['pending'], $totals['pending'], 1e-6);
        $this->assertEqualsWithDelta($stats['total_used'], $totals['total_used'], 1e-6);
        $this->assertEqualsWithDelta($stats['remaining'], $totals['remaining'], 1e-6);
        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลสะสมจาก snapshot ณ วันที่ 31 มี.ค. 2570',
            $sheet->getCell('A1')->getValue()
        );
    }

    public function test_budget_execution_tracking_export_totals_equal_report_stats(): void
    {
        $report = (new BudgetExecutionService())->report(2569, null);
        $this->assertSame('tracking', $report['data_source']);

        $sheet = $this->budgetExecutionSheet(2569, null);
        $totals = $this->sumColumns($sheet, [
            'F' => 'allocated', 'H' => 'transfer', 'I' => 'total_budget',
            'J' => 'disbursed', 'K' => 'po', 'L' => 'pending',
            'M' => 'total_used', 'N' => 'remaining',
        ]);
        $stats = $report['stats'];

        $this->assertEqualsWithDelta($stats['allocated'], $totals['allocated'], 1e-6);
        $this->assertEqualsWithDelta($stats['transfer'], $totals['transfer'], 1e-6);
        $this->assertEqualsWithDelta($stats['total_budget'], $totals['total_budget'], 1e-6);
        $this->assertEqualsWithDelta($stats['disbursed'], $totals['disbursed'], 1e-6);
        $this->assertEqualsWithDelta($stats['po'], $totals['po'], 1e-6);
        $this->assertEqualsWithDelta($stats['pending'], $totals['pending'], 1e-6);
        $this->assertEqualsWithDelta($stats['total_used'], $totals['total_used'], 1e-6);
        $this->assertEqualsWithDelta($stats['remaining'], $totals['remaining'], 1e-6);
        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลจากบันทึกการเบิกจ่ายรายเดือน',
            $sheet->getCell('A1')->getValue()
        );
    }

    public function test_plan_vs_actual_snapshot_export_totals_equal_report_summary(): void
    {
        $report = (new PlanVsActualService())->summary(2570);
        $this->assertSame('snapshot', $report['data_source']);

        $sheet = $this->planVsActualSheet($report);
        $totals = $this->sumColumns($sheet, [
            'H' => 'plan_allocated_pba', 'K' => 'allocated_received', 'L' => 'transfer',
            'M' => 'disbursed', 'N' => 'po_commitment', 'O' => 'pending',
            'P' => 'actual_total_used',
        ]);
        $summary = $report['summary'];

        $this->assertEqualsWithDelta($summary['plan_allocated_pba'], $totals['plan_allocated_pba'], 1e-6);
        $this->assertEqualsWithDelta($summary['allocated_received'], $totals['allocated_received'], 1e-6);
        $this->assertEqualsWithDelta($summary['transfer'], $totals['transfer'], 1e-6);
        $this->assertEqualsWithDelta($summary['disbursed'], $totals['disbursed'], 1e-6);
        $this->assertEqualsWithDelta($summary['po_commitment'], $totals['po_commitment'], 1e-6);
        $this->assertEqualsWithDelta($summary['pending'], $totals['pending'], 1e-6);
        $this->assertEqualsWithDelta($summary['actual_total_used'], $totals['actual_total_used'], 1e-6);
        $this->assertSame(
            'แหล่งข้อมูล: ข้อมูลสะสมจาก snapshot ณ วันที่ 31 มี.ค. 2570',
            $sheet->getCell('A1')->getValue()
        );
    }

    public function test_plan_vs_actual_none_source_export_states_missing_snapshots(): void
    {
        $report = (new PlanVsActualService())->summary(2569);
        $this->assertSame('none', $report['data_source']);

        $sheet = $this->planVsActualSheet($report);

        $this->assertSame('แหล่งข้อมูล: ยังไม่มีผลเบิกจ่ายสะสม', $sheet->getCell('A1')->getValue());
    }

    private function budgetExecutionSheet(int $fiscalYear, ?int $orgId): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $export = (new BudgetExecutionService())->exportReport($fiscalYear, $orgId);
        $this->assertNotNull($export);
        $method = new \ReflectionMethod(BudgetExecutionController::class, 'buildSpreadsheet');
        $sheet = $method->invoke(
            new BudgetExecutionController(),
            $export['rows'],
            $fiscalYear,
            $export['data_source'],
            $export['as_of_date'],
        )->getActiveSheet();
        $this->assertSame('Budget Execution', $sheet->getTitle());

        return $sheet;
    }

    /** @param array<string,mixed> $report */
    private function planVsActualSheet(array $report): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $method = new \ReflectionMethod(PlanVsActualController::class, 'buildSpreadsheet');
        $sheet = $method->invoke(
            new PlanVsActualController(),
            $report['rows'],
            $report['fiscal_year'],
            $report['data_source'],
            $report['as_of_date'],
            $report['granularity'],
        )->getActiveSheet();
        $this->assertSame('Plan vs Actual', $sheet->getTitle());

        return $sheet;
    }

    /**
     * Sum numeric cells from row 3 down for each column => key mapping.
     *
     * @param array<string,string> $columns
     * @return array<string,float>
     */
    private function sumColumns(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $columns): array
    {
        $totals = array_fill_keys(array_values($columns), 0.0);
        $highestRow = $sheet->getHighestDataRow();
        $this->assertGreaterThanOrEqual(3, $highestRow, 'export has at least one data row');

        for ($row = 3; $row <= $highestRow; $row++) {
            foreach ($columns as $col => $key) {
                $totals[$key] += (float) $sheet->getCell($col . $row)->getValue();
            }
        }

        return $totals;
    }
}
