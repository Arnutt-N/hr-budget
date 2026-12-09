<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\AccessScopeResolver;

/**
 * Scope contract for the decision-gated MOJ department tree (PRD §6).
 *
 * The fixture mirrors the option-B tree migration 111 would create: MOJ
 * (level 0) -> MOJ-OPS plus the 11 seeded departments (level 1), with one
 * division under MOJ-OPS. These tests pin both decisions through the real
 * resolver: a grant on MOJ-OPS sees only its own subtree (option A, active),
 * a grant on MOJ sees all 12 departments (option B once the seed is enabled).
 */
final class MojScopeTest extends RbacSqliteTestCase
{
    private const NEW_DEPARTMENT_CODES = [
        'MOJ-DOP', 'MOJ-RLPD', 'MOJ-LED', 'MOJ-DJOP', 'MOJ-DOC', 'MOJ-DSI',
        'MOJ-CIFS', 'MOJ-OJA', 'MOJ-ONCB', 'MOJ-THAC', 'MOJ-TIJ',
    ];

    private AccessScopeResolver $resolver;

    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new AccessScopeResolver();

        $moj = $this->seedOrg('MOJ', null, 0, 'ministry');
        $ops = $this->seedOrg('MOJ-OPS', $moj, 1, 'department');
        foreach (self::NEW_DEPARTMENT_CODES as $code) {
            $this->seedOrg($code, $moj, 1, 'department');
        }
        $this->seedOrg('OPS-HR', $ops, 2, 'division');
    }

    private function seedOrg(string $code, ?int $parentId, int $level, string $type): int
    {
        $id = Database::insert('organizations', [
            'code' => $code,
            'name_th' => $code,
            'org_type' => $type,
            'parent_id' => $parentId,
            'level' => $level,
            'is_active' => 1,
        ]);
        $this->ids[$code] = $id;

        return $id;
    }

    /** @return list<int> */
    private function resolvedOrgIds(array $user): array
    {
        $ids = array_map('intval', $this->resolver->resolve($user)['orgIds']);
        sort($ids);

        return $ids;
    }

    public function test_ops_grant_sees_only_the_ops_subtree(): void
    {
        $actor = $this->makeUser('viewer');
        $this->grant($actor['id'], 'viewer', 'organization', $this->ids['MOJ-OPS']);

        $expected = [$this->ids['MOJ-OPS'], $this->ids['OPS-HR']];
        sort($expected);

        $this->assertSame($expected, $this->resolvedOrgIds($actor));

        $filter = $this->resolver->orgScopeFilter($actor);
        $params = array_map('intval', $filter['params']);
        sort($params);
        $this->assertSame($expected, $params);
        $this->assertNotContains($this->ids['MOJ'], $params);
        foreach (self::NEW_DEPARTMENT_CODES as $code) {
            $this->assertNotContains($this->ids[$code], $params, $code . ' must stay outside the OPS-only scope');
        }
    }

    public function test_ministry_grant_sees_all_twelve_departments_and_their_divisions(): void
    {
        $actor = $this->makeUser('viewer');
        $this->grant($actor['id'], 'viewer', 'organization', $this->ids['MOJ']);

        $expected = array_values($this->ids);
        sort($expected);

        $this->assertSame($expected, $this->resolvedOrgIds($actor));

        $departmentIds = array_map(
            fn (string $code): int => $this->ids[$code],
            array_merge(['MOJ-OPS'], self::NEW_DEPARTMENT_CODES)
        );
        $this->assertCount(12, $departmentIds);
        foreach ($departmentIds as $id) {
            $this->assertContains($id, $expected);
        }
    }

    public function test_super_admin_sees_every_organization(): void
    {
        $admin = $this->makeAdmin();

        $this->assertTrue($this->resolver->resolve($admin)['isSuperAdmin']);
        $this->assertSame(['sql' => '1=1', 'params' => []], $this->resolver->orgScopeFilter($admin));
    }
}
