<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateRoleDto;
use App\Dtos\UpdateRoleDto;
use App\Services\RoleService;

final class RoleServiceTest extends RbacSqliteTestCase
{
    public function test_create_rolls_back_the_role_when_permission_insert_fails(): void
    {
        $admin = $this->makeAdmin();
        $this->pdo->exec('DROP TABLE role_permissions');

        $result = (new RoleService())->create($admin, new CreateRoleDto(
            code: 'auditor',
            nameTh: 'ผู้ตรวจสอบ',
            permissions: ['role.manage'],
        ));

        $this->assertFalse($result['ok']);
        $this->assertNull(Database::queryOne('SELECT id FROM roles WHERE code = ?', ['auditor']));
    }

    public function test_update_rolls_back_the_role_fields_when_permission_insert_fails(): void
    {
        $admin = $this->makeAdmin();
        $roleId = Database::insert('roles', [
            'code' => 'custom_auditor',
            'name_th' => 'เดิม',
            'is_system' => 0,
            'is_active' => 1,
        ]);
        $this->pdo->exec('DROP TABLE role_permissions');

        $result = (new RoleService())->update($admin, $roleId, new UpdateRoleDto(
            nameTh: 'ใหม่',
            permissions: ['role.manage'],
        ));

        $this->assertFalse($result['ok']);
        $row = Database::queryOne('SELECT name_th FROM roles WHERE id = ?', [$roleId]);
        $this->assertSame('เดิม', $row['name_th']);
    }

    public function test_non_super_role_manage_cannot_attach_permissions_they_do_not_hold(): void
    {
        $org = $this->makeOrg(null, 0);
        // Create a delegated role manager holding only role.manage + budget.view
        $delegatedRoleId = Database::insert('roles', [
            'code' => 'role_mgr',
            'name_th' => 'ผู้จัดการบทบาท',
            'is_system' => 0,
            'is_active' => 1,
        ]);
        $roleManagePid = (int) Database::queryOne("SELECT id FROM permissions WHERE code = 'role.manage'")['id'];
        $budgetViewPid = (int) Database::queryOne("SELECT id FROM permissions WHERE code = 'budget.view'")['id'];
        Database::insert('role_permissions', ['role_id' => $delegatedRoleId, 'permission_id' => $roleManagePid]);
        Database::insert('role_permissions', ['role_id' => $delegatedRoleId, 'permission_id' => $budgetViewPid]);

        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'role_mgr', 'organization', $org);

        $service = new RoleService();

        // Attaching user.manage (not held by actor) must fail
        $badCreate = $service->create($actor, new CreateRoleDto(
            code: 'escalator',
            nameTh: 'ยกระดับ',
            permissions: ['budget.view', 'user.manage'],
        ));
        $this->assertFalse($badCreate['ok']);
        $this->assertSame('forbidden_permissions', $badCreate['error']);
        $this->assertNull(Database::queryOne("SELECT id FROM roles WHERE code = 'escalator'"));

        // Creating within held subset succeeds
        $goodCreate = $service->create($actor, new CreateRoleDto(
            code: 'budget_reader',
            nameTh: 'ผู้อ่านงบ',
            permissions: ['budget.view'],
        ));
        $this->assertTrue($goodCreate['ok']);

        // Updating own-subset role to add org.manage fails
        $badUpdate = $service->update($actor, (int) $goodCreate['id'], new UpdateRoleDto(
            permissions: ['budget.view', 'org.manage'],
        ));
        $this->assertFalse($badUpdate['ok']);
        $this->assertSame('forbidden_permissions', $badUpdate['error']);

        // Updating or deleting org_admin (which carries user.manage) fails
        $orgAdminId = $this->roleId('org_admin');
        $this->assertSame('forbidden_permissions', $service->update($actor, $orgAdminId, new UpdateRoleDto(nameTh: 'X'))['error']);
        $this->assertSame('forbidden_permissions', $service->delete($actor, $orgAdminId)['error']);
    }

    public function test_delete_maps_a_grant_inserted_after_the_check_to_role_in_use(): void
    {
        $admin = $this->makeAdmin();
        $roleId = Database::insert('roles', [
            'code' => 'racing_role',
            'name_th' => 'บทบาททดสอบ',
            'is_system' => 0,
            'is_active' => 1,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec("CREATE TRIGGER add_grant_before_role_delete BEFORE DELETE ON roles BEGIN INSERT INTO user_access_grants (user_id, role_id, scope_type, scope_ref_id, is_active) VALUES (999, OLD.id, 'organization', 1, 1); END");

        $result = (new RoleService())->delete($admin, $roleId);

        $this->assertFalse($result['ok']);
        $this->assertSame('role_in_use', $result['error']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM roles WHERE id = ?', [$roleId]));
    }

    public function test_delete_refuses_a_role_that_still_has_grants(): void
    {
        $admin = $this->makeAdmin();
        $org = $this->makeOrg(null, 0);
        $member = $this->makeUser('viewer');
        $this->grant($member['id'], 'budget_editor', 'organization', $org);
        $roleId = $this->roleId('budget_editor');

        $blocked = (new RoleService())->delete($admin, $roleId);
        $this->assertSame('role_in_use', $blocked['error']);

        $this->pdo->exec('DELETE FROM user_access_grants');
        $this->assertTrue((new RoleService())->delete($admin, $roleId)['ok']);
        $this->assertSame('not_found', (new RoleService())->delete($admin, $roleId)['error']);
    }
}
