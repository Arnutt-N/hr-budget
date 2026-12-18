<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\FiscalCodeReportController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

final class FiscalCodeReportRbacTest extends TestCase
{
    private PDO $pdo;
    private FiscalCodeReportController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->createSchema();
        $this->controller = new FiscalCodeReportController();
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        $_GET = [];
        $_SERVER['HTTP_AUTHORIZATION'] = '';
    }

    protected function tearDown(): void
    {
        $_GET = [];
        unset($_SERVER['HTTP_AUTHORIZATION']);
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        Database::resetInstance();
        parent::tearDown();
    }

    private function createSchema(): void
    {
        $this->pdo->exec(
            "CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT);
             CREATE TABLE fiscal_years (id INTEGER PRIMARY KEY, year INTEGER, is_current INTEGER);
             CREATE TABLE roles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE permissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, resource TEXT
             );
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER, PRIMARY KEY(role_id, permission_id));
             CREATE TABLE user_access_grants (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER, role_id INTEGER,
                scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE organizations (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, parent_id INTEGER, is_active INTEGER DEFAULT 1);
             CREATE TABLE expense_types (id INTEGER PRIMARY KEY, fiscal_code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE budget_categories (
                id INTEGER PRIMARY KEY, fiscal_code TEXT, fiscal_code_parent TEXT,
                expense_cat_code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE plans (id INTEGER PRIMARY KEY, fiscal_year INTEGER, activity_code TEXT, name_th TEXT, deleted_at TEXT);
             CREATE TABLE divisions (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE budget_line_items (
                id INTEGER PRIMARY KEY, fiscal_year INTEGER, expense_type_id INTEGER, allocated_pba REAL, deleted_at TEXT,
                allocated_received REAL, transfer_in REAL, transfer_out REAL,
                ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER
             );"
        );

        $this->pdo->exec(
            "INSERT INTO users (id, role, is_active, email, name_th) VALUES
                (10, 'viewer', 1, 'viewer@test.local', 'ผู้ไม่มีสิทธิ์'),
                (11, 'viewer', 1, 'reporter@test.local', 'ผู้มีสิทธิ์'),
                (12, 'admin', 1, 'admin@test.local', 'ผู้ดูแลระบบ');
             INSERT INTO fiscal_years (id, year, is_current) VALUES (1, 2569, 1);
             INSERT INTO permissions (code, name_th, resource) VALUES
                ('report.view', 'ดูรายงาน', 'report'),
                ('budget.view', 'ดูงบประมาณ', 'budget');
             INSERT INTO roles (code, name_th, is_active) VALUES
                ('viewer', 'ผู้ดู', 1), ('reporter', 'ผู้ดูรายงาน', 1);
             INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p
                 WHERE r.code = 'reporter' AND p.code IN ('report.view', 'budget.view');
             INSERT INTO user_access_grants (user_id, role_id, scope_type, scope_ref_id, is_active)
                SELECT 11, r.id, 'all', NULL, 1 FROM roles r WHERE r.code = 'reporter';
             INSERT INTO expense_types (id, fiscal_code, name_th, is_active) VALUES (1, '010', 'งบบุคลากร', 1);
             INSERT INTO budget_categories (id, fiscal_code, fiscal_code_parent, expense_cat_code, name_th, is_active) VALUES
                (1, '16002070012001000001', '1600207001200', '010', 'รายการบุคลากร', 1);
             INSERT INTO plans (id, fiscal_year, activity_code, name_th, deleted_at) VALUES
                (1, 2569, '16002690001800000', 'การพัฒนากฎหมาย', NULL);
             INSERT INTO divisions (id, code, name_th, is_active) VALUES (1, '16002', 'สำนักงานปลัดกระทรวงยุติธรรม', 1);
             INSERT INTO budget_line_items (id, fiscal_year, expense_type_id, allocated_pba, deleted_at,
                allocated_received, transfer_in, transfer_out,
                ministry_id, department_id, division_id, section_id) VALUES
                (1, 2569, 1, 100, NULL, 80, 20, 5, 10, 11, 12, 13);"
        );
    }

    private function authenticate(int $userId): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue($userId);
    }

    /** @return array<string,callable(): void> */
    private function actions(): array
    {
        return [
            'years' => fn () => $this->controller->years(false),
            'byExpenseCategory' => fn () => $this->controller->byExpenseCategory(false),
            'byActivity' => fn () => $this->controller->byActivity(false),
            'byParentRollup' => fn () => $this->controller->byParentRollup(false),
            'byAgency' => fn () => $this->controller->byAgency(false),
        ];
    }

    private function runAction(callable $action): void
    {
        ob_start();
        try {
            $action();
        } finally {
            ob_get_clean();
        }
    }

    public function test_every_action_rejects_a_user_without_report_view(): void
    {
        $this->authenticate(10);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);
            $this->assertSame(403, ApiResponse::$lastStatus, $name);
            $this->assertSame(false, ApiResponse::$lastBody['success'] ?? null, $name);
        }
    }

    public function test_every_action_allows_a_user_with_report_view(): void
    {
        $this->authenticate(11);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);
            $this->assertSame(200, ApiResponse::$lastStatus, $name);
            $this->assertTrue(ApiResponse::$lastBody['success'] ?? false, $name);
            $this->assertExpenseRowVisible($name);
        }
    }

    public function test_super_admin_is_allowed_without_report_view_grant(): void
    {
        $this->authenticate(12);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);
            $this->assertSame(200, ApiResponse::$lastStatus, $name);
            $this->assertTrue(ApiResponse::$lastBody['success'] ?? false, $name);
            $this->assertExpenseRowVisible($name);
        }
    }

    private function assertExpenseRowVisible(string $action): void
    {
        if ($action !== 'byExpenseCategory') {
            return;
        }
        $rows = ApiResponse::$lastBody['data'] ?? [];
        $this->assertCount(1, $rows, $action);
        $this->assertEquals(100, $rows[0]['allocated_pba'] ?? null, $action);
        $this->assertEquals(95, $rows[0]['net_budget'] ?? null, $action);
    }
}
