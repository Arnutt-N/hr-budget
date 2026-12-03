<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\FiscalYearController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

final class FiscalYearControllerListTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE fiscal_years (id INTEGER PRIMARY KEY, year INTEGER, is_current INTEGER, is_closed INTEGER)');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT)');
        $this->pdo->exec("INSERT INTO users (id, role, is_active, email, name_th) VALUES (3, 'viewer', 1, 'viewer@test.local', 'ผู้ทดสอบ')");
        $this->pdo->exec('INSERT INTO fiscal_years (id, year, is_current, is_closed) VALUES (1, 2568, 0, 0), (2, 2569, 1, 0)');
        $_GET['page'] = '1';
        $_GET['per_page'] = '50';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION'], $_GET['page'], $_GET['per_page']);
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        Database::resetInstance();
        parent::tearDown();
    }

    public function test_viewer_can_list_fiscal_years_for_layout_clock(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue(3);

        ob_start();
        (new FiscalYearController())->list(false);
        ob_end_clean();

        $this->assertSame(200, ApiResponse::$lastStatus);
        $this->assertTrue(ApiResponse::$lastBody['success']);
        $this->assertCount(2, ApiResponse::$lastBody['data']);
    }

    public function test_editor_can_still_list_fiscal_years(): void
    {
        $this->pdo->exec("UPDATE users SET role = 'editor' WHERE id = 3");
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue(3);

        ob_start();
        (new FiscalYearController())->list(false);
        ob_end_clean();

        $this->assertSame(200, ApiResponse::$lastStatus);
        $this->assertTrue(ApiResponse::$lastBody['success']);
    }
}