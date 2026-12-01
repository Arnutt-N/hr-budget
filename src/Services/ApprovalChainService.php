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
        }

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
                $this->notifyOwner($req, 'rejected', 'คำขอถูกปฏิเสธ', $note);
                return ['ok' => true, 'status' => 'rejected', 'level' => null];
            }

            // approve: advance or finalize
            if ($level >= $this->repo->maxLevel()) {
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
                $this->notifyOwner($req, 'approved', 'คำขอได้รับการอนุมัติ', null);
                return ['ok' => true, 'status' => 'approved', 'level' => null];
            }
            $next = $level + 1;
            $advanced = $this->repo->updateRequestAtLevel($requestId, $level, ['current_level' => $next]);
            if (!$advanced) {
                Database::rollback();
                return ['ok' => false, 'error' => 'stale_level'];
            }
            $this->recordDecision($requestId, $decision, $level, $actor, $note);
            Database::commit();
            return ['ok' => true, 'status' => 'pending', 'level' => $next];
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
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
            $message .= " — {$note}";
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
     * Scoped status lookup for HTTP endpoints — verifies the caller is admin,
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
            $scope = $this->resolver->resolve($user);
            $orgId = $req['org_id'] !== null ? (int) $req['org_id'] : null;
            if (!$scope['hasAll'] && ($orgId === null || !in_array($orgId, $scope['orgIds'], true))) {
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
