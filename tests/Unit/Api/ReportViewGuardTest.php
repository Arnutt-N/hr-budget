<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\CommitmentController;
use App\Api\Controllers\MtefController;
use App\Api\Controllers\PlanVsActualController;
use App\Api\Controllers\QuarterlyPlanController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Every read action of the four report controllers answers 403 to a caller
 * without report.view, the permission the SPA routes already gate on.
 *
 * The SQLite fixture holds the RBAC tables only. A caller with report.view
 * therefore passes the guard and reaches the service, whose tables are absent
 * or whose own scope check may still answer 403. The assertion for that caller
 * is only that the guard's own denial never appears. The 200 for allowed roles
 * is covered on the real stack by the PR 08 sweep.
 */
final class ReportViewGuardTest extends TestCase
{
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงาน';

    private PDO $pdo;
    private string|false $errorLog;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT);
             CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name_th TEXT, resource TEXT);
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER, PRIMARY KEY(role_id, permission_id));
             CREATE TABLE user_access_grants (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER, role_id INTEGER,
                scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE organizations (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, parent_id INTEGER, is_active INTEGER DEFAULT 1);
             INSERT INTO users (id, role, is_active, email, name_th) VALUES
                (10, 'viewer', 1, 'viewer@test.local', 'ผู้ไม่มีสิทธิ์'),
                (11, 'viewer', 1, 'reporter@test.local', 'ผู้มีสิทธิ์'),
                (12, 'admin', 1, 'admin@test.local', 'ผู้ดูแลระบบ');
             INSERT INTO permissions (code, name_th, resource) VALUES
                ('report.view', 'ดูรายงาน', 'report'),
                ('budget.view', 'ดูงบประมาณ', 'budget');
             INSERT INTO roles (code, name_th, is_active) VALUES ('reporter', 'ผู้ดูรายงาน', 1);
             INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p
                 WHERE r.code = 'reporter' AND p.code IN ('report.view', 'budget.view');
             INSERT INTO user_access_grants (user_id, role_id, scope_type, scope_ref_id, is_active)
                SELECT 11, r.id, 'all', NULL, 1 FROM roles r WHERE r.code = 'reporter';"
        );

        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        $_GET = ['fiscal_year' => '2569', 'base_fiscal_year' => '2569'];
        $_SERVER['HTTP_AUTHORIZATION'] = '';

        // A caller past the guard makes the controller log the service error.
        $this->errorLog = ini_get('error_log');
        ini_set('error_log', (string) tempnam(sys_get_temp_dir(), 'report-view-guard-'));
    }

    protected function tearDown(): void
    {
        $log = (string) ini_get('error_log');
        ini_set('error_log', $this->errorLog === false ? '' : $this->errorLog);
        if ($log !== '' && is_file($log)) {
            unlink($log);
        }
        $_GET = [];
        unset($_SERVER['HTTP_AUTHORIZATION']);
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        Database::resetInstance();
        parent::tearDown();
    }

    private function authenticate(int $userId): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue($userId);
    }

    /** @return array<string,callable(): void> */
    private function actions(): array
    {
        $mtef = new MtefController();
        $planVsActual = new PlanVsActualController();
        $quarterly = new QuarterlyPlanController();
        $commitment = new CommitmentController();

        return [
            'MtefController::summary' => fn () => $mtef->summary(false),
            'MtefController::byAgency' => fn () => $mtef->byAgency(false),
            'MtefController::nonBudgetaryFunds' => fn () => $mtef->nonBudgetaryFunds(false),
            'PlanVsActualController::summary' => fn () => $planVsActual->summary(false),
            'PlanVsActualController::hierarchy' => fn () => $planVsActual->hierarchy(false),
            'PlanVsActualController::export' => fn () => $planVsActual->export(false),
            'QuarterlyPlanController::list' => fn () => $quarterly->list(false),
            'QuarterlyPlanController::vsActual' => fn () => $quarterly->vsActual(false),
            'CommitmentController::list' => fn () => $commitment->list(false),
            'CommitmentController::show' => fn () => $commitment->show('1', false),
            'CommitmentController::summary' => fn () => $commitment->summary(false),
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

    public function test_every_read_action_rejects_a_caller_without_report_view(): void
    {
        $this->authenticate(10);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);

            $this->assertSame(403, ApiResponse::$lastStatus, $name);
            $this->assertSame(self::VIEW_DENIED, ApiResponse::$lastBody['error'] ?? null, $name);
        }
    }

    public function test_every_read_action_lets_a_caller_with_report_view_past_the_guard(): void
    {
        $this->authenticate(11);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);

            $this->assertNotSame(self::VIEW_DENIED, ApiResponse::$lastBody['error'] ?? null, $name);
        }
    }

    public function test_every_read_action_lets_the_legacy_admin_past_the_guard(): void
    {
        $this->authenticate(12);

        foreach ($this->actions() as $name => $action) {
            ApiResponse::$lastStatus = null;
            ApiResponse::$lastBody = null;
            $this->runAction($action);

            $this->assertNotSame(self::VIEW_DENIED, ApiResponse::$lastBody['error'] ?? null, $name);
        }
    }
}
