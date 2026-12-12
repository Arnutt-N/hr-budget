<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use App\Services\BudgetRequestService;
use App\Dtos\ApprovalActionDto;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Repositories\BudgetRequestRepository;
use App\Repositories\BudgetRequestItemRepository;
use App\Repositories\BudgetRequestApprovalRepository;
use App\Core\Database;
use App\Core\ConflictException;
use App\Dtos\TrackingItemDto;

/**
 * Lightweight stubs for repository classes.
 * These record calls so we can assert behavior.
 */
class StubRequestRepo extends BudgetRequestRepository
{
    public ?array $lastFindById = null;
    public ?int $insertResult = null;
    public ?array $insertCalledWith = null;
    public ?array $lastUpdateData = null;
    public bool $deleteCalled = false;
    public bool $deleteWhereStatusCalled = false;
    private ?array $findByIdReturn;
    private bool $updateWhereStatusResult = true;
    private bool $updateWhereRevisionResult = true;
    private bool $deleteWhereStatusResult = true;
    /** @var array<string,array> "userId:key" -> stored row */
    public array $idempotencyRows = [];

    public function __construct(?array $findByIdReturn = []) {
        $this->findByIdReturn = $findByIdReturn;
    }

    public function setUpdateWhereStatusResult(bool $result): void {
        $this->updateWhereStatusResult = $result;
    }

    public function setUpdateWhereRevisionResult(bool $result): void {
        $this->updateWhereRevisionResult = $result;
    }

    public function setDeleteWhereStatusResult(bool $result): void {
        $this->deleteWhereStatusResult = $result;
    }

    public function findById(int $id): ?array { $this->lastFindById = ['id' => $id]; return $this->findByIdReturn; }
    public function insert(array $data): int {
        $this->insertCalledWith = $data;
        $id = $this->insertResult ?? 1;
        if (!empty($data['idempotency_key'])) {
            $this->idempotencyRows[($data['created_by'] ?? 0) . ':' . $data['idempotency_key']] = ['id' => $id, 'content_hash' => $data['content_hash'] ?? null];
        }
        return $id;
    }
    public function update(int $id, array $data): bool { $this->lastUpdateData = ['id' => $id, 'data' => $data]; return true; }
    public function updateWhereStatus(int $id, string $expectedStatus, array $data): bool {
        $this->lastUpdateData = ['id' => $id, 'expected_status' => $expectedStatus, 'data' => $data];
        return $this->updateWhereStatusResult;
    }
    public function updateWhereRevision(int $id, string $expectedStatus, int $expectedRevision, array $data): bool {
        $this->lastUpdateData = ['id' => $id, 'expected_status' => $expectedStatus, 'expected_revision' => $expectedRevision, 'data' => $data];
        return $this->updateWhereRevisionResult;
    }
    public function findByIdempotencyKey(int $userId, string $key): ?array {
        return $this->idempotencyRows["{$userId}:{$key}"] ?? null;
    }
    public function delete(int $id): bool { $this->deleteCalled = true; return true; }
    public function deleteWhereStatus(int $id, string $expectedStatus): bool {
        $this->deleteWhereStatusCalled = true;
        return $this->deleteWhereStatusResult;
    }
    public function findAll(array $filters, int $limit, int $offset): array { return []; }
    public function count(array $filters): int { return 0; }
}

class StubItemRepo extends BudgetRequestItemRepository
{
    public array $insertedItems = [];
    public bool $replaceUnsafeCalled = false;

    public function findByRequestId(int $requestId): array { return []; }
    public function insert(array $data): int { $this->insertedItems[] = $data; return 1; }
    public function replaceItems(int $requestId, array $itemRows): void { }
    public function replaceItemsUnsafe(int $requestId, array $itemRows): void { $this->replaceUnsafeCalled = true; }
    public function deleteByRequestId(int $requestId): bool { return true; }
    public function delete(int $id): bool { return true; }
}

class StubApprovalRepo extends BudgetRequestApprovalRepository
{
    public array $logs = [];

    public function log(int $requestId, string $action, int $userId, ?string $note = null): int {
        $this->logs[] = ['request_id' => $requestId, 'action' => $action, 'user_id' => $userId, 'note' => $note];
        return count($this->logs);
    }
    public function findByRequestId(int $requestId): array { return []; }
}

class BudgetRequestServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        // findById() now resolves RBAC scope (additive read visibility), so the
        // resolver's tables must exist. Empty tables → empty scope → the
        // owner/admin checks below still decide visibility as before.
        $pdo->exec(
            "CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER, name_th TEXT);
             CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
             CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT);
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
             CREATE TABLE user_access_grants (
                id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER,
                scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE activity_logs (
                id INTEGER PRIMARY KEY, user_id INTEGER, action TEXT, details TEXT
             );
             CREATE TABLE budget_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, request_title TEXT, request_status TEXT,
                current_level INTEGER, total_amount TEXT DEFAULT '0.00', created_by INTEGER, org_id INTEGER,
                revision INTEGER NOT NULL DEFAULT 0,
                idempotency_key TEXT, content_hash TEXT,
                approved_at TEXT, rejected_at TEXT, rejected_reason TEXT
             );
             CREATE UNIQUE INDEX uidx_budget_requests_idem
                ON budget_requests (created_by, idempotency_key) WHERE idempotency_key IS NOT NULL;
             CREATE TABLE budget_request_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, budget_request_id INTEGER,
                category_item_id INTEGER, item_name TEXT,
                quantity TEXT, unit_price TEXT, amount TEXT, remark TEXT
             );
             CREATE TABLE budget_allocations (
                id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, organization_id INTEGER,
                plan_id INTEGER, category_id INTEGER, item_id INTEGER, activity_id INTEGER,
                allocated_pba TEXT DEFAULT '0.00', allocated_received TEXT DEFAULT '0.00',
                transfer_in TEXT DEFAULT '0.00', transfer_out TEXT DEFAULT '0.00',
                net_budget TEXT DEFAULT '0.00', disbursed TEXT DEFAULT '0.00',
                po_commitment TEXT DEFAULT '0.00', remaining TEXT DEFAULT '0.00',
                status TEXT DEFAULT 'active', deleted_at TEXT
             );
             CREATE TABLE budget_transfers (
                id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER,
                source_allocation_id INTEGER, destination_allocation_id INTEGER,
                amount TEXT, status TEXT DEFAULT 'draft',
                approved_by INTEGER, approved_at TEXT, created_by INTEGER
             );
             CREATE TABLE budget_request_approvals (
                id INTEGER PRIMARY KEY, budget_request_id INTEGER, action TEXT,
                level INTEGER, user_id INTEGER, note TEXT, created_at TEXT
             );
             CREATE TABLE approval_levels (
                id INTEGER PRIMARY KEY, level INTEGER, role_code TEXT, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE notifications (
                id INTEGER PRIMARY KEY, user_id INTEGER, type TEXT, title TEXT,
                message TEXT, link TEXT, is_read INTEGER DEFAULT 0
             );"
        );
        // A configured single-level chain: submit starts at its first active level.
        $pdo->exec("INSERT INTO approval_levels (id, level, role_code, is_active) VALUES (1, 1, 'approver_division', 1)");
        // H3: mutation tests act as user 5 with request write permissions.
        $pdo->exec(
            "INSERT INTO roles (id, code, name_th, is_active) VALUES (1, 'planner', 'Planner', 1);
             INSERT INTO permissions (id, code) VALUES (1, 'request.create'), (2, 'request.submit');
             INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1), (1, 2);
             INSERT INTO organizations (id, parent_id) VALUES (1, NULL);
             INSERT INTO user_access_grants (id, user_id, role_id, scope_type, scope_ref_id, is_active)
             VALUES (1, 5, 1, 'organization', 1, 1), (2, 3, 1, 'organization', 1, 1);"
        );
        Database::setInstance($pdo);
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function makeService(?array $requestRow = []): array {
        $reqRepo = new StubRequestRepo($requestRow);
        $itemRepo = new StubItemRepo();
        $approvalRepo = new StubApprovalRepo();
        $service = new BudgetRequestService($reqRepo, $itemRepo, $approvalRepo);
        return [$service, $reqRepo, $itemRepo, $approvalRepo];
    }

    // --- CREATE ---

    /** @test */
    public function create_inserts_request_and_items_and_logs(): void
    {
        [$service, $reqRepo, $itemRepo, $approvalRepo] = $this->makeService();
        $dto = new CreateBudgetRequestDto('Test', 2569, null, [
            new BudgetRequestItemDto('Item A', '2', '100'),
        ]);

        $id = $service->create(5, $dto);
        $this->assertSame(1, $id);
        $this->assertCount(1, $itemRepo->insertedItems);
        $this->assertCount(1, $approvalRepo->logs);
        $this->assertSame('created', $approvalRepo->logs[0]['action']);
    }

    /** @test */
    public function create_calculates_total_amount(): void
    {
        [$service, $reqRepo] = $this->makeService();
        $dto = new CreateBudgetRequestDto('Test', 2569, null, [
            new BudgetRequestItemDto('A', '2', '100'),
            new BudgetRequestItemDto('B', '3', '50'),
        ]);

        $service->create(5, $dto);
        $this->assertSame('350.00', $reqRepo->insertCalledWith['total_amount']);
    }

    // --- FIND BY ID ---

    /** @test */
    public function findById_returns_null_for_missing(): void
    {
        [$service] = $this->makeService(null);
        $this->assertNull($service->findById(5, 'staff', 999));
    }

    /** @test */
    public function findById_returns_null_for_other_users_request(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 10]);
        $this->assertNull($service->findById(5, 'staff', 1));
    }

    /** @test */
    public function findById_admin_sees_all(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 10]);
        $result = $service->findById(1, 'admin', 1);
        $this->assertNotNull($result);
        $this->assertSame(1, $result['id']);
    }

    // --- SUBMIT ---

    /** @test */
    public function submit_changes_draft_to_pending(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft', 'request_title' => 'Test', 'org_id' => 1]);

        $this->assertTrue($service->submit(5, 1));
        $this->assertSame('pending', $reqRepo->lastUpdateData['data']['request_status']);
        $this->assertSame(1, $reqRepo->lastUpdateData['data']['current_level']);
        $this->assertSame('draft', $reqRepo->lastUpdateData['expected_status']);
        $this->assertArrayHasKey('submitted_at', $reqRepo->lastUpdateData['data']);
        $this->assertSame('submitted', $approvalRepo->logs[0]['action']);
    }

    /** @test */
    public function submit_fails_for_wrong_owner(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 10, 'request_status' => 'draft']);
        $this->assertFalse($service->submit(5, 1));
    }

    /** @test */
    public function submit_fails_for_already_pending(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending']);
        $this->assertFalse($service->submit(5, 1));
    }

    // --- APPROVE ---

    /** @test */
    public function approve_changes_pending_to_approved(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending', 'request_title' => 'Test', 'org_id' => 1]);
        $dto = new ApprovalActionDto('LG');

        $this->assertTrue($service->approve(3, 'admin', 1, $dto));
        $this->assertSame('approved', $reqRepo->lastUpdateData['data']['request_status']);
        $this->assertSame('pending', $reqRepo->lastUpdateData['expected_status']);
        $this->assertSame('approved', $approvalRepo->logs[0]['action']);
    }

    /** @test */
    public function approve_fails_for_draft(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft']);
        $this->assertFalse($service->approve(3, 'admin', 1, new ApprovalActionDto()));
    }

    /** @test */
    public function approve_fails_for_non_admin(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending']);
        $this->assertFalse($service->approve(3, 'staff', 1, new ApprovalActionDto()));
    }

    /** @test */
    public function approve_succeeds_for_admin_self_approval(): void
    {
        [$service, , , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 3, 'request_status' => 'pending', 'request_title' => 'Self', 'org_id' => 1]);
        $this->assertTrue($service->approve(3, 'admin', 1, new ApprovalActionDto('OK')));
        $this->assertSame('approved', $approvalRepo->logs[0]['action']);
    }

    /** @test */
    public function approve_delegates_chain_requests_instead_of_single_step(): void
    {
        // current_level >= 1 → the multi-step chain owns the transition. The
        // legacy conditional update must not run (it would bypass the chain
        // and desync current_level).
        [$service, $reqRepo] = $this->makeService([
            'id' => 1, 'created_by' => 5, 'request_status' => 'pending',
            'request_title' => 'Chain', 'org_id' => 1, 'current_level' => 1,
        ]);

        $service->approve(3, 'admin', 1, new ApprovalActionDto('OK'));

        $this->assertNull($reqRepo->lastUpdateData, 'legacy updateWhereStatus must not run for chain requests');
    }

    // --- REJECT ---

    /** @test */
    public function reject_changes_pending_to_rejected_with_reason(): void
    {
        [$service, $reqRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending', 'request_title' => 'Test']);
        $dto = new ApprovalActionDto('Incomplete docs');

        $this->assertTrue($service->reject(3, 'admin', 1, $dto));
        $this->assertSame('rejected', $reqRepo->lastUpdateData['data']['request_status']);
        $this->assertSame('Incomplete docs', $reqRepo->lastUpdateData['data']['rejected_reason']);
    }

    /** @test */
    public function reject_fails_for_non_admin(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending']);
        $this->assertFalse($service->reject(3, 'staff', 1, new ApprovalActionDto('reason')));
    }

    // --- UPDATE ---

    /** @test */
    public function update_fails_for_approved_request(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'approved']);
        $this->assertFalse($service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'New')));
    }

    /** @test */
    public function update_succeeds_for_draft(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft']);

        $this->assertTrue($service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated'), expectedRevision: 1));
        $this->assertSame('Updated', $reqRepo->lastUpdateData['data']['request_title']);
        $this->assertSame('modified', $approvalRepo->logs[0]['action']);
    }

    // --- DELETE ---

    /** @test */
    public function delete_fails_for_pending(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'pending']);
        $this->assertFalse($service->delete(5, 'staff', 1));
    }

    /** @test */
    public function delete_succeeds_for_draft(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft']);

        $this->assertTrue($service->delete(5, 'staff', 1));
        $this->assertTrue($reqRepo->deleteWhereStatusCalled);
        $this->assertSame([], $approvalRepo->logs);
        $logs = Database::query('SELECT action, details FROM activity_logs');
        $this->assertCount(1, $logs);
        $this->assertSame('request.deleted', $logs[0]['action']);
    }

    /** @test */
    public function update_rollbackswhen_status_changed_between_read_and_write(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft']);
        $reqRepo->setUpdateWhereRevisionResult(false);

        $threw = false;
        try {
            $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated'), expectedRevision: 1);
        } catch (ConflictException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'a lost revision race surfaces as a 409 conflict, not a silent false');
        $this->assertSame([], $approvalRepo->logs);
    }

    /** @test */
    public function delete_rollbackswhen_status_changed_between_read_and_write(): void
    {
        [$service, $reqRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft', 'request_title' => 'T']);
        $reqRepo->setDeleteWhereStatusResult(false);

        $this->assertFalse($service->delete(5, 'staff', 1));
        $this->assertSame([], Database::query('SELECT * FROM activity_logs'));
    }

    /** @test */
    public function create_lets_an_admin_place_a_request_in_any_organization(): void
    {
        [$service] = $this->makeService();
        $dto = new CreateBudgetRequestDto('Test', 2569, 77, [
            new BudgetRequestItemDto('Item A', '1', '10'),
        ]);

        try { $service->create(5, $dto); $this->fail('expected WriteDeniedException'); } catch (\App\Services\WriteDeniedException $e) { $this->assertTrue(true); }
        $this->assertSame(1, $service->create(5, $dto, 'admin'));
    }

    // --- PR-09 P1 (R09): revision / idempotency / ceiling / double-sided transfer ---
    // ponytail: ceiling + transfer read/write budget_allocations +
    // budget_transfers through Database directly in BudgetRequestService.
    // Upgrade path: dedicated AllocationRepository when a second caller needs it.

    /** @test */
    public function stale_tab_update_throws_conflict_and_first_save_stays_intact(): void
    {
        $service = new BudgetRequestService();
        $dto = new CreateBudgetRequestDto('R09', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]);
        $id = $service->create(5, $dto);
        $this->assertNotNull($id);

        $first = $service->findById(5, 'staff', $id);
        $this->assertSame(1, (int) $first['revision'], 'fresh request starts at revision 1');

        $this->assertTrue($service->update(5, 'staff', $id, new UpdateBudgetRequestDto(
            requestTitle: 'First save',
            items: [new BudgetRequestItemDto('Item A', '1', '100')],
        ), expectedRevision: 1));

        $threw = false;
        try {
            $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(
                requestTitle: 'Stale tab',
                items: [new BudgetRequestItemDto('Item B', '9', '999')],
            ), expectedRevision: 1);
        } catch (ConflictException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'second tab with stale revision must get a 409 conflict');

        $after = $service->findById(5, 'staff', $id);
        $this->assertSame('First save', $after['request_title']);
        $this->assertSame(2, (int) $after['revision']);
        $this->assertCount(1, $after['items']);
        $this->assertSame('Item A', $after['items'][0]['item_name']);
    }

    /** @test */
    public function update_without_expected_revision_is_rejected(): void
    {
        $service = new BudgetRequestService();
        $id = $service->create(5, new CreateBudgetRequestDto('NoRev', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]));
        $this->assertNotNull($id);

        $threw = false;
        try {
            $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'x'));
        } catch (ConflictException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'missing expectedRevision (-1) must not silently overwrite');
    }

    /** @test */
    public function create_with_same_idempotency_key_and_content_returns_same_id(): void
    {
        [$service] = $this->makeService();
        $mk = fn (): CreateBudgetRequestDto => new CreateBudgetRequestDto('Same', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]);

        $first = $service->create(5, $mk(), idempotencyKey: 'tab-1-key');
        $second = $service->create(5, $mk(), idempotencyKey: 'tab-1-key');
        $this->assertNotNull($first);
        $this->assertSame($first, $second, 'resubmit with same key + same content returns the original ID');
    }

    /** @test */
    public function create_with_same_key_but_different_content_throws_conflict(): void
    {
        [$service] = $this->makeService();
        $service->create(5, new CreateBudgetRequestDto('A', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]), idempotencyKey: 'tab-1-key');

        $threw = false;
        try {
            $service->create(5, new CreateBudgetRequestDto('B', 2569, 1, [
                new BudgetRequestItemDto('Item A', '1', '100'),
            ]), idempotencyKey: 'tab-1-key');
        } catch (ConflictException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'same key with different content hash must be a 409');
    }

    /** @test */
    public function create_idempotency_key_is_scoped_per_user(): void
    {
        [$service, $reqRepo] = $this->makeService();
        $mk = fn (): CreateBudgetRequestDto => new CreateBudgetRequestDto('A', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]);
        $a = $service->create(5, $mk(), 'admin', 'shared-key');
        $b = $service->create(3, $mk(), 'admin', 'shared-key');
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertArrayHasKey('5:shared-key', $reqRepo->idempotencyRows);
        $this->assertArrayHasKey('3:shared-key', $reqRepo->idempotencyRows, 'different users may reuse the same key string independently');
    }

    /** @test */
    public function two_concurrent_requests_against_one_ceiling_only_one_passes(): void
    {
        // Ceiling 30,000 for (2569, org 1); no live commitments yet.
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '30000.00', 'allocated_received' => '30000.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '30000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '30000.00',
            'status' => 'active',
        ]);
        $service = new BudgetRequestService();
        $mk = fn (): CreateBudgetRequestDto => new CreateBudgetRequestDto('Big', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '20000'),
        ]);

        $first = $service->create(5, $mk());
        $second = $service->create(5, $mk());

        $this->assertNotNull($first, 'first 20k against a 30k ceiling passes');
        $this->assertNull($second, 'second 20k (20k+20k > 30k) must be rejected');
        $this->assertCount(1, Database::query('SELECT id FROM budget_requests'));
    }

    /** @test */
    public function transfer_moves_amount_net_zero_with_single_approval(): void
    {
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '100000.00', 'allocated_received' => '100000.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '100000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '100000.00',
            'status' => 'active',
        ]);
        $src = (int) Database::getInstance()->lastInsertId();
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '10000.00', 'allocated_received' => '10000.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '10000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '10000.00',
            'status' => 'active',
        ]);
        $dst = (int) Database::getInstance()->lastInsertId();

        $service = new BudgetRequestService();
        $transferId = $service->transferBudget(5, 'staff', $src, $dst, '10000.00');
        $this->assertNotNull($transferId);

        $s = Database::queryOne('SELECT * FROM budget_allocations WHERE id = ?', [$src]);
        $d = Database::queryOne('SELECT * FROM budget_allocations WHERE id = ?', [$dst]);
        $this->assertSame('10000.00', bcadd((string) $s['transfer_out'], '0', 2));
        $this->assertSame('10000.00', bcadd((string) $d['transfer_in'], '0', 2));
        $net = bcadd(bcadd((string) $s['transfer_in'], (string) $d['transfer_in'], 2), bcsub('0', bcadd((string) $s['transfer_out'], (string) $d['transfer_out'], 2), 2), 2);
        $this->assertSame('0.00', $net, 'double-sided transfer must net to zero');
        $this->assertSame('90000.00', bcadd((string) $s['net_budget'], '0', 2));
        $this->assertSame('20000.00', bcadd((string) $d['net_budget'], '0', 2));
        $this->assertSame('90000.00', bcadd((string) $s['remaining'], '0', 2));
        $this->assertSame('20000.00', bcadd((string) $d['remaining'], '0', 2));

        $row = Database::queryOne('SELECT * FROM budget_transfers WHERE id = ?', [$transferId]);
        $this->assertSame($src, (int) $row['source_allocation_id']);
        $this->assertSame($dst, (int) $row['destination_allocation_id']);
        $this->assertSame('approved', $row['status'], 'one transfer row, one approval');
        $this->assertSame(5, (int) $row['approved_by']);
        $this->assertNotNull($row['approved_at']);
    }

    /** @test */
    public function transfer_across_fiscal_years_is_rejected_without_moving_money(): void
    {
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '100000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '100000.00',
            'status' => 'active',
        ]);
        $src = (int) Database::getInstance()->lastInsertId();
        Database::insert('budget_allocations', [
            'fiscal_year' => 2570, 'organization_id' => 1,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '10000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '10000.00',
            'status' => 'active',
        ]);
        $dst = (int) Database::getInstance()->lastInsertId();

        $service = new BudgetRequestService();
        $this->assertNull($service->transferBudget(5, 'staff', $src, $dst, '10000.00'));

        $s = Database::queryOne('SELECT transfer_out, net_budget FROM budget_allocations WHERE id = ?', [$src]);
        $this->assertSame('0.00', bcadd((string) $s['transfer_out'], '0', 2));
        $this->assertSame('100000.00', bcadd((string) $s['net_budget'], '0', 2));
        $this->assertCount(0, Database::query('SELECT id FROM budget_transfers'));
    }

    /** @test */
    public function transfer_without_write_permission_on_either_side_is_rejected(): void
    {
        // org 1 is the caller's granted org; org 77 is outside reach.
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '100000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '100000.00',
            'status' => 'active',
        ]);
        $src = (int) Database::getInstance()->lastInsertId();
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 77,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '10000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '10000.00',
            'status' => 'active',
        ]);
        $dst = (int) Database::getInstance()->lastInsertId();

        $service = new BudgetRequestService();
        $this->assertNull($service->transferBudget(5, 'staff', $src, $dst, '10000.00'),
            'destination org outside write reach must block the transfer');
        $this->assertCount(0, Database::query('SELECT id FROM budget_transfers'));
        $s = Database::queryOne('SELECT transfer_out FROM budget_allocations WHERE id = ?', [$src]);
        $this->assertSame('0.00', bcadd((string) $s['transfer_out'], '0', 2));
    }

    /** @test */
    public function transfer_to_self_is_rejected(): void
    {
        Database::insert('budget_allocations', [
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '100000.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '100000.00',
            'status' => 'active',
        ]);
        $src = (int) Database::getInstance()->lastInsertId();

        $service = new BudgetRequestService();
        $this->assertNull($service->transferBudget(5, 'staff', $src, $src, '1000.00'));
        $this->assertCount(0, Database::query('SELECT id FROM budget_transfers'));
    }

    /** @test */
    public function tracking_item_accepts_negative_transfer_only(): void
    {
        $ok = new TrackingItemDto(15, '100000.00', '-10000.00', '0', '0', '0');
        $this->assertEmpty($ok->validate(), 'a negative transfer (out) must stay auditable');

        $bad = new TrackingItemDto(15, '-1', '0', '0', '0', '0');
        $this->assertArrayHasKey('allocated', $bad->validate(), 'negative allocated still rejected');

        $bad2 = new TrackingItemDto(15, '0', '0', '-5', '0', '0');
        $this->assertArrayHasKey('disbursed', $bad2->validate(), 'negative disbursed still rejected');
    }

    /** @test */
    public function tracking_item_from_array_parses_negative_transfer(): void
    {
        $dto = TrackingItemDto::fromArray([
            'expense_item_id' => 15, 'allocated' => '100000', 'transfer' => '-10000',
        ]);
        $this->assertEmpty($dto->validate());
        $amounts = $dto->amounts();
        $this->assertSame('-10000.00', $amounts['transfer']);
    }
}
