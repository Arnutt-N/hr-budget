<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use App\Api\Controllers\PlanVsActualController;
use App\Api\Responses\ApiResponse;
use App\Core\Jwt;
use Tests\Unit\Services\BudgetSnapshotFixture;
use Tests\Unit\Services\RbacSqliteTestCase;

/**
 * Controller-level tests for multi-org (?org_ids=), ?exact_orgs=1, legacy ?org= / ?org_id=,
 * RBAC scope enforcement (403), and malformed input rejection (422) on
 * BudgetExecutionController and PlanVsActualController.
 */
final class ReportControllersOrgIdsTest extends RbacSqliteTestCase
{
    use BudgetSnapshotFixture;

    private int $dept;
    private int $divA;
    private int $divB;
    private int $subA;
    /** @var array<string,mixed> */
    private array $admin;
    /** @var array<string,mixed> */
    private array $viewerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE plans (id INTEGER PRIMARY KEY, name_th TEXT, activity_code TEXT);
             CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT);
             CREATE TABLE activities (id INTEGER PRIMARY KEY, project_id INTEGER, name_th TEXT);
             CREATE TABLE expense_types (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT);
             CREATE TABLE disbursement_sessions (
                id INTEGER PRIMARY KEY, organization_id INTEGER, fiscal_year INTEGER, record_month INTEGER
             );
             CREATE TABLE disbursement_records (
                id INTEGER PRIMARY KEY, session_id INTEGER, activity_id INTEGER
             );
             CREATE TABLE budget_trackings (
                id INTEGER PRIMARY KEY, disbursement_record_id INTEGER,
                allocated REAL DEFAULT 0, transfer REAL DEFAULT 0, disbursed REAL DEFAULT 0,
                po REAL DEFAULT 0, pending REAL DEFAULT 0
             );
             CREATE TABLE budget_line_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
                ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER,
                allocated_pba REAL DEFAULT 0, source TEXT DEFAULT 'manual', deleted_at TEXT
             );
             CREATE TABLE report_settings (
                setting_key TEXT PRIMARY KEY,
                setting_value TEXT,
                updated_by INTEGER,
                updated_at TEXT
             );"
        );

        $this->dept = $this->makeOrg(null, 1);
        $this->divA = $this->makeOrg($this->dept, 2);
        $this->divB = $this->makeOrg($this->dept, 2);
        $this->subA = $this->makeOrg($this->divA, 3);

        $this->pdo->exec(
            "UPDATE organizations SET name_th = 'กอง ก' WHERE id = {$this->divA};
             UPDATE organizations SET name_th = 'กอง ข' WHERE id = {$this->divB};
             UPDATE organizations SET name_th = 'ฝ่าย ก1' WHERE id = {$this->subA};
             INSERT INTO plans (id, name_th, activity_code) VALUES (1, 'แผนงานหลัก', '16001');
             INSERT INTO projects (id, name_th, fiscal_code) VALUES (1, 'โครงการทดสอบ', '1600101');
             INSERT INTO activities (id, project_id, name_th) VALUES (1, 1, 'กิจกรรมทดสอบ');
             INSERT INTO expense_types (id, name_th, fiscal_code) VALUES (1, 'งบดำเนินงาน', '020');
             INSERT INTO disbursement_sessions (id, organization_id, fiscal_year, record_month) VALUES
                (1, {$this->divA}, 2569, 11),
                (2, {$this->subA}, 2569, 12),
                (3, {$this->divB}, 2569, 1);
             INSERT INTO disbursement_records (id, session_id, activity_id) VALUES (1, 1, 1), (2, 2, 1), (3, 3, 1);
             INSERT INTO budget_trackings (id, disbursement_record_id, allocated, transfer, disbursed, po, pending) VALUES
                (1, 1, 100, 0, 40, 0, 0),
                (2, 2, 25,  0, 10, 0, 0),
                (3, 3, 200, 0, 80, 0, 0);
             INSERT INTO budget_line_items
                (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
                 ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at) VALUES
                (2570, 1, 1, 1, 1, NULL, {$this->dept}, {$this->divA}, NULL, 100, 'manual', NULL),
                (2570, 1, 1, 1, 1, NULL, {$this->dept}, {$this->divA}, {$this->subA}, 25, 'manual', NULL),
                (2570, 1, 1, 1, 1, NULL, {$this->dept}, {$this->divB}, NULL, 200, 'manual', NULL);"
        );

        $this->seedSnapshot($this->pdo, [
            'organization_id' => $this->divA, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 100, 'disbursed' => 40,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => $this->subA, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 25, 'disbursed' => 10,
        ]);
        $this->seedSnapshot($this->pdo, [
            'organization_id' => $this->divB, 'fiscal_year' => 2570, 'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-09-30', 'fiscal_month' => 9,
            'plan_id' => 1, 'project_id' => 1, 'activity_id' => 1, 'expense_type_id' => 1,
            'allocated_received' => 200, 'disbursed' => 80,
        ]);

        $this->admin = $this->makeAdmin();
        $this->viewerA = $this->viewerFor($this->divA);
        $_GET = [];
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_GET = [];
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        parent::tearDown();
    }

    public function testBudgetExecutionRejectsMalformedOrgIdsWith422(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['year' => '2569', 'org_ids' => 'abc'];

        $this->callExecutionReport();

        self::assertSame(422, ApiResponse::$lastStatus);
        self::assertArrayHasKey('org_ids', ApiResponse::$lastBody['details']);
    }

    public function testBudgetExecutionRejectsForeignOrgInMultiSelectWith403(): void
    {
        $this->actingAs($this->viewerA);
        $_GET = ['year' => '2569', 'org_ids' => "{$this->divA},{$this->divB}"];

        $this->callExecutionReport();

        self::assertSame(403, ApiResponse::$lastStatus);
    }

    public function testBudgetExecutionExpandsDescendantsByDefaultAndRespectsExactOrgs(): void
    {
        $this->actingAs($this->admin);

        $_GET = ['year' => '2569', 'source' => 'tracking', 'org_ids' => (string) $this->divA];
        $this->callExecutionReport();
        self::assertSame(200, ApiResponse::$lastStatus);
        // divA (100) + subA (25) = 125
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['stats']['allocated']);

        $_GET = ['year' => '2569', 'source' => 'tracking', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->callExecutionReport();
        self::assertSame(200, ApiResponse::$lastStatus);
        // exact divA (100) only
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['stats']['allocated']);

        $_GET = ['year' => '2569', 'source' => 'tracking', 'org' => (string) $this->divA];
        $this->callExecutionReport();
        self::assertSame(200, ApiResponse::$lastStatus);
        // legacy ?org= expands descendants too -> 125
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['stats']['allocated']);
    }

    public function testPlanVsActualRejectsMalformedOrgIdsWith422(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => '1,abc'];

        $this->callPlanVsActualSummary();
        self::assertSame(422, ApiResponse::$lastStatus);
        self::assertArrayHasKey('org_ids', ApiResponse::$lastBody['details']);

        $this->callPlanVsActualHierarchy();
        self::assertSame(422, ApiResponse::$lastStatus);
        self::assertArrayHasKey('org_ids', ApiResponse::$lastBody['details']);
    }

    public function testPlanVsActualRejectsForeignOrgInMultiSelectWith403(): void
    {
        $this->actingAs($this->viewerA);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => "{$this->divA},{$this->divB}"];

        $this->callPlanVsActualSummary();
        self::assertSame(403, ApiResponse::$lastStatus);

        $this->callPlanVsActualHierarchy();
        self::assertSame(403, ApiResponse::$lastStatus);
    }

    public function testPlanVsActualExpandsDescendantsByDefaultAndRespectsExactOrgs(): void
    {
        $this->actingAs($this->admin);

        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA];
        $this->callPlanVsActualSummary();
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['summary']['plan_allocated_pba']);

        $this->callPlanVsActualHierarchy();
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['summary']['plan_allocated_pba']);

        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->callPlanVsActualSummary();
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['summary']['plan_allocated_pba']);

        $this->callPlanVsActualHierarchy();
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['summary']['plan_allocated_pba']);
    }

    /** @param array<string,mixed> $user */
    private function actingAs(array $user): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue((int) $user['id']);
    }

    /** @return array{id:int,role:string} */
    private function viewerFor(int $organizationId): array
    {
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $organizationId);

        return $user;
    }

    private function callExecutionReport(): void
    {
        ob_start();
        (new BudgetExecutionController())->report(false);
        ob_end_clean();
    }

    private function callPlanVsActualSummary(): void
    {
        ob_start();
        (new PlanVsActualController())->summary(false);
        ob_end_clean();
    }

    private function callPlanVsActualHierarchy(): void
    {
        ob_start();
        (new PlanVsActualController())->hierarchy(false);
        ob_end_clean();
    }
}
