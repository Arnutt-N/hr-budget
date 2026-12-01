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
}
