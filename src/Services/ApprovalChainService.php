<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\AccessGrantRepository;
use App\Repositories\ApprovalChainRepository;

/**
 * Drives the multi-step budget-request approval chain (กอง → กรม → กระทรวง).
 *
 * Each level is bound to an approver role (approval_levels.role_code). To act at
 * the current level an actor must hold that role (active grant) AND have the
 * request's organization within their scope. Approving the last level finalizes
 * the request; rejecting at any level rejects it.
 */
final class ApprovalChainService
{
    public function __construct(
        private readonly ApprovalChainRepository $repo = new ApprovalChainRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly AccessGrantRepository $grants = new AccessGrantRepository(),
        private readonly NotificationService $notifications = new NotificationService(),
    ) {}

    /** @return array<int,array> the configured chain levels */
    public function levels(): array
    {
        return $this->repo->levels();
    }

    /** First ACTIVE level of the configured chain, or 0 when none exists (M3). */
    public function firstActiveLevel(): int
    {
        return $this->repo->minLevel();
    }

    /**
     * Act on the current step.
     * @param array<string,mixed> $actor
     * @param string $decision 'approve'|'reject'
     * @return array{ok:bool,status?:string,level?:?int,error?:string}
     */
    public function act(array $actor, int $requestId, string $decision, ?string $note): array
    {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return ['ok' => false, 'error' => 'invalid_decision'];
        }

