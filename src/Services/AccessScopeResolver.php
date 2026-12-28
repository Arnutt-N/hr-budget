<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\AccessGrantRepository;

/**
 * Security core for RBAC + multi-org scoping.
 *
 * Given an authenticated user, resolves the union of their permissions and the
 * set of organization ids they may see. Organization scope is expanded to the
 * whole subtree (org + all descendants) via a single recursive CTE.
 *
 * Phase 1 enforces 'organization' and 'all' scope. 'category' and 'region'
 * refs are resolved here but enforcement is deferred to Phase 3 (when budget
 * data and its classification columns are populated).
 */
final class AccessScopeResolver
{
    /**
     * Permissions whose scope=all grant legitimately widens the shared
     * role-blind reach (orgScopeFilter/readOrgIds/resolveReportScope).
     * Every other permission uses orgIdsForPermission(), which only counts
     * grants whose role carries that permission (H2) — a vault.manage or
     * kpi.view grant at scope=all must not flip hasAll for budget reports.
     *
     * ponytail: expand this list only when a new report surface is audited
     * to rely on the shared reach; the default is deny.
     */
    private const SHARED_REACH_PERMISSIONS = ['budget.view'];

    /** @var array<string,array<string,mixed>> */
    private static array $sharedCache = [];

    /** @var array<string,array<string,mixed>> */
    private array $cache = [];

    /** @var array<string,array{hasAll:bool,orgIds:array<int,int>,anchorOrgId:?int}> */
    private static array $sharedPermissionCache = [];

    /** @var array<string,array{hasAll:bool,orgIds:array<int,int>,anchorOrgId:?int}> */
    private array $permissionCache = [];

    public function __construct(
        private readonly AccessGrantRepository $grants = new AccessGrantRepository(),
    ) {}

    /** Drop memoized scopes (test teardown / after grant or role mutations). */
    public function clearCache(): void
    {
        self::$sharedCache = [];
        self::$sharedPermissionCache = [];
        $this->cache = [];
        $this->permissionCache = [];
    }

    /**
     * @param array<string,mixed> $user  authenticated user array (id, role, ...)
     * @return array{
     *   isSuperAdmin: bool, hasAll: bool, permissions: array<int,string>,
     *   orgIds: array<int,int>, categoryIds: array<int,int>, regionRefs: array<int,int>
     * }
     */
    public function resolve(array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $role = (string) ($user['role'] ?? '');
        $useShared = get_class($this->grants) === AccessGrantRepository::class;

        if ($useShared) {
            $key = $this->sharedCacheKey($userId, $role);
            if (isset(self::$sharedCache[$key])) {
                return self::$sharedCache[$key];
            }
            $resolved = $this->resolveUncached($user);
            self::$sharedCache[$key] = $resolved;
            return $resolved;
        }

        $key = $userId . ':' . $role;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $resolved = $this->resolveUncached($user);
        $this->cache[$key] = $resolved;
        return $resolved;
    }

    private function sharedCacheKey(int $userId, string $role): string
    {
        if ($role === 'admin') {
            return '0:' . $userId . ':' . $role;
        }
        return Database::connectionGeneration() . ':' . $userId . ':' . $role;
    }

