<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Core\Jwt;
use App\Dtos\CreateUserDto;
use App\Dtos\UpdateUserDto;
use App\Services\UserService;

final class UserServiceTest extends RbacSqliteTestCase
{
    public function test_list_applies_each_permission_scope_before_pagination(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $managerRole = Database::insert('roles', ['code' => 'scoped_manager', 'name_th' => 'Manager']);
        $readerRole = Database::insert('roles', ['code' => 'scoped_request_reader', 'name_th' => 'Reader']);
        foreach ([$managerRole => 'user.manage', $readerRole => 'request.view'] as $roleId => $permission) {
            $id = Database::queryOne('SELECT id FROM permissions WHERE code = ?', [$permission])['id'];
            Database::insert('role_permissions', ['role_id' => $roleId, 'permission_id' => $id]);
        }
        $this->grant($actor['id'], 'scoped_manager', 'organization', $orgA);
        $this->grant($actor['id'], 'scoped_request_reader', 'organization', $orgB);
        $this->grant($target['id'], 'scoped_request_reader', 'organization', $orgA);
        $page = $this->service()->list($actor, 1, 1);
        $this->assertSame(1, $page['meta']['total']);
        $this->assertSame($actor['id'], (int) $page['data'][0]['id']);
        $this->assertNull($this->service()->findByIdForActor($actor, $target['id']));
    }

