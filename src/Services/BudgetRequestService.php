<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\BudgetCeilingExceededException;
use App\Core\BudgetCeilingUnavailableException;
use App\Core\ConflictException;
use App\Core\Database;
use App\Dtos\ApprovalActionDto;
use App\Dtos\BudgetRequestListQueryDto;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Repositories\BudgetRequestApprovalRepository;
use App\Repositories\BudgetRequestItemRepository;
use App\Repositories\BudgetRequestRepository;

/** Write-reach denial (H3 review): controllers map this to HTTP 403. */
final class WriteDeniedException extends \RuntimeException
{
}

final class BudgetRequestService
{
    private const EDITABLE_STATUSES = ['draft', 'saved'];

    public function __construct(
        private readonly BudgetRequestRepository $requestRepo = new BudgetRequestRepository(),
        private readonly BudgetRequestItemRepository $itemRepo = new BudgetRequestItemRepository(),
        private readonly BudgetRequestApprovalRepository $approvalRepo = new BudgetRequestApprovalRepository(),
        private readonly NotificationService $notificationService = new NotificationService(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
        private readonly ApprovalChainService $approvalChain = new ApprovalChainService(),
    ) {}

    /**
     * List requests with filters and pagination.
     *
     * Visibility is ADDITIVE: super admin sees all; otherwise a viewer sees the
     * requests they created, PLUS - if they hold RBAC grants - any request whose
     * organization falls within their granted scope. Grants only widen what is
     * visible, so a user without grants keeps the legacy "own requests" view.
     *
     * @param array<string,mixed> $user the authenticated user (id + role + …)
     * @return array{data: array[], meta: array{total: int, page: int, per_page: int}}
     */
    public function list(array $user, BudgetRequestListQueryDto $query): array
    {
        $filters = $query->toFilters();
        $userId = (int) ($user['id'] ?? 0);
        $role = $user['role'] ?? 'staff';

        if ($role !== 'admin') {
            $canView = $this->scopeResolver->can($user, 'request.view');
            $allowedOrgs = $canView ? $this->scopeResolver->orgIdsForPermission($user, 'request.view') : [];
            if ($canView && $allowedOrgs === null) {
                // Org-wide grant (scope=all): no ownership restriction.
            } elseif ($canView && !empty($allowedOrgs)) {
                // Own requests OR requests within the granted org subtree.
                $filters['owner_or_orgs'] = ['user_id' => $userId, 'org_ids' => $allowedOrgs];
            } else {
                $filters['created_by'] = $userId;
            }
        }

        $total = $this->requestRepo->count($filters);
        $data = $this->requestRepo->findAll($filters, $query->perPage, $query->offset());

        return [
            'data' => $data,
            'meta' => [
                'total' => $total,
                'page' => $query->page,
                'per_page' => $query->perPage,
                'total_pages' => $query->perPage > 0 ? (int) ceil($total / $query->perPage) : 0,
            ],
        ];
    }

    /**
     * Create a new budget request with items (atomic).
     *
     * A repeated $idempotencyKey from the same creator returns the ID of the
     * request already stored under it, provided the content is identical.
     *
     * @throws WriteDeniedException              the caller lacks write reach on the organization (HTTP 403)
     * @throws BudgetCeilingExceededException    the request would exceed the allocated ceiling (HTTP 422)
     * @throws BudgetCeilingUnavailableException the ceiling could not be read, nothing was written (HTTP 503)
     * @throws ConflictException                 the idempotency key belongs to a request with other content (HTTP 409)
     */
    public function create(int $userId, CreateBudgetRequestDto $dto, string $role = 'staff', ?string $idempotencyKey = null): ?int
    {
        if (!$this->canWriteOrg($userId, $role, $dto->orgId, 'request.create')) {
            throw new WriteDeniedException();
        }

        $totalAmount = '0';
        $itemRows = [];
        foreach ($dto->items as $item) {
            $row = $item->toInsertArray();
            $itemRows[] = $row;
            $totalAmount = bcadd($totalAmount, $item->amount(), 2);
        }

        $key = ($idempotencyKey !== null && $idempotencyKey !== '') ? $idempotencyKey : null;
        $contentHash = self::contentHash($dto);

        Database::beginTransaction();
        try {
            // Must stay the FIRST statement: the idempotency lookup below is a
            // plain SELECT and would pin the snapshot (see lockCeiling()).
            if ($dto->orgId !== null) {
                $this->lockCeiling($dto->orgId);
            }

            if ($key !== null) {
                $existing = $this->requestRepo->findByIdempotencyKey($userId, $key);
                if ($existing !== null) {
                    $replayId = self::replayId($existing, $contentHash);
                    Database::commit();
                    return $replayId;
                }
            }

            // Budget ceiling BEFORE the new commitment lands (PR-09 P1):
            // allocated_received + transfer_in - transfer_out over live
            // allocations for (fiscal_year, org_id) must cover the existing
            // committed total plus this request. No allocation row = no
            // ceiling configured, so the check is skipped (legacy path).
            if ($dto->orgId !== null && $this->ceilingExceeded($dto->fiscalYear, $dto->orgId, $totalAmount, null)) {
                throw new BudgetCeilingExceededException('budget ceiling exceeded');
            }

            $requestId = $this->requestRepo->insert([
                'fiscal_year' => $dto->fiscalYear,
                'request_title' => $dto->requestTitle,
                'request_status' => 'draft',
                'total_amount' => $totalAmount,
                'created_by' => $userId,
                'org_id' => $dto->orgId,
                // revision 1 = first version a client can seed an edit from.
                'revision' => 1,
                'idempotency_key' => $key,
                'content_hash' => $contentHash,
            ]);

            foreach ($itemRows as $row) {
                $row['budget_request_id'] = $requestId;
                $this->itemRepo->insert($row);
            }

            $this->approvalRepo->log($requestId, 'created', $userId);
            Database::commit();
            return $requestId;
        } catch (ConflictException | BudgetCeilingExceededException | BudgetCeilingUnavailableException $e) {
            Database::rollback();
            throw $e;
        } catch (\Throwable $e) {
            Database::rollback();
            // A parallel request with the same key committed first: the UNIQUE
            // index refused our insert. Read the winner OUTSIDE the failed
            // transaction (its snapshot predates the winner) and replay it.
            if ($key !== null && $e instanceof \PDOException && self::isIdempotencyKeyCollision($e)) {
                $winner = $this->requestRepo->findByIdempotencyKey($userId, $key);
                if ($winner !== null) {
                    return self::replayId($winner, $contentHash);
                }
            }
            error_log("[BudgetRequestService::create] {$e->getMessage()}");
            return null;
        }
    }

    /**
     * ID to hand back for a stored request that shares the idempotency key.
     *
     * @param array<string,mixed> $existing row with id and content_hash
     * @throws ConflictException when the stored content differs from this call's
     */
    private static function replayId(array $existing, string $contentHash): int
    {
        if (($existing['content_hash'] ?? null) !== $contentHash) {
            throw new ConflictException('idempotency key reused with different content');
        }
        return (int) $existing['id'];
    }

    /** MySQL 1062 on uq_budget_requests_creator_idem; SQLite names the column instead. */
    private static function isIdempotencyKeyCollision(\PDOException $e): bool
    {
        return (($e->errorInfo[0] ?? null) === '23000')
            && (str_contains($e->getMessage(), 'uq_budget_requests_creator_idem')
                || str_contains($e->getMessage(), 'idempotency_key'));
    }

    /** Stable hash of the create payload for idempotency replay checks. */
    private static function contentHash(object $dto): string
    {
        $items = [];
        foreach ($dto->items ?? [] as $item) {
            $items[] = $item->toInsertArray();
        }
        $payload = [
            'request_title' => $dto->requestTitle ?? null,
            'fiscal_year' => $dto->fiscalYear ?? null,
            'org_id' => $dto->orgId ?? null,
            'items' => $items,
        ];
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * Serialization point for the ceiling of an organization: the FIRST
     * statement of every transaction that can add to one of its (fiscal_year,
     * org) buckets. Writers queue here, so each checks the ceiling against the
     * committed total of the one before it.
     *
     * A locking read, taken before any plain SELECT: InnoDB's default
     * REPEATABLE READ fixes the snapshot at the first plain SELECT, and a
     * locking read pins none, so a writer that waited here reads the previous
     * writer's commit afterwards. It locks allocation rows, not a range of
     * budget_requests: gap locks do not conflict with each other, so two
     * writers could both pass a range lock and then deadlock on their inserts.
     *
     * Keyed on organization_id alone, on purpose. budget_allocations has no
     * (fiscal_year, organization_id) index, so that pair makes MySQL intersect
     * the two single-column indexes and lock the rows of both, in two passes.
     * Writers on crossing buckets then take each other's rows in opposite
     * order and deadlock (measured: 1690 deadlocks in 12000 transactions,
     * lock-deadlock-stress-g.fy-org.txt). The organization index alone is one
     * pass in id order over rows no other organization shares, so different
     * organizations never wait on each other and the same one only queues
     * (0 in 12000). The price is that one org's fiscal years share a lock.
     *
     * No allocation row means no ceiling, so there is nothing to serialize.
     * SQLite (tests) has no FOR UPDATE.
     *
     * @throws BudgetCeilingUnavailableException the lock could not be taken (timeout, deadlock, missing table)
     */
    private function lockCeiling(int $orgId): void
    {
        $lock = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        try {
            Database::query('SELECT id FROM budget_allocations WHERE organization_id = ?' . $lock, [$orgId]);
        } catch (\Throwable $e) {
            throw self::ceilingUnavailable($e);
        }
    }

    /**
     * True when the committed total for (fiscal_year, org), counting this
     * request at $amount, would exceed the ceiling. $selfAmount is what this
     * request already contributes to the committed total read here (an edit
     * passes its stored amount, or its new amount once its own write is in);
     * it is taken out first so a request is never counted twice.
     * Reads budget_allocations directly (see ponytail note in create()).
     * Callers hold lockCeiling() for the organization.
     */
    private function ceilingExceeded(int $fiscalYear, int $orgId, string $amount, ?string $selfAmount): bool
    {
        try {
            $alloc = Database::queryOne(
                "SELECT COUNT(*) AS cnt,
                        COALESCE(SUM(allocated_received), 0) AS rec,
                        COALESCE(SUM(transfer_in), 0) AS tin,
                        COALESCE(SUM(transfer_out), 0) AS tout
                 FROM budget_allocations
                 WHERE fiscal_year = ? AND organization_id = ? AND status = 'active' AND deleted_at IS NULL
                   AND (allocated_received IS NOT NULL OR transfer_in IS NOT NULL OR transfer_out IS NOT NULL)",
                [$fiscalYear, $orgId]
            );
        } catch (\Throwable $e) {
            throw self::ceilingUnavailable($e);
        }
        if ($alloc === null || (int) ($alloc['cnt'] ?? 0) === 0) {
            return false; // no allocation configured for this (year, org): no ceiling
        }
        $ceiling = bcsub(bcadd((string) $alloc['rec'], (string) $alloc['tin'], 2), (string) $alloc['tout'], 2);
        if (bccomp($ceiling, '0', 2) <= 0) {
            return bccomp($amount, '0', 2) > 0;
        }

        try {
            $committedRow = Database::queryOne(
                "SELECT COALESCE(SUM(total_amount), 0) AS committed FROM budget_requests
                 WHERE fiscal_year = ? AND org_id = ? AND request_status IN ('draft','saved','pending','approved')",
                [$fiscalYear, $orgId]
            );
        } catch (\Throwable $e) {
            throw self::ceilingUnavailable($e);
        }
        $committed = (string) ($committedRow['committed'] ?? '0');
        if ($selfAmount !== null) {
            $committed = bcsub($committed, $selfAmount, 2);
        }
        return bccomp(bcadd($committed, $amount, 2), $ceiling, 2) > 0;
    }

    /** Fail closed: a ceiling that cannot be read must stop the write, not wave it through. */
    private static function ceilingUnavailable(\Throwable $cause): BudgetCeilingUnavailableException
    {
        error_log("[BudgetRequestService::ceilingExceeded] cannot read the budget ceiling: {$cause->getMessage()}");
        return new BudgetCeilingUnavailableException('budget ceiling cannot be read', 0, $cause);
    }

    /**
     * Find a request by ID with items and approval history.
     */
    public function findById(int $userId, string $role, int $id): ?array
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return null;
        }

        // READ scope mirrors list(): own request, or within the granted org
        // subtree, or an org-wide (all) grant, or super admin. Keeps the detail
        // view consistent with what list() shows (no "visible in list but 404 on
        // open"). WRITE paths (update/delete) stay owner-only below.
        if (!$this->canViewRequest($userId, $role, $request)) {
            return null;
        }

        $request['items'] = $this->itemRepo->findByRequestId($id);
        $request['approvals'] = $this->approvalRepo->findByRequestId($id);

        return $request;
    }

