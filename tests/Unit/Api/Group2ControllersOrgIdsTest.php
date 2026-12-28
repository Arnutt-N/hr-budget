<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\CommitmentController;
use App\Api\Controllers\MtefController;
use App\Api\Controllers\QuarterlyPlanController;
use App\Api\Controllers\StrategicController;
use App\Api\Responses\ApiResponse;
use App\Core\Jwt;
use Tests\Unit\Services\RbacSqliteTestCase;

/**
 * Controller-level tests for multi-org (?org_ids=), ?exact_orgs=1, RBAC scope
 * denial (403), and malformed input rejection (422) across Group 2 endpoints:
 * QuarterlyPlan, MTEF, Commitments, and Strategic links.
 */
final class Group2ControllersOrgIdsTest extends RbacSqliteTestCase
{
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
        $this->pdo->exec(
            "CREATE TABLE plans (id INTEGER PRIMARY KEY, name_th TEXT);
             CREATE TABLE budget_quarterly_plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                plan_id INTEGER NOT NULL,
                project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
                q1_amount REAL DEFAULT 0, q2_amount REAL DEFAULT 0,
                q3_amount REAL DEFAULT 0, q4_amount REAL DEFAULT 0,
                total_amount REAL DEFAULT 0, source_doc_ref TEXT
             );
             CREATE TABLE mtef_projections (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                base_fiscal_year INTEGER NOT NULL,
                target_fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                projection_type TEXT NOT NULL,
                budget_source TEXT NOT NULL,
                amount REAL DEFAULT 0
             );
             CREATE TABLE non_budgetary_fund_plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                base_fiscal_year INTEGER NOT NULL,
                target_fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                fund_name TEXT NOT NULL,
                metric_category TEXT NOT NULL,
                amount REAL DEFAULT 0,
                notes TEXT
             );
             CREATE TABLE multi_year_commitments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
                item_name TEXT NOT NULL,
                commitment_status TEXT NOT NULL,
                budget_source TEXT NOT NULL,
                total_ceiling REAL DEFAULT 0,
                province_id INTEGER, district_id INTEGER,
                deleted_at TEXT
             );
             CREATE TABLE multi_year_commitment_schedules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                commitment_id INTEGER NOT NULL,
                schedule_fiscal_year INTEGER NOT NULL,
                schedule_type TEXT NOT NULL,
                amount REAL DEFAULT 0
             );
             CREATE TABLE strategic_nodes (
                id INTEGER PRIMARY KEY,
                parent_id INTEGER,
                node_type TEXT NOT NULL,
                code TEXT NOT NULL,
                name_th TEXT NOT NULL,
                sort_order INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1
             );
             CREATE TABLE plan_strategic_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                plan_id INTEGER NOT NULL,
                allocation_strategy_id INTEGER NOT NULL,
                master_plan_id INTEGER,
                national_strategy_id INTEGER,
                allocated_amount REAL DEFAULT 0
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
             INSERT INTO plans (id, name_th) VALUES (1, 'แผนงานหลัก');
             INSERT INTO budget_quarterly_plans (fiscal_year, organization_id, plan_id, q1_amount, total_amount) VALUES
                (2570, {$this->divA}, 1, 100, 100),
                (2570, {$this->subA}, 1, 25,  25),
                (2570, {$this->divB}, 1, 200, 200);
             INSERT INTO mtef_projections (base_fiscal_year, target_fiscal_year, organization_id, projection_type, budget_source, amount) VALUES
                (2570, 2571, {$this->divA}, 'forward_estimate', 'budgetary', 100),
                (2570, 2571, {$this->subA}, 'forward_estimate', 'budgetary', 25),
                (2570, 2571, {$this->divB}, 'forward_estimate', 'budgetary', 200);
             INSERT INTO non_budgetary_fund_plans (base_fiscal_year, target_fiscal_year, organization_id, fund_name, metric_category, amount) VALUES
                (2570, 2570, {$this->divA}, 'กองทุน ก', 'revenue', 100),
                (2570, 2570, {$this->subA}, 'กองทุน ก1', 'revenue', 25),
                (2570, 2570, {$this->divB}, 'กองทุน ข', 'revenue', 200);
             INSERT INTO multi_year_commitments (id, fiscal_year, organization_id, plan_id, item_name, commitment_status, budget_source, total_ceiling) VALUES
                (1, 2570, {$this->divA}, 1, 'รายการ ก', 'ongoing', 'budgetary', 100),
                (2, 2570, {$this->subA}, 1, 'รายการ ก1', 'ongoing', 'budgetary', 25),
                (3, 2570, {$this->divB}, 1, 'รายการ ข', 'ongoing', 'budgetary', 200);
             INSERT INTO multi_year_commitment_schedules (commitment_id, schedule_fiscal_year, schedule_type, amount) VALUES
                (1, 2571, 'future_committed', 100),
                (2, 2571, 'future_committed', 25),
                (3, 2571, 'future_committed', 200);
             INSERT INTO strategic_nodes (id, parent_id, node_type, code, name_th, sort_order, is_active) VALUES
                (1, NULL, 'allocation_strategy', 'A1', 'ยุทธศาสตร์จัดสรร', 1, 1);
             INSERT INTO plan_strategic_links (fiscal_year, organization_id, plan_id, allocation_strategy_id, allocated_amount) VALUES
                (2570, {$this->divA}, 1, 1, 100),
                (2570, {$this->subA}, 1, 1, 25),
                (2570, {$this->divB}, 1, 1, 200);"
        );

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

    public function testQuarterlyPlanListMultiOrgValidationScopeAndExactMode(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => 'bad'];
        $this->invoke(fn () => (new QuarterlyPlanController())->list(false));
        self::assertSame(422, ApiResponse::$lastStatus);

        $this->actingAs($this->viewerA);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => "{$this->divA},{$this->divB}"];
        $this->invoke(fn () => (new QuarterlyPlanController())->list(false));
        self::assertSame(403, ApiResponse::$lastStatus);

        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA];
        $this->invoke(fn () => (new QuarterlyPlanController())->list(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(2, ApiResponse::$lastBody['data']);

        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->invoke(fn () => (new QuarterlyPlanController())->list(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(1, ApiResponse::$lastBody['data']);
    }

    public function testMtefEndpointsMultiOrgValidationScopeAndExactMode(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['base_fiscal_year' => '2570', 'org_ids' => '1,0'];
        $this->invoke(fn () => (new MtefController())->summary(false));
        self::assertSame(422, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new MtefController())->byAgency(false));
        self::assertSame(422, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new MtefController())->nonBudgetaryFunds(false));
        self::assertSame(422, ApiResponse::$lastStatus);

        $this->actingAs($this->viewerA);
        $_GET = ['base_fiscal_year' => '2570', 'org_ids' => "{$this->divA},{$this->divB}"];
        $this->invoke(fn () => (new MtefController())->summary(false));
        self::assertSame(403, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new MtefController())->byAgency(false));
        self::assertSame(403, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new MtefController())->nonBudgetaryFunds(false));
        self::assertSame(403, ApiResponse::$lastStatus);

        $this->actingAs($this->admin);
        $_GET = ['base_fiscal_year' => '2570', 'org_ids' => (string) $this->divA];
        $this->invoke(fn () => (new MtefController())->summary(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['rows'][0]['total_amount']);

        $this->invoke(fn () => (new MtefController())->byAgency(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(2, ApiResponse::$lastBody['data']['rows']);

        $this->invoke(fn () => (new MtefController())->nonBudgetaryFunds(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(2, ApiResponse::$lastBody['data']['rows']);

        $_GET = ['base_fiscal_year' => '2570', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->invoke(fn () => (new MtefController())->summary(false));
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['rows'][0]['total_amount']);

        $this->invoke(fn () => (new MtefController())->byAgency(false));
        self::assertCount(1, ApiResponse::$lastBody['data']['rows']);

        $this->invoke(fn () => (new MtefController())->nonBudgetaryFunds(false));
        self::assertCount(1, ApiResponse::$lastBody['data']['rows']);
    }

    public function testCommitmentEndpointsMultiOrgValidationScopeAndExactMode(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => 'abc'];
        $this->invoke(fn () => (new CommitmentController())->list(false));
        self::assertSame(422, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new CommitmentController())->summary(false));
        self::assertSame(422, ApiResponse::$lastStatus);

        $this->actingAs($this->viewerA);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => "{$this->divA},{$this->divB}"];
        $this->invoke(fn () => (new CommitmentController())->list(false));
        self::assertSame(403, ApiResponse::$lastStatus);
        $this->invoke(fn () => (new CommitmentController())->summary(false));
        self::assertSame(403, ApiResponse::$lastStatus);

        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA];
        $this->invoke(fn () => (new CommitmentController())->list(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(2, ApiResponse::$lastBody['data']);

        $this->invoke(fn () => (new CommitmentController())->summary(false));
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['rows'][0]['total_amount']);

        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->invoke(fn () => (new CommitmentController())->list(false));
        self::assertCount(1, ApiResponse::$lastBody['data']);

        $this->invoke(fn () => (new CommitmentController())->summary(false));
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['rows'][0]['total_amount']);
    }

    public function testStrategicLinksMultiOrgValidationScopeAndExactMode(): void
    {
        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => '1,,2'];
        $this->invoke(fn () => (new StrategicController())->strategicLinks(false));
        self::assertSame(422, ApiResponse::$lastStatus);

        $this->actingAs($this->viewerA);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => "{$this->divA},{$this->divB}"];
        $this->invoke(fn () => (new StrategicController())->strategicLinks(false));
        self::assertSame(403, ApiResponse::$lastStatus);

        $this->actingAs($this->admin);
        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA];
        $this->invoke(fn () => (new StrategicController())->strategicLinks(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(2, ApiResponse::$lastBody['data']['links']);

        $_GET = ['fiscal_year' => '2570', 'org_ids' => (string) $this->divA, 'exact_orgs' => '1'];
        $this->invoke(fn () => (new StrategicController())->strategicLinks(false));
        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertCount(1, ApiResponse::$lastBody['data']['links']);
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

    private function invoke(callable $call): void
    {
        ob_start();
        $call();
        ob_end_clean();
    }
}
