<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\BudgetExecutionService;
use PHPUnit\Framework\TestCase;

/**
 * Exercises BudgetExecutionService + BudgetExecutionRepository together against
 * an in-memory SQLite database seeded with the full disbursement chain
 * (organizations → projects → activities → sessions → records → trackings).
 */
final class BudgetExecutionServiceTest extends TestCase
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
        $this->pdo->exec("CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT)");
        $this->pdo->exec("CREATE TABLE activities (id INTEGER PRIMARY KEY, project_id INTEGER, name_th TEXT)");
        $this->pdo->exec("CREATE TABLE disbursement_sessions (
            id INTEGER PRIMARY KEY, organization_id INTEGER, fiscal_year INTEGER, record_month INTEGER
        )");
        $this->pdo->exec("CREATE TABLE disbursement_records (
            id INTEGER PRIMARY KEY, session_id INTEGER, activity_id INTEGER
        )");
        $this->pdo->exec("CREATE TABLE budget_trackings (
            id INTEGER PRIMARY KEY, disbursement_record_id INTEGER,
            allocated REAL, transfer REAL, disbursed REAL, po REAL, pending REAL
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
        $this->pdo->exec("INSERT INTO permissions (id, code) VALUES (10, 'request.view'), (11, 'budget.view')");
        $this->pdo->exec("INSERT INTO role_permissions (role_id, permission_id) VALUES (10, 10), (10, 11)");

        $this->seed();
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function service(): BudgetExecutionService
    {
        return new BudgetExecutionService();
    }

    /**
     * Two orgs, two projects (project 1 has activities 1+2, project 2 has
     * activity 3), trackings spread across quarters and two fiscal years.
     */
    private function seed(): void
    {
        $this->pdo->exec("INSERT INTO organizations (id, name_th, parent_id) VALUES
            (1, 'กองการเจ้าหน้าที่', NULL), (2, 'กองคลัง', NULL)");
        $this->pdo->exec("INSERT INTO projects (id, name_th) VALUES
            (1, 'โครงการพัฒนาบุคลากร'), (2, 'โครงการสวัสดิการ')");
        $this->pdo->exec("INSERT INTO activities (id, project_id, name_th) VALUES
            (1, 1, 'อบรม'), (2, 1, 'สัมมนา'), (3, 2, 'ตรวจสุขภาพ')");

        // (id, org, fiscal_year, record_month)
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES
            (1, 1, 2569, 11),  -- Q1 (Oct-Dec)
            (2, 1, 2569, 2),   -- Q2 (Jan-Mar)
            (3, 2, 2569, 5),   -- Q3 (Apr-Jun)
            (4, 1, 2568, 11)");

        // (id, session, activity)
        $this->pdo->exec("INSERT INTO disbursement_records (id, session_id, activity_id) VALUES
            (1, 1, 1), (2, 2, 2), (3, 3, 3), (4, 4, 1)");

        // (id, record, allocated, transfer, disbursed, po, pending)
        $this->pdo->exec("INSERT INTO budget_trackings
            (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES
            (1, 1, 1000, 100, 200, 50, 30),
            (2, 2, 2000, 0,   500, 0,  0),
            (3, 3, 800,  0,   300, 20, 10),
            (4, 4, 999,  0,   111, 0,  0)");
    }

    /**
     * Four activity_item quarter-end snapshots for org 1 / activity 1,
     * cumulative disbursed 100 → 250 → 400 → 500 (fy 2570, no trackings).
     */
    private function seedActivitySnapshots(): void
    {
        $ytd = ['2026-12-31' => 100, '2027-03-31' => 250, '2027-06-30' => 400, '2027-09-30' => 500];
        foreach ($ytd as $date => $disbursed) {
            $this->seedSnapshot($this->pdo, [
                'organization_id' => 1,
                'fiscal_year' => 2570,
                'snapshot_scope' => 'activity_item',
                'snapshot_date' => $date,
                'fiscal_month' => (int) substr($date, 5, 2),
                'project_id' => 1,
                'activity_id' => 1,
                'allocated_pba' => 900,
                'allocated_received' => 1000,
                'disbursed' => $disbursed,
                'remaining' => 1000 - $disbursed,
            ]);
        }
    }

    /** @test */
    public function grand_total_stats_equal_sum_of_projects(): void
    {
        $report = $this->service()->report(2569, null);
        $stats = $report['stats'];

        $this->assertSame(3800.0, $stats['allocated']);
        $this->assertSame(100.0, $stats['transfer']);
        $this->assertSame(3900.0, $stats['total_budget']);
        $this->assertSame(1000.0, $stats['disbursed']);
        $this->assertSame(70.0, $stats['po']);
        $this->assertSame(40.0, $stats['pending']);
        $this->assertSame(1110.0, $stats['total_used']);
        $this->assertSame(2790.0, $stats['remaining']);
        $this->assertSame(28.5, $stats['used_percent']);

        // stats really are the sum of the project rows
        $sumAllocated = array_sum(array_column($report['projects'], 'allocated'));
        $this->assertSame($stats['allocated'], $sumAllocated);
    }

    /** @test */
    public function projects_are_sorted_by_allocated_desc_with_nested_activities(): void
    {
        $projects = $this->service()->report(2569, null)['projects'];

        $this->assertCount(2, $projects);
        $this->assertSame('โครงการพัฒนาบุคลากร', $projects[0]['project_name']);
        $this->assertSame(3000.0, $projects[0]['allocated']);
        $this->assertCount(2, $projects[0]['activities']);
        $this->assertSame('โครงการสวัสดิการ', $projects[1]['project_name']);
        $this->assertCount(1, $projects[1]['activities']);
    }

    /** @test */
    public function quarterly_disbursed_is_bucketed_by_fiscal_month(): void
    {
        $project1 = $this->service()->report(2569, null)['projects'][0];

        // activity 1 disbursed 200 in month 11 (Q1); activity 2 disbursed 500 in month 2 (Q2)
        $this->assertSame(200.0, $project1['q1']);
        $this->assertSame(500.0, $project1['q2']);
        $this->assertSame(0.0, $project1['q3']);
        $this->assertSame(0.0, $project1['q4']);
    }

    /** @test */
    public function project_derived_fields_are_correct(): void
    {
        $project2 = $this->service()->report(2569, null)['projects'][1];

        $this->assertSame(800.0, $project2['net_budget']);
        $this->assertSame(330.0, $project2['total_used']); // 300 + 20 + 10
        $this->assertSame(470.0, $project2['balance']);
        $this->assertSame(41.3, $project2['used_percent']);
    }

    /** @test */
    public function category_chart_lists_projects_by_allocated(): void
    {
        $chart = $this->service()->report(2569, null)['category_chart'];

        $this->assertSame(['โครงการพัฒนาบุคลากร', 'โครงการสวัสดิการ'], $chart['labels']);
        $this->assertSame([3000.0, 800.0], $chart['values']);
    }

    /** @test */
    public function org_chart_ranks_organizations_by_allocated(): void
    {
        $chart = $this->service()->report(2569, null)['org_chart'];

        $this->assertSame(['กองการเจ้าหน้าที่', 'กองคลัง'], $chart['labels']);
        $this->assertSame([3000.0, 800.0], $chart['values']);
    }

    /** @test */
    public function org_filter_narrows_the_report(): void
    {
        $report = $this->service()->report(2569, 1);

        $this->assertSame(1, $report['organization_id']);
        $this->assertCount(1, $report['projects']); // org 2's project excluded
        $this->assertSame('โครงการพัฒนาบุคลากร', $report['projects'][0]['project_name']);
        $this->assertSame(3000.0, $report['stats']['allocated']);
    }

    /** @test */
    public function unknown_year_yields_empty_projects_and_zero_stats(): void
    {
        $report = $this->service()->report(2570, null);

        $this->assertSame([], $report['projects']);
        $this->assertSame(0.0, $report['stats']['allocated']);
        $this->assertSame(0.0, $report['stats']['used_percent']);
        $this->assertSame(['labels' => [], 'values' => []], $report['category_chart']);
    }

    /** @test */
    public function unassigned_activity_keeps_its_spending_in_breakdown_and_export(): void
    {
        // Emulate ON DELETE SET NULL: activity 3 loses its project while the
        // record/tracking chain still references it.
        $this->pdo->exec("UPDATE activities SET project_id = NULL WHERE id = 3");

        $report = $this->service()->report(2569, null);

        // All 3,800 baht still present (3,000 in project 1 + 800 unassigned).
        $this->assertSame(3800.0, $report['stats']['allocated']);
        $sumAllocated = array_sum(array_column($report['projects'], 'allocated'));
        $this->assertSame($report['stats']['allocated'], $sumAllocated);

        $unassigned = null;
        foreach ($report['projects'] as $project) {
            if ($project['project_id'] === 0) {
                $unassigned = $project;
            }
        }
        $this->assertNotNull($unassigned, 'unassigned group missing from report projects');
        $this->assertSame(800.0, $unassigned['allocated']);
        $this->assertSame(1, count($unassigned['activities']));
        $this->assertSame('ตรวจสุขภาพ', $unassigned['activities'][0]['activity_name']);

        // export rows: one row per activity, unassigned one keeps its name
        // and gets the unassigned project label.
        $rows = $this->service()->exportRows(2569, null);
        $this->assertCount(3, $rows);
        $unassignedRow = null;
        foreach ($rows as $row) {
            if ($row['activity_name'] === 'ตรวจสุขภาพ') {
                $unassignedRow = $row;
            }
        }
        $this->assertNotNull($unassignedRow);
        $this->assertSame(800.0, $unassignedRow['allocated']);
        $this->assertSame('ไม่ได้เชื่อมโปรเจกต์', $unassignedRow['project_name']);
    }

    /** @test */
    public function same_activity_recorded_by_two_orgs_keeps_its_own_org_rows(): void
    {
        // H4: the same catalog activity recorded by org 1 and org 2. Their
        // money must never be merged under one org label, in the report or the
        // export.
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES (5, 2, 2569, 6)");
        $this->pdo->exec("INSERT INTO disbursement_records (id, session_id, activity_id) VALUES (5, 5, 1)");
        $this->pdo->exec("INSERT INTO budget_trackings (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES (5, 5, 800, 0, 0, 0, 0)");

        $report = $this->service()->report(2569, null);

        // Project 1 (activity 1) now spans org 1 and org 2.
        $project1 = null;
        foreach ($report['projects'] as $project) {
            if ($project['project_id'] === 1) {
                $project1 = $project;
            }
        }
        $this->assertNotNull($project1);
        $this->assertSame(3800.0, $project1['allocated']);
        $this->assertSame('กองการเจ้าหน้าที่, กองคลัง', $project1['org_name']);
        $this->assertNull($project1['organization_id'], 'a combined project row has no single org');

        // Each org keeps its own activity row with its own amount and label.
        $org1 = null;
        $org2 = null;
        foreach ($project1['activities'] as $activity) {
            if ($activity['activity_id'] === 1 && $activity['organization_id'] === 1) {
                $org1 = $activity;
            }
            if ($activity['activity_id'] === 1 && $activity['organization_id'] === 2) {
                $org2 = $activity;
            }
        }
        $this->assertNotNull($org1, 'org 1 activity row missing');
        $this->assertNotNull($org2, 'org 2 activity row missing');
        $this->assertSame(1000.0, $org1['allocated']);
        $this->assertSame(800.0, $org2['allocated']);
        $this->assertSame('กองคลัง', $org2['org_name']);

        $this->assertSame(4600.0, $report['stats']['allocated']);

        // Export rows carry the activity's own org, not the project's first.
        $rows = $this->service()->exportRows(2569, null);
        $exported = [];
        foreach ($rows as $row) {
            if ($row['activity_name'] === 'อบรม') {
                $exported[$row['org_name']] = $row['allocated'];
            }
        }
        $this->assertSame(1000.0, $exported['กองการเจ้าหน้าที่']);
        $this->assertSame(800.0, $exported['กองคลัง']);
    }

    /** @test */
    public function zero_net_budget_marks_used_percent_unavailable_and_keeps_negative_balance(): void
    {
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES (9, 1, 2571, 10)");
        $this->pdo->exec("INSERT INTO disbursement_records (id, session_id, activity_id) VALUES (9, 9, 1)");
        $this->pdo->exec("INSERT INTO budget_trackings (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES (9, 9, 0, 0, 5, 0, 0)");

        $report = $this->service()->report(2571, null);

        $this->assertSame('unavailable', $report['stats']['used_percent_status']);
        $this->assertTrue($report['stats']['remaining_negative']);
        $this->assertSame(-5.0, $report['stats']['remaining']);
        $activity = $report['projects'][0]['activities'][0];
        $this->assertSame('unavailable', $activity['used_percent_status']);
        $this->assertTrue($activity['balance_negative']);
        $this->assertSame(-5.0, $activity['balance']);
    }

    /** @test */
    public function tiny_positive_used_percent_is_below_threshold(): void
    {
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES (10, 1, 2571, 10)");
        $this->pdo->exec("INSERT INTO disbursement_records (id, session_id, activity_id) VALUES (10, 10, 1)");
        $this->pdo->exec("INSERT INTO budget_trackings (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES (10, 10, 1000000, 0, 1, 0, 0)");

        $report = $this->service()->report(2571, null);

        $this->assertSame(0.0, $report['stats']['used_percent']);
        $this->assertSame('below_threshold', $report['stats']['used_percent_status']);
    }

    /** @test */
    public function report_carries_grain_and_organization_label_provenance(): void
    {
        $report = $this->service()->report(2569, 1);

        $this->assertSame('activity', $report['grain']);
        $this->assertSame('กองการเจ้าหน้าที่', $report['organization_label']);
    }

    /** @test */
    public function available_years_are_distinct_and_descending(): void
    {
        $years = array_map(static fn ($r) => (int) $r['fiscal_year'], $this->service()->availableYears());

        $this->assertSame([2569, 2568], $years);
    }

    /** @test */
    public function available_years_exclude_years_known_only_to_inactive_orgs(): void
    {
        $this->pdo->exec("INSERT INTO organizations (id, name_th, parent_id, is_active) VALUES (99, 'หน่วยยกเลิก', NULL, 0)");
        $this->pdo->exec("INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES (90, 99, 2573, 10)");
        $this->seedSnapshotYear($this->pdo, 2572, 99);
        $this->seedSnapshotYear($this->pdo, 2571, 1);

        $years = array_map(static fn ($r) => (int) $r['fiscal_year'], $this->service()->availableYears());

        $this->assertSame([2571, 2569, 2568], $years);
    }

    /** @test */
    public function export_rows_flatten_projects_into_activity_rows(): void
    {
        $rows = $this->service()->exportRows(2569, null);

        $this->assertCount(3, $rows); // 2 activities in project 1 + 1 in project 2
        // first project (highest allocated) first, activities in insertion order
        $this->assertSame('อบรม', $rows[0]['activity_name']);
        $this->assertSame('โครงการพัฒนาบุคลากร', $rows[0]['project_name']);
        $this->assertSame(1000.0, $rows[0]['allocated']);
        $this->assertArrayHasKey('used_percent', $rows[0]);
    }

    // ---- Snapshot source (cumulative YTD) ----

    /** @test */
    public function activity_item_snapshots_build_the_same_report_shape(): void
    {
        $this->seedActivitySnapshots();

        $report = $this->service()->report(2570, null);

        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame('2027-09-30', $report['as_of_date']);

        $stats = $report['stats'];
        $this->assertSame(1000.0, $stats['allocated']);
        $this->assertSame(1000.0, $stats['total_budget']);
        $this->assertSame(500.0, $stats['disbursed']); // latest YTD, not the 4-row sum
        $this->assertSame(500.0, $stats['remaining']);
        $this->assertSame(50.0, $stats['used_percent']);
        $this->assertSame(900.0, $stats['allocated_pba']);

        $this->assertCount(1, $report['projects']);
        $project = $report['projects'][0];
        $this->assertSame('โครงการพัฒนาบุคลากร', $project['project_name']);
        $this->assertSame(100.0, $project['q1']);
        $this->assertSame(150.0, $project['q2']);
        $this->assertSame(150.0, $project['q3']);
        $this->assertSame(100.0, $project['q4']);
        $this->assertSame(['กองการเจ้าหน้าที่'], $report['org_chart']['labels']);

        $this->assertCount(1, $project['activities']);
        $activity = $project['activities'][0];
        $this->assertSame('อบรม', $activity['activity_name']);
        $this->assertSame('กองการเจ้าหน้าที่', $activity['org_name']);
        $this->assertSame(500.0, $activity['disbursed']);
        $this->assertSame(900.0, $activity['allocated_pba']);
        $this->assertSame('2027-09-30', $activity['as_of_date']);
    }

    /** @test */
    public function snapshot_year_exports_allocated_pba_and_as_of_date(): void
    {
        $this->seedActivitySnapshots();

        $rows = $this->service()->exportRows(2570, null);

        $this->assertCount(1, $rows);
        $this->assertSame(900.0, $rows[0]['allocated_pba']);
        $this->assertSame('2027-09-30', $rows[0]['as_of_date']);
        $this->assertSame(500.0, $rows[0]['disbursed']);
    }

    /** @test */
    public function tracking_year_report_keeps_the_tracking_source(): void
    {
        $report = $this->service()->report(2569, null);

        $this->assertSame('tracking', $report['data_source']);
        $this->assertNull($report['as_of_date']);
        $this->assertSame(0.0, $report['stats']['allocated_pba']);
        $this->assertNull($report['projects'][0]['activities'][0]['allocated_pba']);
        $this->assertNull($report['projects'][0]['activities'][0]['as_of_date']);

        $rows = $this->service()->exportRows(2569, null);
        $this->assertSame('', $rows[0]['allocated_pba']);
        $this->assertSame('', $rows[0]['as_of_date']);
    }

    /** @test */
    public function source_tracking_forces_the_tracking_path_over_snapshots(): void
    {
        $this->seedActivitySnapshots();

        $report = $this->service()->report(2570, null, null, 'tracking');

        $this->assertSame('tracking', $report['data_source']);
        $this->assertSame([], $report['projects']); // no trackings for fy 2570
    }

    /** @test */
    public function available_years_include_snapshot_years(): void
    {
        $this->seedActivitySnapshots();

        $years = array_map(static fn ($r) => (int) $r['fiscal_year'], $this->service()->availableYears());

        $this->assertSame([2570, 2569, 2568], $years);
    }

    // ---- RBAC org scoping (H2) — $user = null stays unrestricted (above) ----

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
    public function admin_user_sees_everything(): void
    {
        $report = $this->service()->report(2569, 2, ['id' => 1, 'role' => 'admin']);

        $this->assertNotNull($report);
        $this->assertSame(800.0, $report['stats']['allocated']);
    }

    /** @test */
    public function scoped_viewer_denied_foreign_org(): void
    {
        $user = $this->scopedUser(1); // granted org 1 only

        $this->assertNull($this->service()->report(2569, 2, $user));
    }

    /** @test */
    public function scoped_viewer_allowed_on_granted_org(): void
    {
        $user = $this->scopedUser(1);

        $report = $this->service()->report(2569, 1, $user);

        $this->assertNotNull($report);
        $this->assertSame(3000.0, $report['stats']['allocated']);
    }

    /** @test */
    public function scoped_viewer_without_org_param_sees_subtree_only(): void
    {
        $user = $this->scopedUser(1);

        $report = $this->service()->report(2569, null, $user);

        $this->assertNotNull($report);
        // org 2's project excluded from the breakdown...
        $this->assertSame(['โครงการพัฒนาบุคลากร'], array_column($report['projects'], 'project_name'));
        // ...and from the org chart
        $this->assertSame(['กองการเจ้าหน้าที่'], $report['org_chart']['labels']);
    }

    /** @test */
    public function user_with_no_grants_is_denied_entirely(): void
    {
        $this->assertNull($this->service()->report(2569, null, ['id' => 555, 'role' => 'viewer']));
        $this->assertNull($this->service()->report(2569, 1, ['id' => 555, 'role' => 'viewer']));
    }

    /** @test */
    public function export_rows_denied_for_foreign_org(): void
    {
        $user = $this->scopedUser(1);

        $this->assertNull($this->service()->exportRows(2569, 2, $user));

        $rows = $this->service()->exportRows(2569, 1, $user);
        $this->assertNotNull($rows);
        $this->assertCount(2, $rows);
    }

    /** @test */
    public function scoped_user_reads_activity_item_snapshots_without_sql_error(): void
    {
        // The tracking scope fragment is built with the `ds.` alias, which the
        // snapshot table does not have. Reusing it there threw
        // "no such column: ds.organization_id" (500) for every scoped user.
        $this->seedActivitySnapshots();
        $user = $this->scopedUser(1);

        $report = $this->service()->report(2570, null, $user);

        $this->assertNotNull($report);
        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame(500.0, $report['stats']['disbursed']);
    }

    /** @test */
    public function quarter_splits_carry_a_lagging_grain_forward(): void
    {
        // Expense item 2's last row is August (700). September's stock must
        // still include it, or Q4's delta shrinks and q1..q4 != disbursed.
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2026-08-31', 'fiscal_month' => 8,
            'project_id' => 1, 'activity_id' => 1, 'expense_item_id' => 2,
            'allocated_received' => 1000, 'disbursed' => 700,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2026-09-30', 'fiscal_month' => 9,
            'project_id' => 1, 'activity_id' => 1, 'expense_item_id' => 3,
            'allocated_received' => 500, 'disbursed' => 800,
        ]);

        $report = $this->service()->report(2570, null);

        $activity = $report['projects'][0]['activities'][0];
        $this->assertSame(1500.0, $activity['disbursed']);
        $this->assertSame(
            $activity['disbursed'],
            $activity['q1'] + $activity['q2'] + $activity['q3'] + $activity['q4'],
        );
        $this->assertFalse($report['stats']['disbursed'] < 0);
    }

    /** @test */
    public function moved_activity_is_one_row_not_two(): void
    {
        // Activity 1 moved from project 1 to project 2 mid-year. The old and
        // new snapshot rows are the same activity's YTD at two dates, not two
        // activities: the older row must not be summed in.
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2026-08-31', 'fiscal_month' => 8,
            'project_id' => 1, 'activity_id' => 1, 'disbursed' => 500,
        ]);
        $this->pdo->exec("UPDATE activities SET project_id = 2 WHERE id = 1");
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2026-09-30', 'fiscal_month' => 9,
            'project_id' => 2, 'activity_id' => 1, 'disbursed' => 800,
        ]);

        $report = $this->service()->report(2570, null);

        $this->assertSame(800.0, $report['stats']['disbursed']);
        $this->assertCount(1, $report['projects']);
    }

    /** @test */
    public function org_total_snapshots_serve_as_fallback_when_no_activity_item_snapshots_exist(): void
    {
        foreach (['2026-12-31' => 100, '2027-03-31' => 250, '2027-09-30' => 500] as $date => $disbursed) {
            $this->seedSnapshot($this->pdo, [
                'organization_id' => 1,
                'fiscal_year' => 2570,
                'snapshot_scope' => 'org_total',
                'snapshot_date' => $date,
                'fiscal_month' => (int) substr($date, 5, 2),
                'allocated_pba' => 900,
                'allocated_received' => 1000,
                'disbursed' => $disbursed,
                'remaining' => 1000 - $disbursed,
            ]);
        }
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 2,
            'fiscal_year' => 2570,
            'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30',
            'fiscal_month' => 9,
            'allocated_pba' => 1800,
            'allocated_received' => 2000,
            'disbursed' => 800,
            'po_commitment' => 50,
            'pending' => 20,
            'remaining' => 1130,
        ]);

        $report = $this->service()->report(2570, null);

        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame('org_total', $report['grain']);
        $this->assertSame('2027-09-30', $report['as_of_date']);

        $this->assertSame(3000.0, $report['stats']['allocated']);
        $this->assertSame(1300.0, $report['stats']['disbursed']);
        $this->assertSame(50.0, $report['stats']['po']);
        $this->assertSame(20.0, $report['stats']['pending']);
        $this->assertSame(1370.0, $report['stats']['total_used']);

        $this->assertCount(2, $report['projects']);
        $this->assertSame('กองคลัง', $report['projects'][0]['project_name']);
        $this->assertSame(2000.0, $report['projects'][0]['allocated']);
        $this->assertSame('กองการเจ้าหน้าที่', $report['projects'][1]['project_name']);
        $this->assertSame(1000.0, $report['projects'][1]['allocated']);
        $this->assertSame(100.0, $report['projects'][1]['q1']);
        $this->assertSame(150.0, $report['projects'][1]['q2']);
        $this->assertSame(0.0, $report['projects'][1]['q3']);
        $this->assertSame(250.0, $report['projects'][1]['q4']);

        $this->assertSame(['กองคลัง', 'กองการเจ้าหน้าที่'], $report['org_chart']['labels']);

        $exportRows = $this->service()->exportRows(2570, null);
        $this->assertCount(2, $exportRows);
        $this->assertSame('2027-09-30', $exportRows[0]['as_of_date']);
    }

    /** @test */
    public function activity_item_snapshots_take_precedence_over_org_total_snapshots(): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 2,
            'fiscal_year' => 2570,
            'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30',
            'fiscal_month' => 9,
            'allocated_received' => 2000,
            'disbursed' => 800,
        ]);
        $this->seedActivitySnapshots();

        $report = $this->service()->report(2570, null);

        $this->assertSame('snapshot', $report['data_source']);
        $this->assertSame('activity_item', $report['grain']);
        $this->assertSame('โครงการพัฒนาบุคลากร', $report['projects'][0]['project_name']);
    }

    /** @test */
    public function source_tracking_forces_tracking_path_over_org_total_snapshots(): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1,
            'fiscal_year' => 2569,
            'snapshot_scope' => 'org_total',
            'snapshot_date' => '2026-09-30',
            'fiscal_month' => 9,
            'allocated_received' => 99999,
            'disbursed' => 12345,
        ]);

        $snapshotReport = $this->service()->report(2569, null);
        $this->assertSame('snapshot', $snapshotReport['data_source']);
        $this->assertSame('org_total', $snapshotReport['grain']);

        $trackingReport = $this->service()->report(2569, null, null, 'tracking');
        $this->assertSame('tracking', $trackingReport['data_source']);
        $this->assertSame('activity', $trackingReport['grain']);
        $this->assertSame(3800.0, $trackingReport['stats']['allocated']);
    }

    /** @test */
    public function inactive_organization_is_excluded_from_snapshot_and_tracking_reports(): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'allocated_received' => 1000, 'disbursed' => 400,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 2, 'fiscal_year' => 2570, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'allocated_received' => 2000, 'disbursed' => 800,
        ]);

        $this->pdo->exec("UPDATE organizations SET is_active = 0 WHERE id = 2");

        $snapshotReport = $this->service()->report(2570, null);
        $this->assertSame(1000.0, $snapshotReport['stats']['allocated']);
        $this->assertCount(1, $snapshotReport['projects']);
        $this->assertSame(['กองการเจ้าหน้าที่'], $snapshotReport['org_chart']['labels']);

        $trackingReport = $this->service()->report(2569, null);
        $this->assertSame(3000.0, $trackingReport['stats']['allocated']);
        $this->assertCount(1, $trackingReport['projects']);
        $this->assertSame(['กองการเจ้าหน้าที่'], $trackingReport['org_chart']['labels']);
    }

    /** @test */
    public function multi_org_filter_works_for_snapshot_and_tracking_paths(): void
    {
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 1, 'fiscal_year' => 2570, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'allocated_received' => 1000, 'disbursed' => 400,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => 2, 'fiscal_year' => 2570, 'snapshot_scope' => 'org_total',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'allocated_received' => 2000, 'disbursed' => 800,
        ]);

        $snapshotReport = $this->service()->report(2570, [1, 2]);
        $this->assertNotNull($snapshotReport);
        $this->assertNull($snapshotReport['organization_id']);
        $this->assertSame([1, 2], $snapshotReport['organization_ids']);
        $this->assertSame('หน่วยงานที่เลือก (2 หน่วยงาน)', $snapshotReport['organization_label']);
        $this->assertSame(3000.0, $snapshotReport['stats']['allocated']);

        $trackingReport = $this->service()->report(2569, [1, 2], null, 'tracking');
        $this->assertNotNull($trackingReport);
        $this->assertNull($trackingReport['organization_id']);
        $this->assertSame([1, 2], $trackingReport['organization_ids']);
        $this->assertSame('หน่วยงานที่เลือก (2 หน่วยงาน)', $trackingReport['organization_label']);
        $this->assertSame(3800.0, $trackingReport['stats']['allocated']);
    }

    /** @test */
    public function scoped_viewer_is_denied_when_any_requested_org_is_outside_scope(): void
    {
        $user = $this->scopedUser(1);

        $this->assertNull($this->service()->report(2569, [1, 2], $user));
        $this->assertNull($this->service()->exportReport(2569, [1, 2], $user));
    }
}
