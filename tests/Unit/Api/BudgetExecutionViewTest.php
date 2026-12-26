<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

/** ?view= transport, and who may change the view the report opens with. */
final class BudgetExecutionViewTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT)');
        $this->pdo->exec("INSERT INTO users (id, role, is_active, email, name_th) VALUES
            (3, 'admin', 1, 'admin@test.local', 'ผู้ดูแล'), (4, 'viewer', 1, 'viewer@test.local', 'ผู้ดู')");
        $this->pdo->exec('CREATE TABLE user_access_grants (id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER,
            scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)');
        $this->pdo->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT)');
        $this->reset();
    }

    protected function tearDown(): void
    {
        $this->reset();
        Database::resetInstance();
    }

    private function reset(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_GET = [];
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
    }

    private function call(string $method, int $userId): ?int
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue($userId);
        ob_start();
        (new BudgetExecutionController())->{$method}(false);
        ob_end_clean();

        return ApiResponse::$lastStatus;
    }

    public function test_unknown_view_is_a_422_for_the_report_and_the_export(): void
    {
        foreach (['report', 'export'] as $method) {
            $_GET = ['view' => 'everyone'];
            $this->assertSame(422, $this->call($method, 3), $method);
            $this->assertArrayHasKey('view', ApiResponse::$lastBody['details']);
        }
    }

    public function test_only_an_admin_may_change_the_default_view(): void
    {
        $this->assertSame(403, $this->call('updateDefaultView', 4));
        // The test request has no body, so an admin gets as far as the validation.
        $this->assertSame(422, $this->call('updateDefaultView', 3));
    }
}
