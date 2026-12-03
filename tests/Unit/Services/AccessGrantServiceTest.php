<?php
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\AssignGrantDto;
use App\Services\AccessGrantService;

/**
 * Privilege-escalation guards: a non-super actor must not grant access beyond
 * their own reach (privileged/system roles, 'all' scope, or out-of-subtree orgs).
 * Runs on in-memory SQLite seeded by {@see RbacSqliteTestCase}.
 */
class AccessGrantServiceTest extends RbacSqliteTestCase
{
    private AccessGrantService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AccessGrantService();
    }

    /** Non-super actor who is org_admin over $orgId (carries user.manage). */
    private function orgAdminActor(int $orgId): array
    {
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'org_admin', 'organization', $orgId);
        return $actor;
    }

    /** @test */
    public function super_admin_can_assign_all_scope(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('executive'), 'all', null);

        $result = $this->service->assign($admin, $target['id'], $dto);

        $this->assertTrue($result['ok']);
    }

    /** @test */
    public function non_super_cannot_list_grants_of_user_outside_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $otherOrg = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser('viewer');
        $this->grant($target['id'], 'viewer', 'organization', $otherOrg);

        $result = $this->service->listForUser($actor, $target['id']);

        $this->assertSame([], $result);
    }

    /** @test */
    public function non_super_cannot_list_grants_of_an_unmanageable_target(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $legacyAdmin = $this->makeUser('admin');
        $this->grant($legacyAdmin['id'], 'viewer', 'organization', $org);

        $this->assertSame([], $this->service->listForUser($actor, $legacyAdmin['id']));
    }

    /** @test */
    public function non_super_can_list_grants_of_user_within_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $child = $this->makeOrg($org, 1);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser('viewer');
        $this->grant($target['id'], 'viewer', 'organization', $child);

        $result = $this->service->listForUser($actor, $target['id']);

        $this->assertCount(1, $result);
    }

    /** @test */
    public function non_super_cannot_assign_all_scope(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('viewer'), 'all', null);

        $result = $this->service->assign($actor, $target['id'], $dto);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_all_scope', $result['error']);
    }

    /** @test */
    public function non_super_cannot_assign_outside_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $otherOrg = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('viewer'), 'organization', $otherOrg);

        $result = $this->service->assign($actor, $target['id'], $dto);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_out_of_scope', $result['error']);
    }

    /** @test */
    public function non_super_can_assign_within_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $child = $this->makeOrg($org, 1);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $this->grant($target['id'], 'viewer', 'organization', $org);
        $dto = new AssignGrantDto($this->roleId('viewer'), 'organization', $child);

        $result = $this->service->assign($actor, $target['id'], $dto);

        $this->assertTrue($result['ok']);
    }

    /** @test */
    public function non_super_cannot_assign_system_role(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('super_admin'), 'organization', $org);

        $result = $this->service->assign($actor, $target['id'], $dto);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_privileged_role', $result['error']);
    }

    /** @test */
    public function duplicate_grant_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $org = $this->makeOrg(null, 0);
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('viewer'), 'organization', $org);

        $first = $this->service->assign($admin, $target['id'], $dto);
        $second = $this->service->assign($admin, $target['id'], $dto);

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
        $this->assertSame('duplicate_grant', $second['error']);
    }

    /** @test */
    public function non_super_cannot_self_grant(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $dto = new AssignGrantDto($this->roleId('viewer'), 'organization', $org);

        $result = $this->service->assign($actor, $actor['id'], $dto);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_self_grant', $result['error']);
    }

    /** @test */
    public function non_super_cannot_grant_role_with_permissions_they_do_not_hold(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'budget_editor', 'organization', $org);
        $target = $this->makeUser();
        $dto = new AssignGrantDto($this->roleId('org_admin'), 'organization', $org);

        $result = $this->service->assign($actor, $target['id'], $dto);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_privileged_role', $result['error']);
    }

    /** @test */
    public function non_super_cannot_self_revoke(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $grantId = (int) Database::queryOne('SELECT id FROM user_access_grants WHERE user_id = ?', [$actor['id']])['id'];

        $result = $this->service->revoke($actor, $grantId);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_self_revoke', $result['error']);
    }

    /** @test */
    public function non_super_cannot_revoke_privileged_role_in_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        // super_admin is is_system=1 → privileged under the same rule as assign().
        $this->grant($target['id'], 'super_admin', 'organization', $org);
        $grantId = (int) Database::queryOne('SELECT id FROM user_access_grants WHERE user_id = ?', [$target['id']])['id'];

        $result = $this->service->revoke($actor, $grantId);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_privileged_role', $result['error']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM user_access_grants WHERE id = ?', [$grantId]));
    }

    /** @test */
    public function non_super_can_revoke_unprivileged_grant_in_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $this->grant($target['id'], 'viewer', 'organization', $org);
        $grantId = (int) Database::queryOne('SELECT id FROM user_access_grants WHERE user_id = ?', [$target['id']])['id'];

        $result = $this->service->revoke($actor, $grantId);

        $this->assertTrue($result['ok']);
        $this->assertNull(Database::queryOne('SELECT id FROM user_access_grants WHERE id = ?', [$grantId]));
    }

    /** @test */
    public function super_admin_can_revoke_any_grant_including_own(): void
    {
        $org = $this->makeOrg(null, 0);
        $target = $this->makeUser();
        $this->grant($target['id'], 'org_admin', 'organization', $org);
        $grantId = (int) Database::queryOne('SELECT id FROM user_access_grants WHERE user_id = ?', [$target['id']])['id'];

        $result = $this->service->revoke($this->makeAdmin(), $grantId);

        $this->assertTrue($result['ok']);
    }

    /** @test */
    public function read_only_grant_in_another_org_does_not_let_org_admin_grant_there(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);
        $this->grant($actor['id'], 'viewer', 'organization', $orgB);
        $target = $this->makeUser();

        $result = $this->service->assign($actor, $target['id'], new AssignGrantDto($this->roleId('org_admin'), 'organization', $orgB));

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_out_of_scope', $result['error']);
    }

    /** @test */
    public function read_only_all_grant_does_not_lock_org_admin_out_of_own_org(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);
        $this->grant($actor['id'], 'viewer', 'all', null);
        $target = $this->makeUser();
        $this->grant($target['id'], 'viewer', 'organization', $orgA);

        $result = $this->service->assign($actor, $target['id'], new AssignGrantDto($this->roleId('executive'), 'organization', $orgA));

        $this->assertTrue($result['ok']);
    }

    /** @test */
    public function read_only_all_grant_does_not_expose_other_org_grants(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);
        $this->grant($actor['id'], 'viewer', 'all', null);
        $target = $this->makeUser();
        $this->grant($target['id'], 'viewer', 'organization', $orgB);

        $this->assertSame([], $this->service->listForUser($actor, $target['id']));
    }

    /** @test */
    public function assigning_to_a_missing_user_reports_user_not_found(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);

        $result = $this->service->assign($actor, 999999, new AssignGrantDto($this->roleId('viewer'), 'organization', $orgA));

        $this->assertSame('user_not_found', $result['error']);
    }

    /** @test */
    public function org_admin_cannot_pull_a_user_of_another_org_out_of_that_orgs_reach(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($orgA);
        $target = $this->makeUser();
        $this->grant($target['id'], 'viewer', 'organization', $orgB);

        $result = $this->service->assign($actor, $target['id'], new AssignGrantDto($this->roleId('viewer'), 'organization', $orgA));

        $this->assertSame('forbidden_target', $result['error']);
    }

    /** @test */
    public function assigning_to_a_missing_organization_is_rejected_and_duplicates_are_named(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser();
        $org = $this->makeOrg(null, 0);

        $missing = $this->service->assign($admin, $target['id'], new AssignGrantDto($this->roleId('viewer'), 'organization', 999999));
        $this->assertSame('org_not_found', $missing['error']);

        $dto = new AssignGrantDto($this->roleId('viewer'), 'organization', $org);
        $this->assertTrue($this->service->assign($admin, $target['id'], $dto)['ok']);
        $this->assertSame('duplicate_grant', $this->service->assign($admin, $target['id'], $dto)['error']);
    }

    /** @test */
    public function org_admin_cannot_revoke_a_grant_of_a_legacy_admin_or_a_higher_permission_target(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $legacyAdmin = $this->makeUser('admin');
        $legacyGrantId = Database::insert('user_access_grants', [
            'user_id' => $legacyAdmin['id'],
            'role_id' => $this->roleId('viewer'),
            'scope_type' => 'organization',
            'scope_ref_id' => $org,
            'is_active' => 1,
        ]);

        $result = $this->service->revoke($actor, $legacyGrantId);

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_target', $result['error']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM user_access_grants WHERE id = ?', [$legacyGrantId]));
    }

    /** @test */
    public function org_admin_cannot_grant_to_an_unmanaged_hidden_user(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();

        $result = $this->service->assign($actor, $target['id'], new AssignGrantDto($this->roleId('viewer'), 'organization', $org));

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_target', $result['error']);
    }

    /** @test */
    public function org_admin_cannot_grant_to_a_higher_permission_target(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->orgAdminActor($org);
        $target = $this->makeUser();
        $roleManagerId = Database::insert('roles', [
            'code' => 'target_role_mgr',
            'name_th' => 'ผู้จัดการบทบาทเป้าหมาย',
            'is_system' => 0,
            'is_active' => 1,
        ]);
        $roleManagePid = (int) Database::queryOne("SELECT id FROM permissions WHERE code = 'role.manage'")['id'];
        Database::insert('role_permissions', ['role_id' => $roleManagerId, 'permission_id' => $roleManagePid]);
        $this->grant($target['id'], 'target_role_mgr', 'organization', $org);

        $result = $this->service->assign($actor, $target['id'], new AssignGrantDto($this->roleId('viewer'), 'organization', $org));

        $this->assertFalse($result['ok']);
        $this->assertSame('forbidden_target', $result['error']);
    }
}