    /**
     * @param array<string,mixed> $user  authenticated user array (id, role, ...)
     * @return array{
     *   isSuperAdmin: bool, hasAll: bool, permissions: array<int,string>,
     *   orgIds: array<int,int>, categoryIds: array<int,int>, regionRefs: array<int,int>
     * }
     */
    private function resolveUncached(array $user): array
    {
        // Legacy global admin = super admin: full bypass, no queries.
        if (($user['role'] ?? '') === 'admin') {
            return [
                'isSuperAdmin' => true,
                'hasAll' => true,
                'permissions' => ['*'],
                'orgIds' => [],
                'categoryIds' => [],
                'regionRefs' => [],
            ];
        }

        $userId = (int) ($user['id'] ?? 0);
        $grants = $userId > 0 ? $this->grants->findActiveByUser($userId) : [];
        $permissions = $userId > 0 ? $this->grants->permissionCodesForUser($userId) : [];

        $hasAll = false;
        $rootOrgIds = [];
        $categoryIds = [];
        $regionRefs = [];

        foreach ($grants as $g) {
            $ref = $g['scope_ref_id'] !== null ? (int) $g['scope_ref_id'] : null;
            switch ($g['scope_type']) {
                case 'all':
                    // H2: only a grant whose role carries a shared-reach
                    // permission may widen the role-blind reach. Delegating
                    // to resolveForPermission keeps one source of truth.
                    $roleId = isset($g['role_id']) ? (int) $g['role_id'] : 0;
                    if ($roleId > 0) {
                        foreach (self::SHARED_REACH_PERMISSIONS as $permission) {
                            if ($this->grants->userHasActiveRoleWithPermission($userId, $permission, $roleId)) {
                                $hasAll = true;
                                break;
                            }
                        }
                    }
                    break;
                case 'organization':
                    // H2 review: org grants widen the shared reach only when
                    // their role carries a shared-reach permission. A
                    // vault-only org grant must not expose budget data.
                    if ($ref !== null) {
                        $roleId = isset($g['role_id']) ? (int) $g['role_id'] : 0;
                        $shared = false;
                        if ($roleId > 0) {
                            foreach (self::SHARED_REACH_PERMISSIONS as $permission) {
                                if ($this->grants->userHasActiveRoleWithPermission($userId, $permission, $roleId)) {
                                    $shared = true;
                                    break;
                                }
                            }
                        }
                        if ($shared) {
                            $rootOrgIds[] = $ref;
                        }
                    }
                    break;
                case 'category':
                    if ($ref !== null) {
                        $categoryIds[] = $ref;
                    }
                    break;
                case 'region':
                    if ($ref !== null) {
                        $regionRefs[] = $ref;
                    }
                    break;
            }
        }

        return [
            'isSuperAdmin' => false,
            'hasAll' => $hasAll,
            'permissions' => array_values(array_unique($permissions)),
            'orgIds' => $hasAll ? [] : $this->expandDescendants($rootOrgIds),
            'categoryIds' => array_values(array_unique($categoryIds)),
            'regionRefs' => array_values(array_unique($regionRefs)),
        ];
    }