    /**
     * H3: write reach for one request permission. Admin bypasses; a scoped
     * caller needs the permission AND the target org inside its reach
     * (orgIdsForPermission, never the role-blind resolve()). orgId null
     * (legacy unassigned request) requires the permission plus a non-empty
     * reach — deliberately kept: pre-RBAC rows carry no org, and the owner
     * check downstream still confines writes to the creator. Tightening to
     * "unassigned writes denied" is a product decision, not a silent break.
     */
    private function canWriteOrg(int $userId, string $role, ?int $orgId, string $permission): bool
    {
        if ($role === 'admin') {
            return true;
        }
        $reach = $this->scopeResolver->orgIdsForPermission(['id' => $userId, 'role' => $role], $permission);
        if ($reach === null) {
            return true;
        }
        if ($orgId === null) {
            return $reach !== [];
        }

        return in_array($orgId, $reach, true);
    }

    /**
     * Additive READ visibility for a single request, consistent with list().
     *
     * @param array<string,mixed> $request
     */
    private function canViewRequest(int $userId, string $role, array $request): bool
    {
        if ($role === 'admin') {
            return true;
        }
        if ((int) $request['created_by'] === $userId) {
            return true;
        }
        $user = ['id' => $userId, 'role' => $role];
        if (!$this->scopeResolver->can($user, 'request.view')) {
            return false;
        }
        $allowedOrgs = $this->scopeResolver->orgIdsForPermission($user, 'request.view');
        if ($allowedOrgs === null) {
            return true;
        }
        $orgId = isset($request['org_id']) && $request['org_id'] !== null ? (int) $request['org_id'] : null;
        return $orgId !== null && in_array($orgId, $allowedOrgs, true);
    }