    public function test_all_scope_manager_does_not_list_unsupported_grant_scope(): void
    {
        $actor = $this->makeUser();
        $this->grant($actor['id'], 'org_admin', 'all', null);
        $target = $this->makeUser();
        Database::insert('roles', ['code' => 'empty_role', 'name_th' => 'Empty']);
        $this->grant($target['id'], 'empty_role', 'region', 1);

        $page = $this->service()->list($actor);
        $this->assertSame(1, $page['meta']['total']);
        $this->assertNotContains($target['id'], array_map('intval', array_column($page['data'], 'id')));
        $this->assertNull($this->service()->findByIdForActor($actor, $target['id']));
    }
    private string $jwtDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jwtDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jwt_user_service_' . bin2hex(random_bytes(4));
        mkdir($this->jwtDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->jwtDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->jwtDir);
        parent::tearDown();
    }

    private function service(): UserService
    {
        return new UserService(jwtDir: $this->jwtDir);
    }

    /** @return array{id:int,role:string} */
    private function orgAdminActor(int $orgId): array
    {
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'org_admin', 'organization', $orgId);
        return $actor;
    }

    public function test_create_user_hashes_password(): void
    {
        $admin = $this->makeAdmin();
        $dto = new CreateUserDto('test@example.com', 'secret123', 'Test User', role: 'editor');

        $result = $this->service()->create($admin, $dto);
        $this->assertTrue($result['ok']);
        $id = (int) $result['id'];

        $row = Database::queryOne('SELECT password FROM users WHERE id = ?', [$id]);
        $this->assertTrue(password_verify('secret123', $row['password']));
    }

    public function test_create_user_without_permission_fails(): void
    {
        $viewer = $this->makeUser('viewer');
        $dto = new CreateUserDto('test@example.com', 'secret123', 'Test User');

        $result = $this->service()->create($viewer, $dto);
        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden', $result['error']);
    }

    public function test_create_user_duplicate_email_fails(): void
    {
        $admin = $this->makeAdmin();
        $dto = new CreateUserDto('test@example.com', 'secret123', 'Test User');

        $first = $this->service()->create($admin, $dto);
        $this->assertTrue($first['ok']);

        $second = $this->service()->create($admin, $dto);
        $this->assertFalse($second['ok']);
        $this->assertSame('duplicate_email', $second['error']);
    }

    public function test_update_user_hashes_new_password(): void
    {
        $admin = $this->makeAdmin();
        $id = (int) $this->service()->create($admin, new CreateUserDto('test@example.com', 'oldpass', 'Test User'))['id'];

        $result = $this->service()->update($admin, $id, new UpdateUserDto(password: 'newpass'));
        $this->assertTrue($result['ok']);

        $row = Database::queryOne('SELECT password FROM users WHERE id = ?', [$id]);
        $this->assertTrue(password_verify('newpass', $row['password']));
        $this->assertFalse(password_verify('oldpass', $row['password']));
    }

    public function test_update_without_permission_fails(): void
    {
        $admin = $this->makeAdmin();
        $viewer = $this->makeUser('viewer');
        $id = (int) $this->service()->create($admin, new CreateUserDto('test@example.com', 'secret', 'Test'))['id'];

        $result = $this->service()->update($viewer, $id, new UpdateUserDto(name: 'New Name'));
        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden', $result['error']);
    }

    public function test_self_delete_fails(): void
    {
        $admin = $this->makeAdmin();
        $result = $this->service()->delete($admin, $admin['id']);
        $this->assertFalse($result['ok']);
        $this->assertSame('cannot_self_delete', $result['error']);
    }

    public function test_delete_other_user_succeeds_and_revokes_jwt(): void
    {
        $admin = $this->makeAdmin();
        $userId = (int) $this->service()->create($admin, new CreateUserDto('user@example.com', 'secret', 'User'))['id'];

        $result = $this->service()->delete($admin, $userId);
        $this->assertTrue($result['ok']);
        $this->assertTrue(Jwt::isUserRevoked($userId, 0, $this->jwtDir));
    }

    public function test_find_by_id_excludes_password(): void
    {
        $admin = $this->makeAdmin();
        $id = (int) $this->service()->create($admin, new CreateUserDto('test@example.com', 'secret', 'Test'))['id'];

        $user = $this->service()->findByIdForActor($admin, $id);
        $this->assertNotNull($user);
        $this->assertArrayNotHasKey('password', $user);
        $this->assertSame('test@example.com', $user['email']);
    }

    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = $this->makeAdmin();
        $result = $this->service()->update($admin, $admin['id'], new UpdateUserDto(role: 'viewer'));

        $this->assertFalse($result['ok']);
        $this->assertSame('cannot_self_change_role', $result['error']);
        $row = Database::queryOne('SELECT role FROM users WHERE id = ?', [$admin['id']]);
        $this->assertSame('admin', $row['role']);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->makeAdmin();
        $result = $this->service()->update($admin, $admin['id'], new UpdateUserDto(isActive: false));

        $this->assertFalse($result['ok']);
        $this->assertSame('cannot_self_deactivate', $result['error']);
        $row = Database::queryOne('SELECT is_active FROM users WHERE id = ?', [$admin['id']]);
        $this->assertSame(1, (int) $row['is_active']);
    }

    public function test_password_change_deactivation_and_role_change_revoke_tokens(): void
    {
        $admin = $this->makeAdmin();

        $u1 = 900101;
        $u2 = 900102;
        $u3 = 900103;
        foreach ([$u1, $u2, $u3] as $uid) {
            $this->pdo->exec(
                "INSERT INTO users (id, email, password, name, role, is_active)
                 VALUES ($uid, 't{$uid}@example.com', 'hash', 'Target', 'editor', 1)"
            );
        }

        $this->assertTrue($this->service()->update($admin, $u1, new UpdateUserDto(password: 'newpass'))['ok']);
        $this->assertTrue(Jwt::isUserRevoked($u1, 0, $this->jwtDir));

        $this->assertTrue($this->service()->update($admin, $u2, new UpdateUserDto(isActive: false))['ok']);
        $this->assertTrue(Jwt::isUserRevoked($u2, 0, $this->jwtDir));

        $this->assertTrue($this->service()->update($admin, $u3, new UpdateUserDto(role: 'viewer'))['ok']);
        $this->assertTrue(Jwt::isUserRevoked($u3, 0, $this->jwtDir));
    }

    public function test_org_admin_cannot_self_elevate_to_admin_or_create_admin(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);

        $elevate = $this->service()->update($actor, $actor['id'], new UpdateUserDto(role: 'admin'));
        $this->assertFalse($elevate['ok']);
        $this->assertSame('forbidden_admin_role', $elevate['error']);
        $row = Database::queryOne('SELECT role FROM users WHERE id = ?', [$actor['id']]);
        $this->assertSame('editor', $row['role']);

        // Creating an admin user blocked
        $createAdmin = $this->service()->create($actor, new CreateUserDto('newadmin@example.com', 'secret123', 'New Admin', role: 'admin'));
        $this->assertFalse($createAdmin['ok']);
        $this->assertSame('forbidden_admin_role', $createAdmin['error']);
    }

    public function test_org_admin_can_self_edit_when_keeping_own_role(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);

        $selfEdit = $this->service()->update($actor, $actor['id'], new UpdateUserDto(name: 'Updated Name', role: 'editor', isActive: true));
        $this->assertTrue($selfEdit['ok']);

        $row = Database::queryOne('SELECT name, role FROM users WHERE id = ?', [$actor['id']]);
        $this->assertSame('Updated Name', $row['name']);
        $this->assertSame('editor', $row['role']);

        // Changing own role to viewer is still blocked
        $demoteSelf = $this->service()->update($actor, $actor['id'], new UpdateUserDto(role: 'viewer'));
        $this->assertFalse($demoteSelf['ok']);
        $this->assertSame('cannot_self_change_role', $demoteSelf['error']);
    }

    public function test_org_admin_cannot_view_mutate_or_delete_global_admin_or_other_org_users(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $childA = $this->makeOrg($orgA, 1);
        $orgB = $this->makeOrg(null, 0);

        $superAdmin = $this->makeAdmin();
        $actor = $this->orgAdminActor($orgA);

        $inSubtree = $this->makeUser('viewer');
        $this->grant($inSubtree['id'], 'viewer', 'organization', $childA);

        $inOtherOrg = $this->makeUser('viewer');
        $this->grant($inOtherOrg['id'], 'viewer', 'organization', $orgB);

        $unscopedUser = $this->makeUser('viewer');

        $delSuper = $this->service()->delete($actor, $superAdmin['id']);
        $this->assertFalse($delSuper['ok']);
        $this->assertSame('forbidden', $delSuper['error']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM users WHERE id = ?', [$superAdmin['id']]));

        // Update / show global admin blocked
        $this->assertFalse($this->service()->update($actor, $superAdmin['id'], new UpdateUserDto(name: 'Hacked'))['ok']);
        $this->assertNull($this->service()->findByIdForActor($actor, $superAdmin['id']));

        // Other-org and unscoped users blocked
        $this->assertFalse($this->service()->delete($actor, $inOtherOrg['id'])['ok']);
        $this->assertFalse($this->service()->update($actor, $inOtherOrg['id'], new UpdateUserDto(name: 'X'))['ok']);
        $this->assertNull($this->service()->findByIdForActor($actor, $inOtherOrg['id']));
        $this->assertNull($this->service()->findByIdForActor($actor, $unscopedUser['id']));

        // Creating a user anchors them to actor's org so they appear in scoped list
        $created = $this->service()->create($actor, new CreateUserDto('sub@example.com', 'secret123', 'Sub User', role: 'editor'));
        $this->assertTrue($created['ok']);
        $createdId = (int) $created['id'];

        $listed = $this->service()->list($actor);
        $listedIds = array_map(static fn (array $u): int => (int) $u['id'], $listed['data']);
        $this->assertContains($actor['id'], $listedIds);
        $this->assertContains($inSubtree['id'], $listedIds);
        $this->assertContains($createdId, $listedIds);
        $this->assertNotContains($superAdmin['id'], $listedIds);
        $this->assertNotContains($inOtherOrg['id'], $listedIds);
        $this->assertNotContains($unscopedUser['id'], $listedIds);

        // In-subtree user can be updated and deleted
        $this->assertTrue($this->service()->update($actor, $inSubtree['id'], new UpdateUserDto(name: 'Sub Updated'))['ok']);
        $this->assertTrue($this->service()->delete($actor, $createdId)['ok']);
    }

    public function test_org_admin_cannot_takeover_or_delete_privileged_colleague_in_own_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);

        // Colleague in the same org holding super_admin (is_system=1) via access grant
        $superViaGrant = $this->makeUser('editor');
        $this->grant($superViaGrant['id'], 'super_admin', 'organization', $org);

        // Colleague in the same org holding a role with role.manage (actor lacks role.manage)
        $roleMgrId = Database::insert('roles', [
            'code' => 'sub_role_mgr',
            'name_th' => 'Role Manager',
            'is_system' => 0,
            'is_active' => 1,
        ]);
        $roleManagePid = (int) Database::queryOne("SELECT id FROM permissions WHERE code = 'role.manage'")['id'];
        Database::insert('role_permissions', ['role_id' => $roleMgrId, 'permission_id' => $roleManagePid]);
        $higherColleague = $this->makeUser('editor');
        $this->grant($higherColleague['id'], 'sub_role_mgr', 'organization', $org);

        foreach ([$superViaGrant, $higherColleague] as $target) {
            $this->assertNull($this->service()->findByIdForActor($actor, $target['id']));
            $upd = $this->service()->update($actor, $target['id'], new UpdateUserDto(password: 'pwned123'));
            $this->assertFalse($upd['ok']);
            $this->assertSame('forbidden', $upd['error']);
            $del = $this->service()->delete($actor, $target['id']);
            $this->assertFalse($del['ok']);
            $this->assertSame('forbidden', $del['error']);
        }
    }

    public function test_viewer_org_admin_cannot_create_or_promote_editor_and_all_viewer_grant_does_not_widen_scope(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);

        $actor = $this->makeUser('viewer');
        $this->grant($actor['id'], 'org_admin', 'organization', $orgA);
        // Separate read-only grant with scope_type='all' must not expand user.manage to orgB.
        $this->grant($actor['id'], 'viewer', 'all', null);

        $otherUser = $this->makeUser('viewer');
        $this->grant($otherUser['id'], 'viewer', 'organization', $orgB);

        // Viewer org_admin cannot mint an editor account (Vault ROLES_MUTATE escalation)
        $createEditor = $this->service()->create($actor, new CreateUserDto('ed@example.com', 'secret123', 'Ed', role: 'editor'));
        $this->assertFalse($createEditor['ok']);
        $this->assertSame('forbidden_admin_role', $createEditor['error']);

        // Cannot manage user in orgB despite having viewer(all)
        $this->assertNull($this->service()->findByIdForActor($actor, $otherUser['id']));
        $this->assertFalse($this->service()->delete($actor, $otherUser['id'])['ok']);
        $listedIds = array_map(static fn (array $u): int => (int) $u['id'], $this->service()->list($actor)['data']);
        $this->assertNotContains($otherUser['id'], $listedIds);
    }

    public function test_non_super_all_scope_user_manage_has_accurate_pagination_total(): void
    {
        $this->makeAdmin();
        $this->makeAdmin();
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'org_admin', 'all', null);
        $u1 = $this->makeUser('viewer');

        $page = $this->service()->list($actor, 1, 1);
        $this->assertSame(2, $page['meta']['total']);
        $this->assertSame(2, $page['meta']['total_pages']);
        $this->assertCount(1, $page['data']);
        $this->assertNotSame('admin', $page['data'][0]['role']);
        $page2 = $this->service()->list($actor, 2, 1);
        $this->assertCount(1, $page2['data']);
        $this->assertSame($u1['id'], (int) $page2['data'][0]['id']);
    }

    public function test_org_admin_create_rolls_back_when_viewer_anchor_role_unavailable(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $this->pdo->exec("UPDATE roles SET is_active = 0 WHERE code = 'viewer'");

        $res = $this->service()->create($actor, new CreateUserDto('orphan@example.com', 'secret123', 'Orphan'));
        $this->assertFalse($res['ok']);
        $this->assertSame('anchor_role_unavailable', $res['error']);
        $this->assertNull(Database::queryOne("SELECT id FROM users WHERE email = 'orphan@example.com'"));
    }

    public function test_user_with_only_an_inactive_grant_is_not_listed_or_manageable(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $stale = $this->makeUser('viewer');
        Database::insert('user_access_grants', [
            'user_id' => $stale['id'], 'role_id' => $this->roleId('viewer'),
            'scope_type' => 'organization', 'scope_ref_id' => $org, 'is_active' => 0,
        ]);

        $ids = array_map('intval', array_column($this->service()->list($actor)['data'], 'id'));
        $this->assertNotContains($stale['id'], $ids);
        $this->assertNull($this->service()->findByIdForActor($actor, $stale['id']));
    }

    public function test_inactive_grant_in_another_org_does_not_hide_an_active_member(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);
        $member = $this->makeUser('viewer');
        $this->grant($member['id'], 'viewer', 'organization', $orgA);
        Database::insert('user_access_grants', [
            'user_id' => $member['id'], 'role_id' => $this->roleId('viewer'),
            'scope_type' => 'organization', 'scope_ref_id' => $orgB, 'is_active' => 0,
        ]);

        $page = $this->service()->list($actor);
        $this->assertContains($member['id'], array_map('intval', array_column($page['data'], 'id')));
        $this->assertNotNull($this->service()->findByIdForActor($actor, $member['id']));
    }

    public function test_unmanageable_privileged_colleague_is_absent_from_list_and_total(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $colleague = $this->makeUser('editor');
        $this->grant($colleague['id'], 'org_admin', 'organization', $org);
        $this->grant($colleague['id'], 'super_admin', 'organization', $org);

        $page = $this->service()->list($actor);

        $this->assertNotContains($colleague['id'], array_map('intval', array_column($page['data'], 'id')));
        $this->assertSame(1, $page['meta']['total']);
        $this->assertNull($this->service()->findByIdForActor($actor, $colleague['id']));
    }

    public function test_viewer_org_admin_can_edit_an_editor_without_changing_the_role(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->makeUser('viewer');
        $this->grant($actor['id'], 'org_admin', 'organization', $org);
        $editor = $this->makeUser('editor');
        $this->grant($editor['id'], 'viewer', 'organization', $org);

        $res = $this->service()->update($actor, $editor['id'], new UpdateUserDto(name: 'Renamed', role: 'editor'));

        $this->assertTrue($res['ok']);
        $this->assertSame('Renamed', Database::queryOne('SELECT name FROM users WHERE id = ?', [$editor['id']])['name']);
    }

    public function test_find_by_id_returns_only_safe_columns(): void
    {
        $user = $this->makeUser('viewer');

        $row = $this->service()->findById($user['id']);

        $this->assertSame(
            ['id', 'email', 'name', 'role', 'is_active', 'department', 'created_at', 'updated_at', 'last_login_at'],
            array_values(array_filter(array_keys($row), 'is_string'))
        );
    }

    public function test_failed_delete_keeps_the_user_and_the_session(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $this->pdo->exec('CREATE TABLE budget_requests (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec("INSERT INTO budget_requests (id, user_id) VALUES (1, {$target['id']})");

        $result = $this->service()->delete($admin, $target['id']);

        $this->assertFalse($result['ok']);
        $this->assertSame('delete_conflict', $result['error']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM users WHERE id = ?', [$target['id']]));
        $this->assertFalse(Jwt::isUserRevoked($target['id'], 0, $this->jwtDir));
    }

    public function test_failed_update_keeps_the_session(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $this->pdo->exec('CREATE TRIGGER reject_user_update BEFORE UPDATE ON users BEGIN SELECT RAISE(ABORT, \'blocked\'); END');

        $result = $this->service()->update($admin, $target['id'], new UpdateUserDto(password: 'newpass'));

        $this->assertFalse($result['ok']);
        $this->assertSame('update_conflict', $result['error']);
        $this->assertFalse(Jwt::isUserRevoked($target['id'], 0, $this->jwtDir));
    }

    public function test_update_fails_closed_when_the_marker_store_is_unwritable(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $notADir = tempnam(sys_get_temp_dir(), 'jwt_block_');
        $this->assertNotFalse($notADir);

        try {
            $result = (new UserService(jwtDir: $notADir))->update($admin, $target['id'], new UpdateUserDto(password: 'newpass'));

            $this->assertFalse($result['ok']);
            $this->assertSame('revoke_failed', $result['error']);
            $row = Database::queryOne('SELECT password FROM users WHERE id = ?', [$target['id']]);
            $this->assertSame('x', $row['password']);
        } finally {
            @unlink($notADir);
        }
    }

    public function test_delete_fails_closed_when_the_marker_store_is_unwritable(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $notADir = tempnam(sys_get_temp_dir(), 'jwt_block_');
        $this->assertNotFalse($notADir);

        try {
            $result = (new UserService(jwtDir: $notADir))->delete($admin, $target['id']);

            $this->assertFalse($result['ok']);
            $this->assertSame('revoke_failed', $result['error']);
            $this->assertNotNull(Database::queryOne('SELECT id FROM users WHERE id = ?', [$target['id']]));
        } finally {
            @unlink($notADir);
        }
    }
}