    /**
     * Expand a set of organization ids to include all descendants (subtree),
     * using a single recursive CTE over organizations.parent_id.
     *
     * @param array<int,int> $rootIds
     * @return array<int,int>
     */
    public function expandDescendants(array $rootIds): array
    {
        $rootIds = array_values(array_unique(array_map('intval', $rootIds)));
        if ($rootIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($rootIds), '?'));
        // depth cap: a cyclic parent_id chain must terminate instead of hitting
        // MySQL's cte_max_recursion_depth. 50 levels is far beyond any real
        // organization tree.
        $rows = Database::query(
            "WITH RECURSIVE subtree (id, parent_id, depth) AS (
                 SELECT id, parent_id, 0 FROM organizations WHERE id IN ($placeholders)
                 UNION ALL
                 SELECT o.id, o.parent_id, s.depth + 1 FROM organizations o
                 JOIN subtree s ON o.parent_id = s.id
                 WHERE s.depth < 50
             )
             SELECT DISTINCT id FROM subtree",
            $rootIds
        );
        return array_map(static fn ($r) => (int) $r['id'], $rows);
    }

    /**
     * Reach of a non-super user for one permission only: grants whose role does
     * not carry $permission never widen it (a read-only 'all' grant must not let
     * an org admin manage every organization).
     *
     * @return array{hasAll:bool,orgIds:array<int,int>,anchorOrgId:?int}
     */
    public function resolveForPermission(int $userId, string $permission): array
    {
        $useShared = get_class($this->grants) === AccessGrantRepository::class;
        $key = Database::connectionGeneration() . ':' . $userId . ':' . $permission;
        if ($useShared) {
            if (isset(self::$sharedPermissionCache[$key])) {
                return self::$sharedPermissionCache[$key];
            }
        } elseif (isset($this->permissionCache[$key])) {
            return $this->permissionCache[$key];
        }

        $hasAll = false;
        $rootOrgIds = [];
        foreach ($this->grants->findActiveByUserWithPermission($userId, $permission) as $grant) {
            if (($grant['scope_type'] ?? '') === 'all') {
                $hasAll = true;
            } elseif (($grant['scope_type'] ?? '') === 'organization' && $grant['scope_ref_id'] !== null) {
                $rootOrgIds[] = (int) $grant['scope_ref_id'];
            }
        }
        $rootOrgIds = array_values(array_unique($rootOrgIds));
        $resolved = [
            'hasAll' => $hasAll,
            'orgIds' => $hasAll ? [] : $this->expandDescendants($rootOrgIds),
            'anchorOrgId' => $rootOrgIds[0] ?? null,
        ];

        if ($useShared) {
            self::$sharedPermissionCache[$key] = $resolved;
        } else {
            $this->permissionCache[$key] = $resolved;
        }
        return $resolved;
    }

    /** True if the user holds the given permission (super admin always true). */
    public function can(array $user, string $permission): bool
    {
        $scope = $this->resolve($user);
        if ($scope['isSuperAdmin']) {
            return true;
        }
        return in_array($permission, $scope['permissions'], true);
    }

    /**
     * Build a SQL fragment + params that constrain a query to the user's
     * organization scope. Returns ['sql' => '...', 'params' => [...]].
     *
     * - super admin / scope=all  → no constraint ('1=1')
     * - has org scope            → "<column> IN (?, ?, ...)"
     * - no org access            → "1=0" (deny-all; nothing visible)
     *
     * @param array<string,mixed> $user
     */
    public function orgScopeFilter(array $user, string $column = 'organization_id'): array
    {
        $scope = $this->resolve($user);
        if ($scope['isSuperAdmin'] || $scope['hasAll']) {
            return ['sql' => '1=1', 'params' => []];
        }
        $orgIds = $scope['orgIds'];
        if ($orgIds === []) {
            return ['sql' => '1=0', 'params' => []];
        }
        $placeholders = implode(',', array_fill(0, count($orgIds), '?'));
        return ['sql' => "$column IN ($placeholders)", 'params' => $orgIds];
    }

    /**
     * Reach of a user for one permission as a simple list: null = unrestricted
     * (super admin or a scope=all grant carrying that permission), otherwise
     * the organization ids the permission is granted over. Write paths use this
     * to re-check a row's owner (BOLA) without duplicating the resolver logic.
     *
     * @param array<string,mixed> $user
     * @return list<int>|null
     */
    public function orgIdsForPermission(array $user, string $permission): ?array
    {
        $scope = $this->resolve($user);
        if ($scope['isSuperAdmin']) {
            return null;
        }
        $permissionScope = $this->resolveForPermission((int) ($user['id'] ?? 0), $permission);
        if ($permissionScope['hasAll']) {
            return null;
        }

        return array_map('intval', $permissionScope['orgIds']);
    }

    /**
     * SQL fragment for a known org id list: null = no filter, [] = deny all,
     * otherwise "<column> IN (?, ...)" with the ids as params. Shared by the
     * PR 3A services so the null/empty semantics live in one place.
     *
     * @param list<int>|null $orgIds
     * @return array{sql:string,params:list<int>}|null
     */
    public static function idsFilter(?array $orgIds, string $column = 'organization_id'): ?array
    {
        if ($orgIds === null) {
            return null;
        }
        if ($orgIds === []) {
            return ['sql' => '1=0', 'params' => []];
        }

        return [
            'sql' => $column . ' IN (' . implode(',', array_fill(0, count($orgIds), '?')) . ')',
            'params' => array_map('intval', $orgIds),
        ];
    }

    /**
     * Org ids equivalent to an orgScopeFilter() fragment, for readers that
     * take a list instead of SQL: '1=1' = unrestricted (null), '1=0' =
     * deny-all ([]), otherwise the fragment's org ids.
     *
     * @param array{sql:string, params:array<int,mixed>} $filter
     * @return list<int>|null
     */
    public static function orgIdsFromFilter(array $filter): ?array
    {
        if ($filter['sql'] === '1=1') {
            return null;
        }
        if ($filter['sql'] === '1=0') {
            return [];
        }

        return array_map('intval', $filter['params']);
    }

    /**
     * Report scope for a caller + requested org: denied (no scope at all, or
     * the requested org is outside the granted subtree), unrestricted
     * (admin / 'all' grant, filter null), or the fragment constraining every
     * query to the granted org ids. `$user = null` (legacy callers / tests)
     * is unrestricted. The fragment's column expression is the caller's
     * choice because tracking queries alias it (`ds.`) while snapshot
     * queries must not reuse that alias — build snapshot fragments from the
     * returned orgIds via idsFilter() instead.
     *
     * @param array<string,mixed>|null $user
     * @return array{denied:bool, filter:?array{sql:string,params:array<int,mixed>}, orgIds:list<int>|null, scope:string}
     */
    public function resolveReportScope(?array $user, ?int $orgId, string $column): array
    {
        if ($user === null) {
            return ['denied' => false, 'filter' => null, 'orgIds' => null, 'scope' => 'all'];
        }

        $filter = $this->orgScopeFilter($user, $column);
        if ($filter['sql'] === '1=0') {
            return ['denied' => true, 'filter' => null, 'orgIds' => [], 'scope' => 'subtree'];
        }
        if ($filter['sql'] === '1=1') {
            return ['denied' => false, 'filter' => null, 'orgIds' => null, 'scope' => 'all'];
        }

        $orgIds = self::orgIdsFromFilter($filter) ?? [];
        if ($orgId !== null && !in_array($orgId, $orgIds, true)) {
            return ['denied' => true, 'filter' => null, 'orgIds' => $orgIds, 'scope' => 'subtree'];
        }

        return ['denied' => false, 'filter' => $filter, 'orgIds' => $orgIds, 'scope' => 'subtree'];
    }

    /**
     * Resolve an optional multi-org filter against the caller's read reach.
     * Rejects any requested org outside reach (denied = true), and expands
     * descendants intersected with reach unless $exactOrgs is true.
     *
     * @param array<string,mixed> $user
     * @param int|list<int>|null $requestedOrgIds
     * @return array{denied:bool, effectiveOrgIds:list<int>|null, singleOrgId:?int, requestedIds:list<int>|null}
     */
    public function resolveOrgFilterScope(array $user, int|array|null $requestedOrgIds, bool $exactOrgs = false): array
    {
        $reach = $this->readOrgIds($user);
        if (is_int($requestedOrgIds)) {
            $requestedIds = [$requestedOrgIds];
        } elseif (is_array($requestedOrgIds)) {
            $requestedIds = array_values(array_unique(array_map('intval', $requestedOrgIds)));
            if ($requestedIds === []) {
                $requestedIds = null;
            }
        } else {
            $requestedIds = null;
        }

        if ($requestedIds === null) {
            return [
                'denied' => false,
                'effectiveOrgIds' => $reach,
                'singleOrgId' => null,
                'requestedIds' => null,
            ];
        }

        foreach ($requestedIds as $id) {
            if (!self::allowsOrg($reach, $id)) {
                return [
                    'denied' => true,
                    'effectiveOrgIds' => null,
                    'singleOrgId' => null,
                    'requestedIds' => $requestedIds,
                ];
            }
        }

        if ($exactOrgs) {
            $effective = $requestedIds;
        } else {
            $effective = $this->expandDescendants($requestedIds);
            if ($reach !== null) {
                $effective = array_values(array_intersect($effective, $reach));
            }
        }

        return [
            'denied' => false,
            'effectiveOrgIds' => $effective,
            'singleOrgId' => count($requestedIds) === 1 ? $requestedIds[0] : null,
            'requestedIds' => $requestedIds,
        ];
    }

    /**
     * Read reach of a user as an org-id list (null = unrestricted), for
     * services whose reads are org-scoped by orgScopeFilter().
     *
     * @param array<string,mixed> $user
     * @return list<int>|null
     */
    public function readOrgIds(array $user): ?array
    {
        return self::orgIdsFromFilter($this->orgScopeFilter($user));
    }

    /**
     * True when $organizationId is visible within a resolved reach
     * (null = unrestricted, null id = no explicit org requested).
     *
     * @param list<int>|null $orgIds
     */
    public static function allowsOrg(?array $orgIds, ?int $organizationId): bool
    {
        return $organizationId === null || $orgIds === null || in_array($organizationId, $orgIds, true);
    }

    /**
     * Append-style scope fragment: '' = no filter, ' AND 1=0' = deny all,
     * otherwise ' AND <column> IN (?,...)'. For inline-SQL readers that
     * interpolate the fragment directly instead of taking a filter array.
     *
     * @param list<int>|null $orgIds
     * @return array{string, list<int>}
     */
    public static function appendFilter(?array $orgIds, string $column = 'organization_id'): array
    {
        $filter = self::idsFilter($orgIds, $column);
        if ($filter === null) {
            return ['', []];
        }

        return [' AND ' . $filter['sql'], $filter['params']];
    }

    /**
     * $orgColumn is an internal literal column, never user input. The NULL
     * variant keeps unassigned tracking rows, which are legitimate data.
     */
    public static function activeOrgSql(string $orgColumn = 'organization_id', bool $includeNullOrg = false): string
    {
        $exists = "EXISTS (SELECT 1 FROM organizations _ao WHERE _ao.id = {$orgColumn} AND _ao.is_active = 1)";

        return $includeNullOrg ? " AND ({$orgColumn} IS NULL OR {$exists})" : " AND {$exists}";
    }
}