    /**
     * The bucket and amount an edit must fit under its ceiling, or null when
     * the edit adds no commitment: nothing but a title, a total that is not
     * higher in the same (fiscal_year, org), or a request without an org.
     * A move into another bucket always adds to that bucket, whatever the
     * amount. So a request that is already over its ceiling can still be
     * lowered, renamed or rewritten to the same total.
     *
     * @param array<string,mixed> $request the stored row
     * @param array<string,mixed> $changes the header fields the edit writes
     * @return array{fiscalYear: int, orgId: int, amount: string}|null
     */
    private static function addedCommitment(array $request, array $changes): ?array
    {
        $storedOrgId = (int) ($request['org_id'] ?? 0);
        $orgId = (int) ($changes['org_id'] ?? $storedOrgId);
        if ($orgId === 0) {
            return null; // legacy request without an org: no ceiling applies
        }

        $fiscalYear = (int) ($changes['fiscal_year'] ?? $request['fiscal_year'] ?? 0);
        $storedAmount = bcadd((string) ($request['total_amount'] ?? '0'), '0', 2);
        $amount = isset($changes['total_amount']) ? (string) $changes['total_amount'] : $storedAmount;

        $sameBucket = $orgId === $storedOrgId && $fiscalYear === (int) ($request['fiscal_year'] ?? 0);
        if ($sameBucket && bccomp($amount, $storedAmount, 2) <= 0) {
            return null;
        }

        return ['fiscalYear' => $fiscalYear, 'orgId' => $orgId, 'amount' => $amount];
    }

