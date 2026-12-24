<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\UpdateOrganizationDto;
use App\Services\OrganizationService;

final class OrganizationScopeTest extends RbacSqliteTestCase
{
    public function test_list_returns_child_organizations_and_a_matching_total(): void
    {
        $root = $this->makeOrg(null, 0);
        $this->makeOrg($root, 1);
        $this->makeOrg($root, 1);

        $page = (new OrganizationService())->list();

        $this->assertCount(3, $page['data']);
        $this->assertSame(3, $page['meta']['total']);
    }

    public function test_actor_list_is_limited_to_the_granted_subtree(): void
    {
        $rootA = $this->makeOrg(null, 0);
        $childA = $this->makeOrg($rootA, 1);
        $rootB = $this->makeOrg(null, 0);
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'budget_editor', 'organization', $rootA);

        $page = (new OrganizationService())->listForActor($actor, 1, 100);

        $ids = array_map('intval', array_column($page['data'], 'id'));
        sort($ids);
        $this->assertSame([$rootA, $childA], $ids);
        $this->assertNotContains($rootB, $ids);
        $this->assertSame(2, $page['meta']['total']);
    }

    public function test_explicit_null_parent_moves_an_organization_to_the_root(): void
    {
        $root = $this->makeOrg(null, 0);
        $child = $this->insertOrg('ministry', $root);
        $grandchild = $this->makeOrg($child, 2);

        $ok = (new OrganizationService())->update('admin', $child, new UpdateOrganizationDto(hasParentId: true));

        $this->assertTrue($ok);
        $moved = Database::queryOne('SELECT parent_id, level FROM organizations WHERE id = ?', [$child]);
        $this->assertNull($moved['parent_id']);
        $this->assertSame(0, (int) $moved['level']);
        $this->assertSame(1, (int) Database::queryOne('SELECT level FROM organizations WHERE id = ?', [$grandchild])['level']);
    }

    public function test_omitted_parent_leaves_the_hierarchy_alone(): void
    {
        $root = $this->makeOrg(null, 0);
        $child = $this->makeOrg($root, 1);

        (new OrganizationService())->update('admin', $child, new UpdateOrganizationDto(nameTh: 'renamed'));

        $this->assertSame($root, (int) Database::queryOne('SELECT parent_id FROM organizations WHERE id = ?', [$child])['parent_id']);
    }

    public function test_list_filters_by_org_type_and_counts_only_matching_rows(): void
    {
        $ministry = $this->insertOrg('ministry');
        $department = $this->insertOrg('department');
        $this->insertOrg('division');
        $this->insertOrg('province');

        $page = (new OrganizationService())->list(1, 100, ['ministry', 'department']);

        $ids = array_map('intval', array_column($page['data'], 'id'));
        sort($ids);
        $this->assertSame([$ministry, $department], $ids);
        $this->assertSame(2, $page['meta']['total']);
    }

    public function test_actor_list_filter_keeps_the_subtree_and_the_type_filter(): void
    {
        $ministry = $this->insertOrg('ministry');
        $division = $this->insertOrg('division', $ministry);
        $this->insertOrg('division');
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'budget_editor', 'organization', $ministry);

        $page = (new OrganizationService())->listForActor($actor, 1, 100, ['ministry', 'department']);

        $ids = array_map('intval', array_column($page['data'], 'id'));
        $this->assertSame([$ministry], $ids);
        $this->assertNotContains($division, $ids);
        $this->assertSame(1, $page['meta']['total']);
    }

    private function insertOrg(string $orgType, ?int $parentId = null): int
    {
        return Database::insert('organizations', [
            'code' => 'T-' . bin2hex(random_bytes(4)),
            'name_th' => 'หน่วยทดสอบ',
            'org_type' => $orgType,
            'parent_id' => $parentId,
            'level' => $parentId === null ? 0 : 1,
            'is_active' => 1,
        ]);
    }
}
