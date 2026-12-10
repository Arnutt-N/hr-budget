<?php
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Dtos\AssignGrantDto;
use App\Services\AccessGrantService;
use App\Services\AccessScopeResolver;

/**
 * Security core: org-subtree expansion, permission union, super-admin bypass.
 * Runs on in-memory SQLite seeded by {@see RbacSqliteTestCase}.
 */
class AccessScopeResolverTest extends RbacSqliteTestCase
{
    private AccessScopeResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new AccessScopeResolver();
    }

    /** @test */
    public function super_admin_bypasses_all_scope(): void
    {
        $scope = $this->resolver->resolve($this->makeAdmin());

        $this->assertTrue($scope['isSuperAdmin']);
        $this->assertTrue($scope['hasAll']);
    }

    /** @test */
    public function organization_scope_expands_to_descendants(): void
    {
        $a = $this->makeOrg(null, 0);     // root
        $b = $this->makeOrg($a, 1);       // child of A
        $c = $this->makeOrg($b, 2);       // grandchild
        $other = $this->makeOrg(null, 0); // unrelated root

        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $a);

        $scope = $this->resolver->resolve($user);

        $this->assertFalse($scope['isSuperAdmin']);
        $this->assertContains($a, $scope['orgIds']);
        $this->assertContains($b, $scope['orgIds']);
        $this->assertContains($c, $scope['orgIds']);
        $this->assertNotContains($other, $scope['orgIds']);
        $this->assertContains('budget.view', $scope['permissions']);
        $this->assertNotContains('budget.edit', $scope['permissions']);
    }

    /** @test */
    public function all_scope_sets_has_all_without_org_list(): void
    {
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'executive', 'all', null);

        $scope = $this->resolver->resolve($user);

        $this->assertTrue($scope['hasAll']);
        $this->assertSame([], $scope['orgIds']);
    }

    public function test_vault_reader_keeps_existing_organization_scope(): void
    {
        $organization = $this->makeOrg(null, 0);
        $user = $this->makeUser('viewer');
        $this->pdo->exec("INSERT INTO roles (code, is_system) VALUES ('vault_reader', 1)");
        $this->pdo->exec("INSERT INTO permissions (code, resource) VALUES ('vault.view', 'vault')");
        $this->pdo->exec("INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'vault_reader' AND p.code = 'vault.view'");
        $this->grant($user['id'], 'viewer', 'organization', $organization);
        $this->grant($user['id'], 'vault_reader', 'all', null);

        $scope = $this->resolver->resolve($user);

        $this->assertFalse($scope['hasAll']);
        $this->assertSame([$organization], $scope['orgIds']);
        $this->assertTrue($this->resolver->resolveForPermission($user['id'], 'vault.view')['hasAll']);
        $this->assertFalse($this->resolver->resolveForPermission($user['id'], 'vault.manage')['hasAll']);
    }

    /** @test */
    public function scope_all_on_non_budget_role_does_not_widen_shared_reach(): void
    {
        // H2: a scope=all grant whose role lacks budget.view (e.g. a
        // vault.manage-only role) must not flip the role-blind hasAll.
        $this->pdo->exec("INSERT INTO roles (code, is_system) VALUES ('vault_manager', 1)");
        $this->pdo->exec("INSERT INTO permissions (code, resource) VALUES ('vault.manage', 'vault')");
        $this->pdo->exec("INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'vault_manager' AND p.code = 'vault.manage'");
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'vault_manager', 'all', null);

        $scope = $this->resolver->resolve($user);

        $this->assertFalse($scope['hasAll']);
        $this->assertTrue($this->resolver->resolveForPermission($user['id'], 'vault.manage')['hasAll']);
    }

    /** @test */
    public function user_without_grants_sees_nothing(): void
    {
        $scope = $this->resolver->resolve($this->makeUser('viewer'));

        $this->assertFalse($scope['isSuperAdmin']);
        $this->assertFalse($scope['hasAll']);
        $this->assertSame([], $scope['orgIds']);
        $this->assertSame([], $scope['permissions']);
    }

    /** @test */
    public function org_scope_filter_denies_when_no_access(): void
    {
        $filter = $this->resolver->orgScopeFilter($this->makeUser('viewer'));
        $this->assertSame('1=0', $filter['sql']);
    }

    /** @test */
    public function org_scope_filter_allows_all_for_super_admin(): void
    {
        $filter = $this->resolver->orgScopeFilter($this->makeAdmin());
        $this->assertSame('1=1', $filter['sql']);
    }

    /** @test */
    public function org_scope_filter_builds_in_clause_for_scoped_user(): void
    {
        $a = $this->makeOrg(null, 0);
        $b = $this->makeOrg($a, 1);
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $a);

        $filter = $this->resolver->orgScopeFilter($user, 'organization_id');

        $this->assertStringContainsString('organization_id IN (', $filter['sql']);
        $this->assertContains($a, $filter['params']);
        $this->assertContains($b, $filter['params']);
    }

    /** @test */
    public function resolve_for_permission_reuses_one_result_until_the_cache_is_cleared(): void
    {
        $org = $this->makeOrg(null, 0);
        $user = $this->makeUser('editor');
        $this->grant($user['id'], 'org_admin', 'organization', $org);

        $first = $this->resolver->resolveForPermission($user['id'], 'user.manage');
        $this->assertSame([$org], $first['orgIds']);

        $this->pdo->exec('DROP TABLE organizations');

        $second = $this->resolver->resolveForPermission($user['id'], 'user.manage');
        $this->assertSame($first, $second);

        $this->resolver->clearCache();
        $this->expectException(\PDOException::class);
        $this->resolver->resolveForPermission($user['id'], 'user.manage');
    }

    /** @test */
    public function resolve_for_permission_is_invalidated_across_resolver_instances(): void
    {
        $org = $this->makeOrg(null, 0);
        $user = $this->makeUser('editor');
        $this->grant($user['id'], 'org_admin', 'organization', $org);

        $first = new AccessScopeResolver();
        $second = new AccessScopeResolver();
        $before = $first->resolveForPermission($user['id'], 'user.manage');
        $this->assertSame([$org], $before['orgIds']);

        $stmt = $this->pdo->prepare('DELETE FROM user_access_grants WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        $second->clearCache();

        $after = $first->resolveForPermission($user['id'], 'user.manage');
        $this->assertSame([], $after['orgIds']);
    }

    /** @test */
    public function separate_resolver_instances_share_cache_and_key_by_role_and_invalidate_on_grant_change(): void
    {
        $org = $this->makeOrg(null, 0);
        $user = $this->makeUser('editor');
        $this->grant($user['id'], 'viewer', 'organization', $org);

        $firstResolver = new AccessScopeResolver();
        $secondResolver = new AccessScopeResolver();

        $scope1 = $firstResolver->resolve($user);
        $this->assertContains('budget.view', $scope1['permissions']);
        $this->assertNotContains('budget.edit', $scope1['permissions']);

        // Role change in the same user array must not hit the prior role's cache entry.
        $promoted = ['id' => $user['id'], 'role' => 'admin'];
        $this->assertTrue($secondResolver->resolve($promoted)['isSuperAdmin']);

        // Granting an extra role via AccessGrantService invalidates the shared cache.
        $admin = $this->makeAdmin();
        $grantService = new AccessGrantService();
        $assigned = $grantService->assign($admin, $user['id'], new AssignGrantDto(
            $this->roleId('budget_editor'),
            'organization',
            $org,
        ));
        $this->assertTrue($assigned['ok']);

        $afterGrant = (new AccessScopeResolver())->resolve($user);
        $this->assertContains('budget.edit', $afterGrant['permissions']);
    }
    /** @test */
    public function resolve_report_scope_denies_org_outside_subtree(): void
    {
        $org = $this->makeOrg(null, 0);
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $org);

        $denied = (new AccessScopeResolver())->resolveReportScope($user, $org + 999, 'organization_id');
        $this->assertTrue($denied['denied']);
        $this->assertSame('subtree', $denied['scope']);

        $allowed = (new AccessScopeResolver())->resolveReportScope($user, $org, 'organization_id');
        $this->assertFalse($allowed['denied']);
        $this->assertSame([$org], $allowed['orgIds']);
    }

    /** @test */
    public function resolve_report_scope_null_user_is_unrestricted(): void
    {
        $scope = (new AccessScopeResolver())->resolveReportScope(null, 42, 'ds.organization_id');

        $this->assertFalse($scope['denied']);
        $this->assertNull($scope['filter']);
        $this->assertNull($scope['orgIds']);
        $this->assertSame('all', $scope['scope']);
    }

    /** @test */
    public function append_filter_semantics_match_ids_filter(): void
    {
        $this->assertSame(['', []], AccessScopeResolver::appendFilter(null));
        $this->assertSame([' AND 1=0', []], AccessScopeResolver::appendFilter([]));
        $this->assertSame(
            [' AND organization_id IN (?,?)', [1, 2]],
            AccessScopeResolver::appendFilter([1, 2])
        );
        $this->assertSame(
            [' AND s.organization_id IN (?)', [7]],
            AccessScopeResolver::appendFilter([7], 's.organization_id')
        );
    }
}
