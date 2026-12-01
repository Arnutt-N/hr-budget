<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateRoleDto;
use App\Dtos\UpdateRoleDto;
use App\Services\RoleService;
use PHPUnit\Framework\TestCase;

final class RoleServiceTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec(
            "CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name_th TEXT,
             name_en TEXT, description TEXT, is_system INTEGER DEFAULT 0,
             is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0)"
        );
        $this->pdo->exec(
            "CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, resource TEXT)"
        );
        $this->pdo->exec(
            "CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)"
        );
        $this->pdo->exec("INSERT INTO permissions (id, code, resource) VALUES (1, 'role.manage', 'rbac'), (2, 'user.manage', 'users')");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_create_rolls_back_the_role_when_permission_insert_fails(): void
    {
        $this->pdo->exec('DROP TABLE role_permissions');

        $id = (new RoleService())->create(new CreateRoleDto(
            code: 'auditor',
            nameTh: 'ผู้ตรวจสอบ',
            permissions: ['role.manage'],
        ));

        $this->assertNull($id);
        $this->assertNull(Database::queryOne('SELECT id FROM roles WHERE code = ?', ['auditor']));
    }

    public function test_update_rolls_back_the_role_fields_when_permission_insert_fails(): void
    {
        $this->pdo->exec(
            "INSERT INTO roles (id, code, name_th, is_system, is_active) VALUES (5, 'auditor', 'เดิม', 0, 1)"
        );
        $this->pdo->exec('DROP TABLE role_permissions');

        $result = (new RoleService())->update(5, new UpdateRoleDto(
            nameTh: 'ใหม่',
            permissions: ['role.manage'],
        ));

        $this->assertFalse($result['ok']);
        $row = Database::queryOne('SELECT name_th FROM roles WHERE id = 5');
        $this->assertSame('เดิม', $row['name_th']);
    }
}