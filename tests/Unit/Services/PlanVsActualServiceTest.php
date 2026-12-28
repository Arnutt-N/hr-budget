<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\PlanVsActualService;
use PHPUnit\Framework\TestCase;

/**
 * Exercises PlanVsActualService + PlanVsActualRepository + the snapshot
 * readers together on an in-memory SQLite database: the plan side comes from
 * budget_line_items, the actual side from budget_monthly_snapshots, and the
 * service merges them on the canonical grain in PHP.
 */
final class PlanVsActualServiceTest extends TestCase
{
    use BudgetSnapshotFixture;

    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);

        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec("CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT, parent_id INTEGER, is_active INTEGER DEFAULT 1)");
        $this->pdo->exec("CREATE TABLE plans (id INTEGER PRIMARY KEY, name_th TEXT, activity_code TEXT)");
        $this->pdo->exec("CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)");
        $this->pdo->exec("CREATE TABLE activities (id INTEGER PRIMARY KEY, name_th TEXT)");
        $this->pdo->exec("CREATE TABLE expense_types (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)");
        $this->pdo->exec("CREATE TABLE budget_line_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fiscal_year INTEGER NOT NULL,
            plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
            ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER,
            allocated_pba REAL DEFAULT 0, source TEXT DEFAULT 'manual', deleted_at TEXT
        )");
        // RBAC tables for AccessScopeResolver::orgScopeFilter (scope tests below).
        $this->pdo->exec("CREATE TABLE user_access_grants (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, role_id INTEGER,
            scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
        )");
        $this->pdo->exec("CREATE TABLE roles (
            id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1
        )");
        $this->pdo->exec("CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)");
        $this->pdo->exec("CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT)");
        $this->pdo->exec("INSERT INTO roles (id, code, name_th, is_active) VALUES (10, 'viewer', 'ผู้ดู', 1)");
        $this->pdo->exec("INSERT INTO permissions (id, code) VALUES (10, 'report.view'), (11, 'budget.view')");
        $this->pdo->exec("INSERT INTO role_permissions (role_id, permission_id) VALUES (10, 10), (10, 11)");

        $this->seed();
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function service(): PlanVsActualService
    {
        return new PlanVsActualService();
    }

    /**
     * fy 2570 plan side: grain A (org 1, expense 1) = 1,000 computed + 200
     * manual; grain B (org 2, expense 2) = 500 manual; one soft-deleted row.
     * fy 2569 has one plan grain for the org_only case.
     */
    private function seed(): void
    {
        $this->pdo->exec("INSERT INTO organizations (id, name_th, parent_id) VALUES
            (1, 'กองการเจ้าหน้าที่', NULL), (2, 'กองคลัง', NULL)");
        $this->pdo->exec("INSERT INTO plans (id, name_th, activity_code) VALUES
            (1, 'แผนงานพัฒนากำลังคน', '16002690001800000')");
        $this->pdo->exec("INSERT INTO projects (id, name_th, fiscal_code) VALUES
            (1, 'โครงการอบรม', '16002070012001000001')");
        $this->pdo->exec("INSERT INTO activities (id, name_th) VALUES (1, 'อบรมเชิงปฏิบัติการ')");
        $this->pdo->exec("INSERT INTO expense_types (id, name_th, fiscal_code) VALUES
            (1, 'งบบุคลากร', '010'), (2, 'งบดำเนินงาน', '020')");
        $this->pdo->exec("INSERT INTO budget_line_items
            (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
             ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
            (2570, 1, 1, 1, 1, 10, 11, 12, 1, 1000, 'computed', NULL),
            (2570, 1, 1, 1, 1, 10, 11, 12, 1,  200, 'manual',   NULL),
            (2570, 1, 1, 1, 2, 10, 11,  2, NULL, 500, 'manual',  NULL),
            (2570, 1, 1, 1, 1, 10, 11, 12, 1,  999, 'manual', '2027-01-01'),
            (2569, 1, 1, 1, 1, 10, 11, 12, 1, 1000, 'computed', NULL)");
    }

    /** Activity-grained snapshots: grain A has two close dates; e2 is an orphan actual. */
    private function seedActivitySnapshots(): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2026-12-31', 'fiscal_month' => 12,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 900, 'transfer' => 100, 'disbursed' => 100,
            'po_commitment' => 50, 'pending' => 10, 'remaining' => 790,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-03-31', 'fiscal_month' => 3,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 900, 'transfer' => 100, 'disbursed' => 250,
            'po_commitment' => 50, 'pending' => 10, 'remaining' => 790,
        ]);
        // No matching plan grain in org 1 -> an unmatched actual row.
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-03-31', 'fiscal_month' => 3,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 2,
            'allocated_received' => 400, 'disbursed' => 40, 'remaining' => 360,
        ]);
    }

    private function seedOrgTotal(int $fiscalYear = 2569): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => $fiscalYear,
            'snapshot_scope' => 'org_total', 'snapshot_date' => '2026-09-30',
            'allocated_received' => 5000, 'transfer' => 500, 'disbursed' => 2000,
            'po_commitment' => 300, 'pending' => 100, 'remaining' => 1600,
        ]);
    }

    /** @test */
    public function plan_rows_exclude_inactive_and_unassigned_orgs(): void
    {
        $this->pdo->exec("INSERT INTO organizations (id, name_th, parent_id, is_active) VALUES (99, 'หน่วยยกเลิก', NULL, 0)");
        $this->pdo->exec("INSERT INTO budget_line_items
            (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
             ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
            (2573, 1, 1, 1, 1, 10, 11, 12, 1, 1000, 'manual', NULL),
            (2573, 1, 1, 1, 1, 10, 11, 12, 99, 700, 'manual', NULL),
            (2573, 1, 1, 1, 2, NULL, NULL, NULL, NULL, 300, 'manual', NULL),
            (2573, 1, 1, 1, 2, 10, 11, 2, NULL, 500, 'manual', NULL)");

        $rows = (new \App\Repositories\PlanVsActualRepository())->planRows(2573);

        $amounts = [];
        foreach ($rows as $row) {
            $amounts[(int) $row['organization_id']] = (float) $row['plan_allocated_pba'];
        }
        $this->assertSame([1 => 1000.0, 2 => 500.0], $amounts);
    }

    /** @test */
    public function activity_snapshots_merge_with_plan_rows_on_the_canonical_grain(): void
    {
        $this->seedActivitySnapshots();

        $report = $this->service()->summary(2570);
        $this->assertNotNull($report);

        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame('activity', $report['granularity']);
        $this->assertSame('2027-03-31', $report['as_of_date']);
        $this->assertSame('all', $report['scope']);

        // grain A (org 1 / expense 1) matched; grain B (org 2 / expense 2) has
        // no actual; the org 1 / expense 2 snapshot has no plan.
        $this->assertCount(3, $report['rows']);
        $this->assertSame(1, $report['summary']['unmatched_plan_count']);
        $this->assertSame(1, $report['summary']['unmatched_actual_count']);

        $matched = $report['rows'][0];
        $this->assertSame(1, $matched['organization_id']);
        $this->assertSame('กองการเจ้าหน้าที่', $matched['org_name']);
        $this->assertSame('แผนงานพัฒนากำลังคน', $matched['plan_name']);
        $this->assertSame('16002690001800000', $matched['plan_activity_code']);
        $this->assertSame('โครงการอบรม', $matched['project_name']);
        $this->assertSame('16002070012001000001', $matched['project_fiscal_code']);
        $this->assertSame('อบรมเชิงปฏิบัติการ', $matched['activity_name']);
        $this->assertSame('งบบุคลากร', $matched['expense_type_name']);
        $this->assertTrue($matched['has_plan']);
        $this->assertTrue($matched['has_actual']);
        $this->assertSame(1200.0, $matched['plan_allocated_pba']);
        $this->assertSame(1000.0, $matched['plan_computed_pba']);
        $this->assertSame(200.0, $matched['plan_manual_pba']);
        $this->assertSame(900.0, $matched['allocated_received']);
        $this->assertSame(100.0, $matched['transfer']);
        $this->assertSame(250.0, $matched['disbursed']); // latest YTD, not 100+250
        $this->assertSame(50.0, $matched['po_commitment']);
        $this->assertSame(10.0, $matched['pending']);
        $this->assertSame(310.0, $matched['actual_total_used']);
        $this->assertSame(-300.0, $matched['plan_vs_received_diff']);
        $this->assertSame(20.8, $matched['plan_execution_pct']); // 250 / 1200
        $this->assertSame(31.0, $matched['net_execution_pct']);  // 310 / 1000
    }

    /** @test */
    public function summary_sums_both_sides_and_keeps_the_source_split(): void
    {
        $this->seedActivitySnapshots();

        $summary = $this->service()->summary(2570)['summary'];

        $this->assertSame(1700.0, $summary['plan_allocated_pba']);
        $this->assertSame(1000.0, $summary['plan_computed_pba']);
        $this->assertSame(700.0, $summary['plan_manual_pba']);
        $this->assertSame(1300.0, $summary['allocated_received']);
        $this->assertSame(100.0, $summary['transfer']);
        $this->assertSame(290.0, $summary['disbursed']);
        $this->assertSame(50.0, $summary['po_commitment']);
        $this->assertSame(10.0, $summary['pending']);
        $this->assertSame(350.0, $summary['actual_total_used']);
        $this->assertSame(-400.0, $summary['plan_vs_received_diff']);
        $this->assertSame(17.1, $summary['plan_execution_pct']);
        $this->assertSame(25.0, $summary['net_execution_pct']);
        $this->assertSame(3, $summary['row_count']);
        $this->assertSame(1, $summary['unmatched_plan_count']);
        $this->assertSame(1, $summary['unmatched_actual_count']);
    }

    /** @test */
    public function as_of_date_bounds_the_actual_side(): void
    {
        $this->seedActivitySnapshots();

        $report = $this->service()->summary(2570, null, null, '2026-12-31');

        $this->assertSame('2026-12-31', $report['as_of_date']);
        $this->assertSame(100.0, $report['rows'][0]['disbursed']);
        $this->assertSame(8.3, $report['rows'][0]['plan_execution_pct']); // 100 / 1200
    }

    /** @test */
    public function plan_only_year_reports_org_only_granularity_with_org_totals(): void
    {
        $this->seedOrgTotal(2569);

        $report = $this->service()->summary(2569);

        $this->assertSame('org_only', $report['granularity']);
        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame('2026-09-30', $report['as_of_date']);
        $this->assertCount(1, $report['rows']);
        $this->assertTrue($report['rows'][0]['has_plan']);
        $this->assertFalse($report['rows'][0]['has_actual']);
        $this->assertSame(0.0, $report['rows'][0]['disbursed']);

        $summary = $report['summary'];
        $this->assertSame(1000.0, $summary['plan_allocated_pba']);
        $this->assertSame(5000.0, $summary['allocated_received']);
        $this->assertSame(2000.0, $summary['disbursed']);
        $this->assertSame(300.0, $summary['po_commitment']);
        $this->assertSame(2400.0, $summary['actual_total_used']);
        $this->assertSame(4000.0, $summary['plan_vs_received_diff']);
        $this->assertSame(200.0, $summary['plan_execution_pct']);
        $this->assertSame(43.6, $summary['net_execution_pct']); // 2400 / 5500
        $this->assertSame(1, $summary['unmatched_plan_count']);
        $this->assertSame(0, $summary['unmatched_actual_count']);
    }

    /** @test */
    public function year_without_snapshots_reports_the_none_source(): void
    {
        $report = $this->service()->summary(2570);

        $this->assertSame('org_only', $report['granularity']);
        $this->assertSame('none', $report['data_source']);
        $this->assertNull($report['as_of_date']);
        $this->assertSame(0.0, $report['summary']['allocated_received']);
        $this->assertSame(2, $report['summary']['unmatched_plan_count']);
    }

    /** @test */
    public function explicit_org_narrows_plan_rows_for_an_unrestricted_caller(): void
    {
        $report = $this->service()->summary(2570, 2);

        $this->assertNotNull($report);
        $this->assertCount(1, $report['rows']);
        $this->assertSame(2, $report['rows'][0]['organization_id']);
        $this->assertSame(500.0, $report['summary']['plan_allocated_pba']);
        $this->assertSame('org_only', $report['granularity']);
    }

    /** @test */
    public function org_only_year_suppresses_per_activity_rate_but_keeps_summary_rate(): void
    {
        $this->seedOrgTotal(2569);

        $report = $this->service()->summary(2569);

        $this->assertTrue($report['rows'][0]['rate_suppressed']);
        $this->assertSame('unavailable', $report['rows'][0]['plan_execution_pct_status']);
        $this->assertSame('unavailable', $report['rows'][0]['net_execution_pct_status']);
        $this->assertSame('ok', $report['summary']['plan_execution_pct_status']);
        $this->assertSame('org_only', $report['grain']);
        $this->assertSame('ทุกหน่วยงาน', $report['organization_label']);
    }

    /** @test */
    public function org_only_year_without_plan_amounts_takes_the_act_budget_from_the_report(): void
    {
        $this->pdo->exec('UPDATE budget_line_items SET allocated_pba = 0 WHERE fiscal_year = 2569');
        $this->seedOrgTotal(2569);
        $this->pdo->exec('UPDATE budget_monthly_snapshots SET allocated_pba = 8000 WHERE fiscal_year = 2569');

        $report = $this->service()->summary(2569);

        $this->assertSame(8000.0, $report['summary']['plan_allocated_pba']);
        $this->assertSame('report', $report['summary']['plan_pba_source']);
        $this->assertSame(-3000.0, $report['summary']['plan_vs_received_diff']);
        $this->assertSame(25.0, $report['summary']['plan_execution_pct']); // 2000 / 8000
        $this->assertSame('ok', $report['summary']['plan_execution_pct_status']);
        // The report has no per-activity act budget, so the rows stay at zero.
        $this->assertSame(0.0, $report['rows'][0]['plan_allocated_pba']);
    }

    /** @test */
    public function plan_amounts_win_over_the_act_budget_of_the_report(): void
    {
        $this->seedOrgTotal(2569);
        $this->pdo->exec('UPDATE budget_monthly_snapshots SET allocated_pba = 8000 WHERE fiscal_year = 2569');

        $summary = $this->service()->summary(2569)['summary'];

        $this->assertSame(1000.0, $summary['plan_allocated_pba']);
        $this->assertSame('plan', $summary['plan_pba_source']);
    }

    /** @test */
    public function no_act_budget_on_either_side_stays_zero_and_unavailable(): void
    {
        $this->pdo->exec('UPDATE budget_line_items SET allocated_pba = 0 WHERE fiscal_year = 2569');
        $this->seedOrgTotal(2569);
        $this->pdo->exec('UPDATE budget_monthly_snapshots SET allocated_pba = 0 WHERE fiscal_year = 2569');

        $summary = $this->service()->summary(2569)['summary'];

        $this->assertSame(0.0, $summary['plan_allocated_pba']);
        $this->assertSame('plan', $summary['plan_pba_source']);
        $this->assertSame('unavailable', $summary['plan_execution_pct_status']);
    }

    /** @test */
    public function zero_plan_denominator_marks_row_percent_unavailable(): void
    {
        $this->pdo->exec("INSERT INTO budget_line_items
            (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
             ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
            (2571, 1, 1, 1, 1, 10, 11, 12, 1, 0, 'manual', NULL)");
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2571, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-03-31', 'fiscal_month' => 3,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 0, 'disbursed' => 5, 'remaining' => -5,
        ]);

        $report = $this->service()->summary(2571);

        $this->assertSame('unavailable', $report['rows'][0]['plan_execution_pct_status']);
        $this->assertSame('unavailable', $report['rows'][0]['net_execution_pct_status']);
        $this->assertTrue($report['rows'][0]['remaining_negative']);
        $this->assertSame(-5.0, $report['rows'][0]['remaining']);
    }

    /** @test */
    public function tiny_positive_row_percent_is_below_threshold(): void
    {
        $this->pdo->exec("INSERT INTO budget_line_items
            (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
             ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
            (2571, 1, 1, 1, 1, 10, 11, 12, 1, 1000000, 'manual', NULL)");
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2571, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-03-31', 'fiscal_month' => 3,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 1000000, 'disbursed' => 1, 'remaining' => 999999,
        ]);

        $report = $this->service()->summary(2571);

        $this->assertSame('below_threshold', $report['rows'][0]['plan_execution_pct_status']);
        $this->assertSame('below_threshold', $report['rows'][0]['net_execution_pct_status']);
    }

    /** @test */
    public function hierarchy_nests_plan_project_activity_and_expense_type(): void
    {
        $this->seedActivitySnapshots();

        $hierarchy = $this->service()->hierarchy(2570);

        $this->assertNotNull($hierarchy);
        $this->assertCount(1, $hierarchy['plans']);

        $plan = $hierarchy['plans'][0];
        $this->assertSame(1, $plan['plan_id']);
        $this->assertSame('แผนงานพัฒนากำลังคน', $plan['plan_name']);
        $this->assertSame(1700.0, $plan['plan_allocated_pba']);
        $this->assertSame(1300.0, $plan['allocated_received']);
        $this->assertSame(17.1, $plan['plan_execution_pct']);

        $this->assertCount(1, $plan['projects']);
        $project = $plan['projects'][0];
        $this->assertSame('โครงการอบรม', $project['project_name']);
        $this->assertSame(1700.0, $project['plan_allocated_pba']);

        $this->assertCount(1, $project['activities']);
        $activity = $project['activities'][0];
        $this->assertSame('อบรมเชิงปฏิบัติการ', $activity['activity_name']);
        $this->assertSame(1700.0, $activity['plan_allocated_pba']);

        // e1 is one merged grain; e2 has two rows (the org-2 plan grain and
        // the org-1 orphan actual), and the tree keeps them apart by grain
        // while aggregating their money at the activity level.
        $this->assertCount(3, $activity['expense_types']);
        $leaf = $activity['expense_types'][0]; // e1 has the largest plan amount
        $this->assertSame('งบบุคลากร', $leaf['expense_type_name']);
        $this->assertSame(1200.0, $leaf['plan_allocated_pba']);
        $this->assertSame(250.0, $leaf['disbursed']);
        $this->assertSame('งบดำเนินงาน', $activity['expense_types'][1]['expense_type_name']);
        $this->assertSame(500.0, $activity['expense_types'][1]['plan_allocated_pba']);
        $this->assertSame(400.0, $activity['expense_types'][2]['allocated_received']);
    }

    /** @test */
    public function hierarchy_plan_filter_never_claims_org_wide_totals(): void
    {
        // F7: in org_only mode (no activity_item snapshots) a plan-filtered
        // hierarchy must not present org-wide totals as the plan's own.
        $this->assertNotNull($this->service()->hierarchy(2570, null, 999));
        $hierarchy = $this->service()->hierarchy(2570, null, 999);

        $this->assertNotNull($hierarchy);
        $this->assertSame([], $hierarchy['plans']);
        $this->assertSame(0.0, $hierarchy['summary']['allocated_received']);
        $this->assertSame('none', $hierarchy['data_source']);
    }

    /** @test */
    public function hierarchy_filters_by_plan_and_denies_foreign_orgs(): void
    {
        $this->seedActivitySnapshots();

        $this->assertSame([], $this->service()->hierarchy(2570, null, 999)['plans']);

        $user = $this->scopedUser(1);
        $this->assertNull($this->service()->hierarchy(2570, 2, null, $user));
    }

    // ---- RBAC org scoping ----

    private int $nextUserId = 100;

    /** Synthetic authenticated user with one organization-scope grant. */
    private function scopedUser(int $orgId): array
    {
        $userId = $this->nextUserId++;
        Database::insert('user_access_grants', [
            'user_id' => $userId,
            'role_id' => 10,
            'scope_type' => 'organization',
            'scope_ref_id' => $orgId,
            'is_active' => 1,
        ]);

        return ['id' => $userId, 'role' => 'viewer'];
    }

    /** @test */
    public function scoped_viewer_sees_only_the_granted_org(): void
    {
        $this->seedActivitySnapshots();
        $user = $this->scopedUser(1);

        $report = $this->service()->summary(2570, null, $user);

        $this->assertNotNull($report);
        $this->assertSame('subtree', $report['scope']);
        $this->assertCount(2, $report['rows']); // org 2's plan grain excluded
        $this->assertSame(1200.0, $report['summary']['plan_allocated_pba']);
        $this->assertSame(0, $report['summary']['unmatched_plan_count']);
        $this->assertSame(1, $report['summary']['unmatched_actual_count']);
    }

    /** @test */
    public function scoped_viewer_is_denied_a_foreign_org(): void
    {
        $user = $this->scopedUser(1);

        $this->assertNull($this->service()->summary(2570, 2, $user));
    }

    /** @test */
    public function user_with_no_grants_is_denied_entirely(): void
    {
        $this->assertNull($this->service()->summary(2570, null, ['id' => 555, 'role' => 'viewer']));
    }

    /** @test */
    public function admin_user_sees_every_org(): void
    {
        $report = $this->service()->summary(2570, null, ['id' => 1, 'role' => 'admin']);

        $this->assertNotNull($report);
        $this->assertSame('all', $report['scope']);
        $this->assertSame(1700.0, $report['summary']['plan_allocated_pba']);
    }

    /** @test */
    public function filters_summary_and_hierarchy_to_multiple_orgs(): void
    {
        $this->seedActivitySnapshots();

        $summary = $this->service()->summary(2570, [1, 2], ['id' => 1, 'role' => 'admin']);
        $hierarchy = $this->service()->hierarchy(2570, [1, 2], null, ['id' => 1, 'role' => 'admin']);

        $this->assertNotNull($summary);
        $this->assertNotNull($hierarchy);
        $this->assertNull($summary['organization_id']);
        $this->assertSame([1, 2], $summary['organization_ids']);
        $this->assertSame('หน่วยงานที่เลือก (2 หน่วยงาน)', $summary['organization_label']);
        $this->assertSame(1700.0, $summary['summary']['plan_allocated_pba']);
        $this->assertSame([1, 2], $hierarchy['organization_ids']);
        $this->assertSame('หน่วยงานที่เลือก (2 หน่วยงาน)', $hierarchy['organization_label']);
    }

    /** @test */
    public function scoped_viewer_is_denied_when_any_requested_org_is_outside_scope(): void
    {
        $user = $this->scopedUser(1);

        $this->assertNull($this->service()->summary(2570, [1, 2], $user));
        $this->assertNull($this->service()->hierarchy(2570, [1, 2], null, $user));
    }
}
