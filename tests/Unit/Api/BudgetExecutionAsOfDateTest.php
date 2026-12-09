<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\BudgetExecutionController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * ?as_of_date= transport: a valid close-of-period date is resolved and handed
 * to the service; a malformed one is a 422 Thai validation error (never a
 * silent fallback to the latest snapshot).
 */
final class BudgetExecutionAsOfDateTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT)');
        $this->pdo->exec("INSERT INTO users (id, role, is_active, email, name_th) VALUES (3, 'admin', 1, 'admin@test.local', 'ผู้ทดสอบ')");
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue(3);
        $_GET = [];
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_GET = [];
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        Database::resetInstance();
        parent::tearDown();
    }

    public function test_valid_as_of_date_is_forwarded(): void
    {
        $_GET = ['as_of_date' => '2025-09-30'];

        $this->assertSame(['2025-09-30', null], $this->resolveAsOfDate());
    }

    public function test_absent_as_of_date_stays_null(): void
    {
        $this->assertSame([null, null], $this->resolveAsOfDate());
    }

    public function test_malformed_as_of_date_returns_422(): void
    {
        $_GET = ['as_of_date' => '30/09/2025'];

        ob_start();
        (new BudgetExecutionController())->report(false);
        ob_end_clean();

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertFalse(ApiResponse::$lastBody['success']);
        $this->assertSame(
            'รูปแบบวันที่ต้องเป็น YYYY-MM-DD',
            ApiResponse::$lastBody['details']['as_of_date']
        );
    }

    /** @return array{0:?string,1:?string} */
    private function resolveAsOfDate(): array
    {
        $method = new \ReflectionMethod(BudgetExecutionController::class, 'resolveAsOfDate');

        return $method->invoke(new BudgetExecutionController());
    }
}