        $req = $this->repo->findRequest($requestId);
        if ($req === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $level = $req['current_level'] !== null ? (int) $req['current_level'] : 0;
        if ($level < 1) {
            return ['ok' => false, 'error' => 'not_in_chain'];
        }
        if (($req['request_status'] ?? '') !== 'pending') {
            return ['ok' => false, 'error' => 'not_pending'];
        }

        $cfg = $this->repo->levelByNumber($level);
        if ($cfg === null) {
            return ['ok' => false, 'error' => 'no_level_config'];
        }

        $isSuper = ($actor['role'] ?? '') === 'admin';
        if (!$isSuper) {
            if ($decision === 'approve' && (int) ($req['created_by'] ?? 0) === (int) ($actor['id'] ?? 0)) {
                return ['ok' => false, 'error' => 'forbidden_self_approve'];
            }
            $actorId = (int) ($actor['id'] ?? 0);
            $orgId = $req['org_id'] !== null ? (int) $req['org_id'] : null;
            $roleGrants = array_filter(
                $this->grants->findActiveByUser($actorId),
                static fn (array $g): bool => ($g['role_code'] ?? null) === $cfg['role_code']
            );
            if ($roleGrants === []) {
                return ['ok' => false, 'error' => 'forbidden_wrong_level_role'];
            }

            $orgRootIds = [];
            $scopedGrant = false;
            foreach ($roleGrants as $grant) {
                if ($grant['scope_type'] === 'all') {
                    $scopedGrant = true;
                    break;
                }
                if ($grant['scope_type'] === 'organization' && $grant['scope_ref_id'] !== null) {
                    $orgRootIds[] = (int) $grant['scope_ref_id'];
                }
            }
            if (!$scopedGrant && $orgId !== null && $orgRootIds !== []) {
                $scopedGrant = in_array($orgId, $this->resolver->expandDescendants($orgRootIds), true);
            }
            if (!$scopedGrant) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
            $requiredPerm = $decision === 'reject' ? 'request.reject' : 'request.approve';
            $permOrgIds = $this->resolver->orgIdsForPermission($actor, $requiredPerm);
            if (!$this->resolver->can($actor, $requiredPerm)
                || ($permOrgIds !== null && ($orgId === null || !in_array($orgId, $permOrgIds, true)))) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
        }

        // The transaction error boundary ends at commit: whatever happens to
        // notification delivery afterwards must not roll back or fail a
        // decision the next approver already owns (F4).
        $notifyOwner = null;
        $notifyLevel = null;
        Database::beginTransaction();
        try {
            if ($decision === 'reject') {
                $rejected = $this->repo->updateRequestAtLevel($requestId, $level, [
                    'request_status' => 'rejected',
                    'current_level' => null,
                    'rejected_at' => date('Y-m-d H:i:s'),
                    'rejected_reason' => $note,
                ]);
                if (!$rejected) {
                    Database::rollback();
                    return ['ok' => false, 'error' => 'stale_level'];
                }
                $this->recordDecision($requestId, $decision, $level, $actor, $note);
                Database::commit();
                $notifyOwner = ['rejected', 'คำขอถูกปฏิเสธ', $note];
                $result = ['ok' => true, 'status' => 'rejected', 'level' => null];
            } elseif (($next = $this->repo->nextLevelAfter($level)) === null) {
                // approve with no ACTIVE level remaining: finalize. A gap
                // (inactive middle level) must not strand the chain (M3).
                $finalized = $this->repo->updateRequestAtLevel($requestId, $level, [
                    'request_status' => 'approved',
                    'current_level' => null,
                    'approved_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$finalized) {
                    Database::rollback();
                    return ['ok' => false, 'error' => 'stale_level'];
                }
                $this->recordDecision($requestId, $decision, $level, $actor, $note);
                Database::commit();
                $notifyOwner = ['approved', 'คำขอได้รับการอนุมัติ', null];
                $result = ['ok' => true, 'status' => 'approved', 'level' => null];
            } else {
                $advanced = $this->repo->updateRequestAtLevel($requestId, $level, ['current_level' => $next]);
                if (!$advanced) {
                    Database::rollback();
                    return ['ok' => false, 'error' => 'stale_level'];
                }
                $this->recordDecision($requestId, $decision, $level, $actor, $note);
                Database::commit();
                $notifyLevel = $next;
                $result = ['ok' => true, 'status' => 'pending', 'level' => $next];
            }
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        if ($notifyOwner !== null) {
            $this->notifyOwner($req, $notifyOwner[0], $notifyOwner[1], $notifyOwner[2]);
        }
        if ($notifyLevel !== null) {
            // Tell the next level's eligible approvers their action is due (M3).
            $this->notifyLevelApprovers($req, $notifyLevel);
        }

        return $result;
    }

    /**
     * User ids eligible to act at a level: an active grant of the level's role
     * whose scope covers the request's organization (all-scope, or an org whose
     * subtree contains it). Shared by the submit and advance notification
     * paths (M3).
     *
     * @return array<int,int>
     */
    public function eligibleApproversAt(int $level, ?int $orgId): array
    {
        $cfg = $this->repo->levelByNumber($level);
        if ($cfg === null) {
            return [];
        }

        $eligible = [];
        $orgRootIds = [];
        foreach ($this->repo->grantsForRoleCode((string) $cfg['role_code']) as $grant) {
            if ($grant['scope_type'] === 'all') {
                $eligible[$grant['user_id']] = true;
            } elseif ($grant['scope_type'] === 'organization' && $grant['scope_ref_id'] !== null) {
                $orgRootIds[$grant['scope_ref_id']][] = $grant['user_id'];
            }
        }

        if ($orgId === null) {
            // No org to match against: only all-scope grants are eligible.
            return array_keys($eligible);
        }
        if ($orgRootIds === []) {
            return array_keys($eligible);
        }

        // P2: one upward walk from the request org to the root replaces a
        // downward recursive CTE per distinct grant root (76-100+ queries).
        $ancestors = $this->ancestorOrgIds($orgId);
        foreach ($orgRootIds as $rootId => $userIds) {
            if (isset($ancestors[$rootId])) {
                foreach ($userIds as $userId) {
                    $eligible[$userId] = true;
                }
            }
        }

        return array_keys($eligible);
    }

    /**
     * Notify the approvers eligible at a level that a request awaits them.
     * The decision is already committed here, so neither the recipient lookup
     * nor one recipient's delivery may fail the request: each failure is
     * logged and the rest of the recipients still get theirs (F4).
     *
     * @param array<string,mixed> $request
     */

    /**
     * Ancestor-or-self org ids of $orgId via one upward recursive CTE
     * (depth-capped like expandDescendants). SQLite-compatible.
     *
     * @return array<int,true>
     */
    private function ancestorOrgIds(int $orgId): array
    {
        $rows = \App\Core\Database::query(
            "WITH RECURSIVE ancestors (id, parent_id, depth) AS (
                 SELECT id, parent_id, 0 FROM organizations WHERE id = ?
                 UNION ALL
                 SELECT o.id, o.parent_id, a.depth + 1 FROM organizations o
                 JOIN ancestors a ON o.id = a.parent_id
                 WHERE a.depth < 50
             )
             SELECT DISTINCT id FROM ancestors",
            [$orgId]
        );

        $set = [];
        foreach ($rows as $row) {
            $set[(int) $row['id']] = true;
        }

        return $set;
    }

    private function notifyLevelApprovers(array $request, int $level): void
    {
        $orgId = $request['org_id'] !== null ? (int) $request['org_id'] : null;
        try {
            $userIds = $this->eligibleApproversAt($level, $orgId);
        } catch (\Throwable $e) {
            error_log("[ApprovalChainService::notifyLevelApprovers] recipient lookup: {$e->getMessage()}");

            return;
        }
        foreach ($userIds as $userId) {
            try {
                $this->notifications->notify(
                    $userId,
                    'approval_request',
                    'มีคำของบประมาณรออนุมัติ',
                    (string) ($request['request_title'] ?? ''),
                    '/requests/' . (int) $request['id']
                );
            } catch (\Throwable $e) {
                error_log("[ApprovalChainService::notifyLevelApprovers] {$e->getMessage()}");
            }
        }
    }

    /**
     * Notify the request owner after a chain decision. Kept outside the
     * transaction boundary: a notification failure must not roll back a
     * decision that already committed.
     *
     * @param array<string,mixed> $request
     */
    private function notifyOwner(array $request, string $type, string $title, ?string $note): void
    {
        $ownerId = (int) ($request['created_by'] ?? 0);
        if ($ownerId <= 0) {
            return;
        }
        $message = (string) ($request['request_title'] ?? '');
        if ($note !== null && $note !== '') {
            $message .= " - {$note}";
        }
        try {
            $this->notifications->notify($ownerId, $type, $title, $message, '/requests/' . (int) $request['id']);
        } catch (\Throwable $e) {
            error_log("[ApprovalChainService::notifyOwner] {$e->getMessage()}");
        }
    }

    /** @param array<string,mixed> $actor */
    private function recordDecision(int $requestId, string $decision, int $level, array $actor, ?string $note): void
    {
        $this->repo->recordAction([
            'budget_request_id' => $requestId,
            'action' => $decision === 'approve' ? 'approved' : 'rejected',
            'level' => $level,
            'user_id' => (int) ($actor['id'] ?? 0),
            'note' => $note,
        ]);
    }

    /** @return array{request_status:?string,current_level:?int,history:array} */
    public function status(int $requestId): ?array
    {
        $req = $this->repo->findRequest($requestId);
        if ($req === null) {
            return null;
        }
        return [
            'request_status' => $req['request_status'] ?? null,
            'current_level' => $req['current_level'] !== null ? (int) $req['current_level'] : null,
            'history' => $this->repo->historyFor($requestId),
        ];
    }

    /**
     * Scoped status lookup for HTTP endpoints - verifies the caller is admin,
     * request owner, or holds an RBAC grant covering the request's organization.
     *
     * @param array<string,mixed> $user
     * @return array{ok:bool,data?:array{request_status:?string,current_level:?int,history:array},error?:string}
     */
    public function statusForUser(array $user, int $requestId): array
    {
        $req = $this->repo->findRequest($requestId);
        if ($req === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $isSuper = ($user['role'] ?? '') === 'admin';
        $isOwner = (int) ($req['created_by'] ?? 0) === (int) ($user['id'] ?? 0);
        if (!$isSuper && !$isOwner) {
            if (!$this->resolver->can($user, 'request.view')) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
            $allowedOrgs = $this->resolver->orgIdsForPermission($user, 'request.view');
            $orgId = $req['org_id'] !== null ? (int) $req['org_id'] : null;
            if ($allowedOrgs !== null && ($orgId === null || !in_array($orgId, $allowedOrgs, true))) {
                return ['ok' => false, 'error' => 'forbidden_out_of_scope'];
            }
        }
        return [
            'ok' => true,
            'data' => [
                'request_status' => $req['request_status'] ?? null,
                'current_level' => $req['current_level'] !== null ? (int) $req['current_level'] : null,
                'history' => $this->repo->historyFor($requestId),
            ],
        ];
    }
}
