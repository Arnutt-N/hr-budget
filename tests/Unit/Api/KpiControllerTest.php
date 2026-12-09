<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\KpiController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Guard/response-level tests for KpiController: permission gates run before
 * any work, and query/body validation returns 422 responses. Business logic
 * (RBAC scope, status math) lives in KpiServiceTest.
 */
final class KpiControllerTest extends TestCase
{
    private PDO $pdo;
    private KpiController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->createSchema();
        $this->controller = new KpiController();
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        $_GET = [];
        $_SERVER['HTTP_AUTHORIZATION'] = '';
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        $_GET = [];
        unset($_SERVER['HTTP_AUTHORIZATION']);
        Database::resetInstance();
    }

    private function createSchema(): void
    {
        $this->pdo->exec(
            "CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT, password TEXT, name TEXT, role TEXT DEFAULT 'viewer',
                is_active INTEGER DEFAULT 1, department TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                last_login_at TEXT
             );
             CREATE TABLE roles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, name_en TEXT, description TEXT,
                is_system INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0
             );
             CREATE TABLE permissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, resource TEXT
             );
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER, PRIMARY KEY(role_id, permission_id));
             CREATE TABLE user_access_grants (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER, role_id INTEGER,
                scope_type TEXT DEFAULT 'organization', scope_ref_id INTEGER,
                is_active INTEGER DEFAULT 1, created_by INTEGER
             );
             CREATE TABLE kpi_sources (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, name_en TEXT, description TEXT,
                is_system INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1
             );"
        );

        $this->pdo->exec(
            "INSERT INTO permissions (code, name_th, resource) VALUES
                ('kpi.view','ดู KPI','kpi'),
                ('kpi.manage','จัดการ KPI','kpi'),
                ('kpi.record_actual','บันทึกผล KPI','kpi');
             INSERT INTO roles (code, name_th, is_active) VALUES
                ('viewer','ผู้ดู',1), ('budget_editor','เจ้าหน้าที่งบ',1), ('org_admin','ผู้ดูแลหน่วยงาน',1);"
        );
        $this->grantRolePermission('viewer', 'kpi.view');
        $this->grantRolePermission('budget_editor', 'kpi.view');
        $this->grantRolePermission('budget_editor', 'kpi.record_actual');
        $this->grantRolePermission('org_admin', 'kpi.view');
        $this->grantRolePermission('org_admin', 'kpi.manage');
        $this->grantRolePermission('org_admin', 'kpi.record_actual');
    }

    private function grantRolePermission(string $roleCode, string $permissionCode): void
    {
        $this->pdo->exec(
            "INSERT INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r, permissions p
             WHERE r.code = '{$roleCode}' AND p.code = '{$permissionCode}'"
        );
    }

    private function makeUser(string $roleCode, bool $withGrant = true): int
    {
        $id = Database::insert('users', [
            'email' => 'u' . bin2hex(random_bytes(4)) . '@test.local',
            'password' => 'x',
            'name' => 'Test User',
            'role' => $roleCode,
            'is_active' => 1,
        ]);
        if ($withGrant) {
            $roleId = (int) Database::queryOne('SELECT id FROM roles WHERE code = ?', [$roleCode])['id'];
            Database::insert('user_access_grants', [
                'user_id' => $id,
                'role_id' => $roleId,
                'scope_type' => 'all',
                'scope_ref_id' => null,
                'is_active' => 1,
            ]);
        }

        return $id;
    }

    private function authenticate(int $userId): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue($userId);
    }

    /** Run an action and swallow the JSON body it prints (ApiResponse exits=false). */
    private function runAction(callable $action): void
    {
        ob_start();
        try {
            $action();
        } finally {
            ob_get_clean();
        }
    }

    /** @test */
    public function view_endpoints_reject_a_user_without_kpi_view(): void
    {
        $userId = $this->makeUser('viewer', false);
        $this->authenticate($userId);

        $controllers = [
            fn () => $this->controller->sources(false),
            fn () => $this->controller->listDefinitions(false),
            fn () => $this->controller->listTargets(false),
            fn () => $this->controller->listActuals(false),
            fn () => $this->controller->dashboard(false),
        ];
        foreach ($controllers as $call) {
            ApiResponse::$lastStatus = null;
            $this->runAction($call);
            $this->assertSame(403, ApiResponse::$lastStatus);
            $this->assertSame('ไม่มีสิทธิ์เข้าถึงข้อมูล KPI', ApiResponse::$lastBody['error']);
        }
    }

    /** @test */
    public function manage_endpoints_reject_a_view_only_user(): void
    {
        $userId = $this->makeUser('viewer');
        $this->authenticate($userId);

        $controllers = [
            fn () => $this->controller->createDefinition(false),
            fn () => $this->controller->updateDefinition('1', false),
            fn () => $this->controller->deleteDefinition('1', false),
            fn () => $this->controller->createTarget(false),
            fn () => $this->controller->updateTarget('1', false),
            fn () => $this->controller->deleteTarget('1', false),
            fn () => $this->controller->verifyActual('1', false),
        ];
        foreach ($controllers as $call) {
            ApiResponse::$lastStatus = null;
            $this->runAction($call);
            $this->assertSame(403, ApiResponse::$lastStatus);
            $this->assertSame('ไม่มีสิทธิ์จัดการ KPI', ApiResponse::$lastBody['error']);
        }
    }

    /** @test */
    public function recording_an_actual_needs_the_record_permission(): void
    {
        $userId = $this->makeUser('viewer');
        $this->authenticate($userId);

        $this->runAction(fn () => $this->controller->createActual(false));

        $this->assertSame(403, ApiResponse::$lastStatus);
        $this->assertSame('ไม่มีสิทธิ์บันทึกผลการดำเนินงาน KPI', ApiResponse::$lastBody['error']);
    }

    /** @test */
    public function sources_returns_the_active_catalogue_for_a_kpi_viewer(): void
    {
        $this->pdo->exec(
            "INSERT INTO kpi_sources (code, name_th, sort_order, is_active) VALUES
                ('ACT_FY', 'พรบ รายจ่ายงบประมาณประจำปี', 1, 1),
                ('CUSTOM', 'กำหนดเอง', 2, 0)"
        );
        $userId = $this->makeUser('viewer');
        $this->authenticate($userId);

        $this->runAction(fn () => $this->controller->sources(false));

        $this->assertSame(200, ApiResponse::$lastStatus);
        $this->assertCount(1, ApiResponse::$lastBody['data']);
        $this->assertSame('ACT_FY', ApiResponse::$lastBody['data'][0]['code']);
    }

    /** @test */
    public function dashboard_rejects_an_invalid_quarter_before_any_query(): void
    {
        $userId = $this->makeUser('viewer');
        $this->authenticate($userId);
        $_GET = ['fiscal_year' => '2570', 'quarter' => '9'];

        $this->runAction(fn () => $this->controller->dashboard(false));

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertArrayHasKey('quarter', ApiResponse::$lastBody['details']);
    }

    /** @test */
    public function definition_create_validates_the_body_after_the_guard(): void
    {
        $userId = $this->makeUser('org_admin');
        $this->authenticate($userId);

        $this->runAction(fn () => $this->controller->createDefinition(false));

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertArrayHasKey('kpi_source_id', ApiResponse::$lastBody['details']);
        $this->assertArrayHasKey('code', ApiResponse::$lastBody['details']);
        $this->assertArrayHasKey('fiscal_year', ApiResponse::$lastBody['details']);
    }

    /** @test */
    public function target_create_validates_the_body_after_the_guard(): void
    {
        $userId = $this->makeUser('org_admin');
        $this->authenticate($userId);

        $this->runAction(fn () => $this->controller->createTarget(false));

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertArrayHasKey('kpi_definition_id', ApiResponse::$lastBody['details']);
        $this->assertArrayHasKey('target_value', ApiResponse::$lastBody['details']);
    }

    /** @test */
    public function target_list_rejects_a_malformed_fiscal_year(): void
    {
        $userId = $this->makeUser('viewer');
        $this->authenticate($userId);
        $_GET = ['fiscal_year' => 'abc'];

        $this->runAction(fn () => $this->controller->listTargets(false));

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertArrayHasKey('fiscal_year', ApiResponse::$lastBody['details']);
    }
}
