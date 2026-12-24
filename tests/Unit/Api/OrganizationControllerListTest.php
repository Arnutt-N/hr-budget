<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\OrganizationController;
use App\Api\Responses\ApiResponse;
use App\Core\Database;
use App\Core\Jwt;
use PDO;
use PHPUnit\Framework\TestCase;

final class OrganizationControllerListTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE organizations (
            id INTEGER PRIMARY KEY, parent_id INTEGER, code TEXT, name_th TEXT, abbreviation TEXT,
            org_type TEXT, level INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0
        )');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, is_active INTEGER, email TEXT, name_th TEXT)');
        $this->pdo->exec("INSERT INTO users (id, role, is_active, email, name_th) VALUES (3, 'admin', 1, 'admin@test.local', 'ผู้ดูแล')");
        $this->pdo->exec("INSERT INTO organizations (id, code, name_th, org_type, level, sort_order) VALUES
            (1, 'MOJ', 'กระทรวงยุติธรรม', 'ministry', 0, 1),
            (2, 'MOJ-OPS', 'สำนักงานปลัดกระทรวงยุติธรรม', 'department', 1, 1),
            (3, 'OPS-HR', 'กองบริหารทรัพยากรบุคคล', 'division', 2, 12),
            (4, 'JP-50', 'สำนักงานยุติธรรมจังหวัดเชียงใหม่', 'province', 4, 1)");
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue(3);
        $_GET['page'] = '1';
        $_GET['per_page'] = '50';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION'], $_GET['page'], $_GET['per_page'], $_GET['org_types']);
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        Database::resetInstance();
        parent::tearDown();
    }

    public function test_list_without_filter_returns_every_level(): void
    {
        $this->list();

        $this->assertSame(200, ApiResponse::$lastStatus);
        $this->assertSame(4, ApiResponse::$lastBody['meta']['total']);
    }

    public function test_org_types_filter_keeps_only_ministry_and_department(): void
    {
        $_GET['org_types'] = 'ministry,department';

        $this->list();

        $this->assertSame(200, ApiResponse::$lastStatus);
        $codes = array_column(ApiResponse::$lastBody['data'], 'code');
        sort($codes);
        $this->assertSame(['MOJ', 'MOJ-OPS'], $codes);
        $this->assertSame(2, ApiResponse::$lastBody['meta']['total']);
    }

    public function test_unknown_org_type_is_a_validation_error(): void
    {
        $_GET['org_types'] = 'ministry,garbage';

        $this->list();

        $this->assertSame(422, ApiResponse::$lastStatus);
        $this->assertArrayHasKey('org_types', ApiResponse::$lastBody['details']);
    }

    private function list(): void
    {
        ob_start();
        (new OrganizationController())->list(false);
        ob_end_clean();
    }
}