    /**
     * Update a draft/saved request.
     *
     * An edit that adds commitment to a (fiscal year, org) bucket is held to
     * that bucket's ceiling, serialized with every other writer to it.
     *
     * @throws ConflictException                 the revision is stale (HTTP 409)
     * @throws BudgetCeilingExceededException    the edit would push the bucket over its ceiling (HTTP 422)
     * @throws BudgetCeilingUnavailableException the ceiling could not be read, nothing was written (HTTP 503)
     */
    public function update(int $userId, string $role, int $id, UpdateBudgetRequestDto $dto, int $expectedRevision = -1): bool
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return false;
        }

        if (!$this->canWriteOrg($userId, $role, (int) ($request['org_id'] ?? 0) ?: null, 'request.create')) {
            return false;
        }

        if ($role !== 'admin' && (int) $request['created_by'] !== $userId) {
            return false;
        }

        if (!in_array($request['request_status'], self::EDITABLE_STATUSES, true)) {
            return false;
        }

        $updateData = [];
        if ($dto->requestTitle !== null) {
            $updateData['request_title'] = $dto->requestTitle;
        }
        if ($dto->fiscalYear !== null) {
            $updateData['fiscal_year'] = $dto->fiscalYear;
        }
        if ($dto->orgId !== null) {
            if (!$this->canWriteOrg($userId, $role, $dto->orgId, 'request.create')) {
                return false;
            }
            $updateData['org_id'] = $dto->orgId;
        }

        if ($dto->items !== null) {
            $totalAmount = '0';
            $itemRows = [];
            foreach ($dto->items as $item) {
                $itemRows[] = $item->toInsertArray();
                $totalAmount = bcadd($totalAmount, $item->amount(), 2);
            }
            $updateData['total_amount'] = $totalAmount;
        }

        if (!empty($updateData) || $dto->items !== null) {
            // PR-09 P1 optimistic lock: the client seeds its edit from the
            // revision it loaded. A second tab that still holds the old
            // revision loses with a 409 and the first save stays intact.
            // -1 means the client sent no revision; the DTO rejects that with
            // a 422 before this point, so reaching it is a caller bug.
            if ($expectedRevision < 0) {
                throw new ConflictException('stale budget request revision');
            }

            $added = self::addedCommitment($request, $updateData);

            Database::beginTransaction();
            try {
                // First statement of the transaction when the edit adds to a
                // bucket: see lockCeiling().
                if ($added !== null) {
                    $this->lockCeiling($added['orgId']);
                }

                $updated = $this->requestRepo->updateWhereRevision(
                    $id,
                    (string) $request['request_status'],
                    $expectedRevision,
                    $updateData,
                );
                if (!$updated) {
                    throw new ConflictException('stale budget request revision');
                }

                // After the revision matched, so a stale tab gets its 409 before
                // a ceiling verdict, and $request is known to be current. The
                // committed total now holds this request at its new amount.
                if ($added !== null && $this->ceilingExceeded($added['fiscalYear'], $added['orgId'], $added['amount'], $added['amount'])) {
                    throw new BudgetCeilingExceededException('budget ceiling exceeded');
                }

                if ($dto->items !== null) {
                    $this->itemRepo->replaceItemsUnsafe($id, $itemRows);
                }

                $this->approvalRepo->log($id, 'modified', $userId);
                Database::commit();
            } catch (ConflictException | BudgetCeilingExceededException | BudgetCeilingUnavailableException $e) {
                Database::rollback();
                throw $e;
            } catch (\Throwable $e) {
                Database::rollback();
                error_log("[BudgetRequestService::update] {$e->getMessage()}");
                return false;
            }
        }

        return true;
    }

    /**
     * Delete a draft/saved request.
     */
    public function delete(int $userId, string $role, int $id): bool
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return false;
        }

        if (!$this->canWriteOrg($userId, $role, (int) ($request['org_id'] ?? 0) ?: null, 'request.create')) {
            return false;
        }

        if ($role !== 'admin' && (int) $request['created_by'] !== $userId) {
            return false;
        }

        if (!in_array($request['request_status'], self::EDITABLE_STATUSES, true)) {
            return false;
        }

        Database::beginTransaction();
        try {
            // Capture attachment blob paths BEFORE the delete - the files table
            // cascades with the request, so the paths are gone once committed.
            // Best-effort: a failed capture must never block the delete itself.
            $blobPaths = [];
            try {
                $blobPaths = array_map(
                    static fn (array $row): string => (string) $row['file_path'],
                    Database::query("SELECT file_path FROM files WHERE request_id = ?", [$id]),
                );
            } catch (\Throwable $e) {
                error_log("[BudgetRequestService::delete] blob path capture: {$e->getMessage()}");
            }

            // Delete only if the status still matches the row we checked.
            // A submit committing between the read and this write makes the
            // conditional delete affect zero rows, so no child rows are touched.
            $status = (string) $request['request_status'];
            $deleted = $this->requestRepo->deleteWhereStatus($id, $status);
            if (!$deleted) {
                Database::rollback();
                return false;
            }

            // approvals rows cascade with the request, so the audit must live
            // in activity_logs, which has no FK to budget_requests.
            Database::insert('activity_logs', [
                'user_id' => $userId,
                'action' => 'request.deleted',
                'details' => json_encode([
                    'request_id' => $id,
                    'request_title' => $request['request_title'] ?? null,
                    'fiscal_year' => $request['fiscal_year'] ?? null,
                    'request_status' => $status,
                ], JSON_UNESCAPED_UNICODE),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[BudgetRequestService::delete] {$e->getMessage()}");
            return false;
        }

        // Best-effort blob cleanup after a successful delete - the rows are
        // gone (cascade), so nothing else will ever unlink these files.
        foreach ($blobPaths as $webPath) {
            $full = FileService::containedPath($webPath);
            if ($full !== null && is_file($full)) {
                @unlink($full);
            }
        }

        return true;
    }

    /**
     * Submit a draft/saved request for approval (atomic).
     */
    public function submit(int $userId, int $id, string $role = 'staff'): bool
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return false;
        }

        if (!$this->canWriteOrg($userId, $role, (int) ($request['org_id'] ?? 0) ?: null, 'request.submit')) {
            return false;
        }

        if ((int) $request['created_by'] !== $userId) {
            return false;
        }

        if (!in_array($request['request_status'], self::EDITABLE_STATUSES, true)) {
            return false;
        }

        Database::beginTransaction();
        try {
            // Start at the first ACTIVE level: a gap (inactive level 1) must not
            // park the request on a level nobody can act at (M3).
            $firstLevel = $this->approvalChain->firstActiveLevel();
            $updated = $this->requestRepo->updateWhereStatus($id, $request['request_status'], [
                'request_status' => 'pending',
                'current_level' => $firstLevel > 0 ? $firstLevel : null,
                'submitted_at' => date('Y-m-d H:i:s'),
            ]);

            if (!$updated) {
                Database::rollback();
                return false;
            }

            $this->approvalRepo->log($id, 'submitted', $userId);
            Database::commit();

            $this->dispatchSubmitNotifications($id, $request, $firstLevel);
            return true;
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[BudgetRequestService::submit] {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Approve a pending request.
     *
     * A request that sits in the multi-step chain (current_level >= 1) is
     * delegated to ApprovalChainService so both endpoints share one pipeline:
     * chain levels, per-grant scope, timestamps and notifications. Only
     * requests outside a chain use the legacy single-step path.
     */
    public function approve(int $userId, string $role, int $id, ApprovalActionDto $dto): bool
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return false;
        }

        if ($request['request_status'] !== 'pending') {
            return false;
        }

        if ($role !== 'admin') {
            return false;
        }

        if ((int) ($request['current_level'] ?? 0) >= 1) {
            $result = $this->approvalChain->act(
                ['id' => $userId, 'role' => $role],
                $id,
                'approve',
                $dto->note
            );

            return $result['ok'] === true;
        }

        Database::beginTransaction();
        try {
            $updated = $this->requestRepo->updateWhereStatus($id, 'pending', [
                'request_status' => 'approved',
                'approved_at' => date('Y-m-d H:i:s'),
            ]);

            if (!$updated) {
                Database::rollback();
                return false;
            }

            $this->approvalRepo->log($id, 'approved', $userId, $dto->note);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[BudgetRequestService::approve] {$e->getMessage()}");
            return false;
        }

        $this->dispatchStatusNotification((int) $request['created_by'], 'approved', 'คำขอได้รับการอนุมัติ', $request['request_title'], "/requests/{$id}");
        return true;
    }

    /**
     * Reject a pending request. Chain requests delegate to
     * ApprovalChainService (see approve()).
     */
    public function reject(int $userId, string $role, int $id, ApprovalActionDto $dto): bool
    {
        $request = $this->requestRepo->findById($id);
        if ($request === null) {
            return false;
        }

        if ($request['request_status'] !== 'pending') {
            return false;
        }

        if ($role !== 'admin') {
            return false;
        }

        if ((int) ($request['current_level'] ?? 0) >= 1) {
            $result = $this->approvalChain->act(
                ['id' => $userId, 'role' => $role],
                $id,
                'reject',
                $dto->note
            );

            return $result['ok'] === true;
        }

        Database::beginTransaction();
        try {
            $updated = $this->requestRepo->updateWhereStatus($id, 'pending', [
                'request_status' => 'rejected',
                'rejected_at' => date('Y-m-d H:i:s'),
                'rejected_reason' => $dto->note,
            ]);

            if (!$updated) {
                Database::rollback();
                return false;
            }

            $this->approvalRepo->log($id, 'rejected', $userId, $dto->note);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            error_log("[BudgetRequestService::reject] {$e->getMessage()}");
            return false;
        }

        $reason = $dto->note ? " - {$dto->note}" : '';
        $this->dispatchStatusNotification((int) $request['created_by'], 'rejected', 'คำขอถูกปฏิเสธ', $request['request_title'] . $reason, "/requests/{$id}");
        return true;
    }

    /**
     * Notify the approvers eligible at the request's first level. Recipients
     * come from the same role+scope rule the chain enforces, not the legacy
     * org-bound `approvers` table (M3). The submit is already committed here,
     * so a lookup or one delivery failure must not end the loop for the rest
     * (F4).
     */
    private function dispatchSubmitNotifications(int $requestId, array $request, int $firstLevel): void
    {
        $orgId = isset($request['org_id']) && $request['org_id'] !== null ? (int) $request['org_id'] : null;
        try {
            $userIds = $this->approvalChain->eligibleApproversAt($firstLevel, $orgId);
        } catch (\Throwable $e) {
            error_log("[BudgetRequestService::dispatchSubmitNotifications] recipient lookup: {$e->getMessage()}");

            return;
        }
        foreach ($userIds as $userId) {
            try {
                $this->notificationService->notify(
                    $userId,
                    'approval_request',
                    'มีคำของบประมาณรออนุมัติ',
                    $request['request_title'],
                    "/requests/{$requestId}"
                );
            } catch (\Throwable $e) {
                error_log("[BudgetRequestService::dispatchSubmitNotifications] {$e->getMessage()}");
            }
        }
    }

    private function dispatchStatusNotification(int $userId, string $type, string $title, string $message, string $link): void
    {
        try {
            $this->notificationService->notify($userId, $type, $title, $message, $link);
        } catch (\Throwable $e) {
            error_log("[BudgetRequestService::dispatchStatusNotification] {$e->getMessage()}");
        }
    }
}
