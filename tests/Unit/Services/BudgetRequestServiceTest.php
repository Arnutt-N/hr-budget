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
use App\Core\BudgetCeilingExceededException;
use App\Core\BudgetCeilingUnavailableException;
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

class RacedInsertRequestRepo extends StubRequestRepo
{
    public int $lookups = 0;

    /** @param array{id:int,content_hash:?string}|null $winner */
    public function __construct(private readonly ?array $winner)
    {
        parent::__construct([]);
    }

    public function findByIdempotencyKey(int $userId, string $key): ?array
    {
        return $this->lookups++ === 0 ? null : $this->winner;
    }

    public function insert(array $data): int
    {
        $message = "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-k' for key 'budget_requests.uq_budget_requests_creator_idem'";
        $e = new \PDOException($message);
        $e->errorInfo = ['23000', 1062, "Duplicate entry '5-k' for key 'budget_requests.uq_budget_requests_creator_idem'"];
        throw $e;
    }
}

final class SqlLogStatement extends \PDOStatement
{
    /** @var list<string> */
    public static array $log = [];

    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        self::$log[] = $this->queryString;

        return parent::execute($params);
    }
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
                allocated_pba TEXT DEFAULT '0.00', allocated_received NUMERIC DEFAULT 0,
                transfer_in NUMERIC DEFAULT 0, transfer_out NUMERIC DEFAULT 0,
                net_budget TEXT DEFAULT '0.00', disbursed TEXT DEFAULT '0.00',
                po_commitment TEXT DEFAULT '0.00', remaining TEXT DEFAULT '0.00',
                status TEXT DEFAULT 'active', deleted_at TEXT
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

        $this->assertTrue($service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated', revision: 1)));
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
            $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated', revision: 1));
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
            revision: 1,
        )));

        $threw = false;
        try {
            $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(
                requestTitle: 'Stale tab',
                items: [new BudgetRequestItemDto('Item B', '9', '999')],
                revision: 1,
            ));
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
    public function findById_returns_revision_and_it_advances_once_per_update(): void
    {
        $service = new BudgetRequestService();
        $id = $service->create(5, new CreateBudgetRequestDto('Rev', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]));
        $this->assertNotNull($id);

        $created = $service->findById(5, 'staff', $id);
        $this->assertArrayHasKey('revision', $created, 'GET payload must carry the optimistic-lock revision');
        $this->assertSame(1, (int) $created['revision']);

        $this->assertTrue($service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'Saved', revision: 1)));

        $saved = $service->findById(5, 'staff', $id);
        $this->assertSame(2, (int) $saved['revision'], 'one accepted update bumps revision by exactly one');
    }

    /** @test */
    public function update_with_nothing_to_change_does_not_bump_revision(): void
    {
        $service = new BudgetRequestService();
        $id = $service->create(5, new CreateBudgetRequestDto('Noop', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]));
        $this->assertNotNull($id);

        $this->assertTrue($service->update(5, 'staff', $id, new UpdateBudgetRequestDto(revision: 1)));

        $this->assertSame(1, (int) $service->findById(5, 'staff', $id)['revision']);
    }

    /** @test */
    public function update_with_nothing_to_change_and_a_stale_revision_is_a_conflict(): void
    {
        $service = new BudgetRequestService();
        $id = $service->create(5, new CreateBudgetRequestDto('Noop', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]));
        $this->assertNotNull($id);
        $this->assertTrue($service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'Saved', revision: 1)));

        $this->expectException(ConflictException::class);
        $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(revision: 1));
    }

    /** @test */
    public function update_without_a_revision_writes_nothing(): void
    {
        $service = new BudgetRequestService();
        $id = $service->create(5, new CreateBudgetRequestDto('NoRev', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ]));
        $this->assertNotNull($id);

        try {
            $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'x'));
            $this->fail('a DTO that skipped validate() must not reach the write');
        } catch (\LogicException) {
        }
        $this->assertSame('NoRev', $service->findById(5, 'staff', $id)['request_title']);
    }

    /** @test */
    public function create_with_same_idempotency_key_and_content_returns_same_id(): void
    {
        [$service] = $this->makeService();
        $mk = fn (?string $key = null): CreateBudgetRequestDto => new CreateBudgetRequestDto('Same', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ], $key);

        $first = $service->create(5, $mk('tab-1-key'));
        $second = $service->create(5, $mk('tab-1-key'));
        $this->assertNotNull($first);
        $this->assertSame($first, $second, 'resubmit with same key + same content returns the original ID');
    }

    /** @test */
    public function create_with_same_key_but_different_content_throws_conflict(): void
    {
        [$service] = $this->makeService();
        $service->create(5, new CreateBudgetRequestDto('A', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ], 'tab-1-key'));

        $threw = false;
        try {
            $service->create(5, new CreateBudgetRequestDto('B', 2569, 1, [
                new BudgetRequestItemDto('Item A', '1', '100'),
            ], 'tab-1-key'));
        } catch (ConflictException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'same key with different content hash must be a 409');
    }

    /** @test */
    public function create_idempotency_key_is_scoped_per_user(): void
    {
        [$service, $reqRepo] = $this->makeService();
        $mk = fn (?string $key = null): CreateBudgetRequestDto => new CreateBudgetRequestDto('A', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ], $key);
        $a = $service->create(5, $mk('shared-key'), 'admin');
        $b = $service->create(3, $mk('shared-key'), 'admin');
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertArrayHasKey('5:shared-key', $reqRepo->idempotencyRows);
        $this->assertArrayHasKey('3:shared-key', $reqRepo->idempotencyRows, 'different users may reuse the same key string independently');
    }

    /** @return array{id:int,content_hash:?string} */
    private function committedWinner(CreateBudgetRequestDto $dto, int $id = 41): array
    {
        [$service, $repo] = $this->makeService();
        $repo->insertResult = $id;
        $service->create(5, $dto);

        return $repo->idempotencyRows['5:k'];
    }

    private function raceDto(string $title, ?string $key = null): CreateBudgetRequestDto
    {
        return new CreateBudgetRequestDto($title, 2569, 1, [new BudgetRequestItemDto('Item A', '1', '100')], $key);
    }

    /** @test */
    public function create_that_loses_the_idempotency_insert_race_returns_the_winners_id(): void
    {
        $repo = new RacedInsertRequestRepo($this->committedWinner($this->raceDto('Same', 'k')));
        $itemRepo = new StubItemRepo();
        $approvalRepo = new StubApprovalRepo();
        $service = new BudgetRequestService($repo, $itemRepo, $approvalRepo);

        $id = $service->create(5, $this->raceDto('Same', 'k'));

        $this->assertSame(41, $id, 'same key + same content: the loser answers with the winner request ID');
        $this->assertFalse(Database::getInstance()->inTransaction(), 'the failed transaction is rolled back');
        $this->assertSame([], $itemRepo->insertedItems, 'the loser writes no items');
        $this->assertSame([], $approvalRepo->logs, 'the loser logs no approval');
    }

    /** @test */
    public function create_that_loses_the_insert_race_with_other_content_is_a_conflict(): void
    {
        $repo = new RacedInsertRequestRepo($this->committedWinner($this->raceDto('Winner', 'k')));
        $service = new BudgetRequestService($repo, new StubItemRepo(), new StubApprovalRepo());

        $this->expectException(ConflictException::class);
        try {
            $service->create(5, $this->raceDto('Loser, other content', 'k'));
        } finally {
            $this->assertFalse(Database::getInstance()->inTransaction());
        }
    }

    /** @test */
    public function create_still_returns_null_when_a_duplicate_key_has_no_winner_to_replay(): void
    {
        $repo = new RacedInsertRequestRepo(null);
        $service = new BudgetRequestService($repo, new StubItemRepo(), new StubApprovalRepo());

        $this->assertNull($service->create(5, $this->raceDto('Same', 'k')));
        $this->assertFalse(Database::getInstance()->inTransaction());
    }

    /** @test */
    public function update_conflict_inside_an_outer_transaction_leaves_that_transaction_alive(): void
    {
        [$service, $reqRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft']);
        $reqRepo->setUpdateWhereRevisionResult(false);

        Database::beginTransaction();
        Database::insert('activity_logs', ['user_id' => 5, 'action' => 'outer.marker', 'details' => '{}']);
        try {
            $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Stale', revision: 1));
            $this->fail('expected ConflictException');
        } catch (ConflictException) {
        }

        $this->assertTrue(Database::getInstance()->inTransaction(), 'a lost revision must only unwind its own savepoint');
        Database::commit();
        $this->assertCount(1, Database::query("SELECT id FROM activity_logs WHERE action = 'outer.marker'"));
    }

    private function seedCeiling(string $amount, int $orgId = 1, int $fiscalYear = 2569): void
    {
        Database::insert('budget_allocations', [
            'fiscal_year' => $fiscalYear, 'organization_id' => $orgId,
            'allocated_pba' => $amount, 'allocated_received' => $amount,
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => $amount,
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => $amount,
            'status' => 'active',
        ]);
    }

    /** @test */
    public function two_concurrent_requests_against_one_ceiling_only_one_passes(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $mk = fn (?string $key = null): CreateBudgetRequestDto => new CreateBudgetRequestDto('Big', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '20000'),
        ], $key);

        $first = $service->create(5, $mk());
        $this->assertNotNull($first, 'first 20k against a 30k ceiling passes');

        $this->expectException(BudgetCeilingExceededException::class);
        try {
            $service->create(5, $mk());
        } finally {
            $this->assertCount(1, Database::query('SELECT id FROM budget_requests'), 'second 20k (20k+20k > 30k) writes nothing');
            $this->assertFalse(Database::getInstance()->inTransaction());
        }
    }

    /** @test */
    public function create_fails_closed_when_the_ceiling_cannot_be_read(): void
    {
        Database::getInstance()->exec('DROP TABLE budget_allocations');
        $service = new BudgetRequestService();

        $this->expectException(BudgetCeilingUnavailableException::class);
        try {
            $service->create(5, new CreateBudgetRequestDto('Blind', 2569, 1, [
                new BudgetRequestItemDto('Item A', '1', '20000'),
            ]));
        } finally {
            $this->assertCount(0, Database::query('SELECT id FROM budget_requests'), 'an unreadable ceiling must not let the write through');
            $this->assertFalse(Database::getInstance()->inTransaction());
        }
    }

    /** @test */
    public function create_fails_closed_when_the_commitments_cannot_be_read(): void
    {
        $this->seedCeiling('30000.00');
        Database::getInstance()->exec('DROP TABLE budget_requests');
        $service = new BudgetRequestService(new StubRequestRepo(), new StubItemRepo(), new StubApprovalRepo());

        $this->expectException(BudgetCeilingUnavailableException::class);
        $service->create(5, new CreateBudgetRequestDto('Blind', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '20000'),
        ]));
    }

    /** @test */
    public function create_without_an_allocation_for_the_org_still_has_no_ceiling(): void
    {
        $service = new BudgetRequestService();

        $this->assertNotNull($service->create(5, new CreateBudgetRequestDto('Free', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '20000'),
        ])), 'no allocation row = no ceiling configured: the legacy path stays open');
    }

    private function storeRequest(BudgetRequestService $service, string $amount, int $orgId = 1, int $fiscalYear = 2569): int
    {
        $id = $service->create(5, new CreateBudgetRequestDto('Stored', $fiscalYear, $orgId, [
            new BudgetRequestItemDto('Item A', '1', $amount),
        ]), 'admin');
        $this->assertNotNull($id);

        return $id;
    }

    private function setAmount(BudgetRequestService $service, int $id, string $amount, int $revision = 1): bool
    {
        return $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(
            items: [new BudgetRequestItemDto('Item A', '1', $amount)],
            revision: $revision,
        ));
    }

    /** @return array{total_amount: string, revision: int, org_id: ?int, fiscal_year: int, items: string} */
    private function stored(int $id): array
    {
        $row = Database::queryOne('SELECT total_amount, revision, org_id, fiscal_year FROM budget_requests WHERE id = ?', [$id]);
        $this->assertNotNull($row);
        $items = Database::queryOne('SELECT COALESCE(SUM(amount), 0) AS s FROM budget_request_items WHERE budget_request_id = ?', [$id]);

        return [
            'total_amount' => (string) $row['total_amount'],
            'revision' => (int) $row['revision'],
            'org_id' => $row['org_id'] === null ? null : (int) $row['org_id'],
            'fiscal_year' => (int) $row['fiscal_year'],
            'items' => number_format((float) ($items['s'] ?? 0), 2, '.', ''),
        ];
    }

    /** @test */
    public function update_that_raises_the_total_past_the_ceiling_is_refused_and_writes_nothing(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $this->storeRequest($service, '10000');
        $id = $this->storeRequest($service, '10000');

        try {
            $this->setAmount($service, $id, '25000');
            $this->fail('10000 + 25000 against a 30000 ceiling must be refused');
        } catch (BudgetCeilingExceededException) {
        }

        $this->assertSame(['total_amount' => '10000.00', 'revision' => 1, 'org_id' => 1, 'fiscal_year' => 2569, 'items' => '10000.00'], $this->stored($id));
        $this->assertSame([], Database::query("SELECT id FROM budget_request_approvals WHERE action = 'modified'"), 'a refused edit leaves no audit row');
        $this->assertFalse(Database::getInstance()->inTransaction());
    }

    /** @test */
    public function update_that_raises_the_total_exactly_to_the_ceiling_is_allowed(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $this->storeRequest($service, '10000');
        $id = $this->storeRequest($service, '10000');

        $this->assertTrue($this->setAmount($service, $id, '20000'));
        $this->assertSame('20000.00', $this->stored($id)['total_amount']);
        $this->assertSame(2, $this->stored($id)['revision']);

        $this->expectException(BudgetCeilingExceededException::class);
        $this->setAmount($service, $id, '20000.01', 2);
    }

    /** @return array{0: BudgetRequestService, 1: int} */
    private function requestAlreadyOverItsCeiling(): array
    {
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '40000');
        $this->seedCeiling('30000.00');

        return [$service, $id];
    }

    /** @test */
    public function update_that_lowers_the_total_is_allowed_while_the_request_is_still_over_the_ceiling(): void
    {
        [$service, $id] = $this->requestAlreadyOverItsCeiling();

        $this->assertTrue($this->setAmount($service, $id, '35000'), '40000 -> 35000 is still over 30000, but it is a decrease');
        $this->assertSame('35000.00', $this->stored($id)['total_amount']);
    }

    /** @test */
    public function update_that_keeps_the_total_is_allowed_while_the_request_is_over_the_ceiling(): void
    {
        [$service, $id] = $this->requestAlreadyOverItsCeiling();

        $this->assertTrue($service->update(5, 'admin', $id, new UpdateBudgetRequestDto(requestTitle: 'Renamed', revision: 1)), 'title only');
        $this->assertTrue($this->setAmount($service, $id, '40000', 2), 'items rewritten to the same total');
        $this->assertSame(3, $this->stored($id)['revision']);
    }

    /** @test */
    public function update_that_raises_the_total_is_refused_while_the_request_is_over_the_ceiling(): void
    {
        [$service, $id] = $this->requestAlreadyOverItsCeiling();

        $this->expectException(BudgetCeilingExceededException::class);
        $this->setAmount($service, $id, '40000.01');
    }

    /** @param array<string,string> $amounts */
    private function seedAllocationRow(array $amounts): void
    {
        Database::insert('budget_allocations', array_merge([
            'fiscal_year' => 2569, 'organization_id' => 1,
            'allocated_pba' => '0.00', 'allocated_received' => '0.00',
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => '0.00',
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => '0.00',
            'status' => 'active',
        ], $amounts));
    }

    /** @test */
    public function create_ignores_an_allocation_row_that_has_received_nothing_yet(): void
    {
        $this->seedAllocationRow(['allocated_pba' => '1000000.00']);

        $this->assertNotNull((new BudgetRequestService())->create(5, new CreateBudgetRequestDto('PBA only', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '3751.50'),
        ])), 'a row with no received or transferred amount is not a ceiling of 0');
    }

    /** @test */
    public function create_is_refused_when_transfers_net_the_received_amount_to_zero(): void
    {
        $this->seedAllocationRow(['allocated_received' => '100.00', 'transfer_out' => '100.00']);

        $this->expectException(BudgetCeilingExceededException::class);
        (new BudgetRequestService())->create(5, new CreateBudgetRequestDto('Transferred out', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '0.01'),
        ]));
    }

    /** @test */
    public function create_of_a_zero_total_is_allowed_while_the_bucket_is_over_the_ceiling(): void
    {
        [$service] = $this->requestAlreadyOverItsCeiling();

        $id = $service->create(5, new CreateBudgetRequestDto('To be priced', 2569, 1, [
            new BudgetRequestItemDto('Item A', '0', '0'),
        ]), 'admin');

        $this->assertNotNull($id, 'a 0.00 draft adds no commitment, so the ceiling cannot refuse it');
        $this->assertSame('0.00', $this->stored($id)['total_amount']);
    }

    /** @test */
    public function update_moving_a_request_into_another_org_counts_it_against_that_orgs_ceiling(): void
    {
        $this->seedCeiling('30000.00', 2);
        $service = new BudgetRequestService();
        $this->storeRequest($service, '25000', 2);
        $id = $this->storeRequest($service, '10000');

        try {
            $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(orgId: 2, revision: 1));
            $this->fail('10000 into an org holding 25000 of 30000 must be refused');
        } catch (BudgetCeilingExceededException) {
        }
        $this->assertSame(1, $this->stored($id)['org_id']);
        $this->assertSame(1, $this->stored($id)['revision']);

        $this->seedCeiling('50000.00', 3);
        $this->assertTrue($service->update(5, 'admin', $id, new UpdateBudgetRequestDto(orgId: 3, revision: 1)));
        $this->assertSame(3, $this->stored($id)['org_id']);
    }

    /** @test */
    public function update_moving_a_request_into_another_fiscal_year_counts_it_against_that_years_ceiling(): void
    {
        $this->seedCeiling('5000.00', 1, 2570);
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '10000');

        try {
            $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(fiscalYear: 2570, revision: 1));
            $this->fail('10000 into a 5000 ceiling must be refused');
        } catch (BudgetCeilingExceededException) {
        }
        $this->assertSame(2569, $this->stored($id)['fiscal_year']);

        $this->assertTrue($service->update(5, 'admin', $id, new UpdateBudgetRequestDto(fiscalYear: 2571, revision: 1)), 'no allocation for 2571 = no ceiling');
    }

    /** @test */
    public function update_without_an_allocation_for_the_org_has_no_ceiling(): void
    {
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');

        $this->assertTrue($this->setAmount($service, $id, '9000000'), 'no allocation row = no ceiling configured');
    }

    /** @test */
    public function update_fails_closed_when_the_ceiling_cannot_be_read(): void
    {
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');
        Database::getInstance()->exec('DROP TABLE budget_allocations');

        try {
            $this->setAmount($service, $id, '9000000');
            $this->fail('an unreadable ceiling must stop a raising edit');
        } catch (BudgetCeilingUnavailableException) {
        }
        $this->assertSame('100.00', $this->stored($id)['total_amount']);
        $this->assertFalse(Database::getInstance()->inTransaction());

        $this->assertTrue($service->update(5, 'admin', $id, new UpdateBudgetRequestDto(requestTitle: 'Still editable', revision: 1)), 'an edit that adds no commitment never needs the ceiling');
    }

    /** @test */
    public function create_replay_of_a_request_that_fills_the_ceiling_returns_the_original_id(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $mk = fn (?string $key = null): CreateBudgetRequestDto => new CreateBudgetRequestDto('Fills it', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '30000'),
        ], $key);

        $first = $service->create(5, $mk('fill-1'));

        $this->assertNotNull($first);
        $this->assertSame($first, $service->create(5, $mk('fill-1')), 'the replay is not a new commitment, so the full ceiling must not refuse it');
    }

    /** @param list<string> $log */
    private function firstIndexOf(array $log, string $prefix): ?int
    {
        foreach ($log as $i => $sql) {
            if (str_starts_with(ltrim($sql), $prefix)) {
                return $i;
            }
        }

        return null;
    }

    /** @test */
    public function create_takes_the_ceiling_lock_before_its_first_read_of_the_transaction(): void
    {
        $this->seedCeiling('30000.00');
        SqlLogStatement::$log = [];
        Database::getInstance()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [SqlLogStatement::class, []]);

        (new BudgetRequestService())->create(5, new CreateBudgetRequestDto('Ordered', 2569, 1, [
            new BudgetRequestItemDto('Item A', '1', '100'),
        ], 'order-1'));

        $log = SqlLogStatement::$log;
        $lock = $this->firstIndexOf($log, 'SELECT id FROM budget_allocations');
        $lookups = array_keys(array_filter($log, static fn (string $sql): bool => str_contains($sql, 'SELECT id, content_hash FROM budget_requests')));
        $committed = $this->firstIndexOf($log, 'SELECT COALESCE(SUM(total_amount)');
        $this->assertNotNull($lock, 'create() must lock the allocation rows of the organization it checks');
        $this->assertNotNull($committed);
        $this->assertCount(2, $lookups, 'one replay lookup before the transaction, one after the lock');
        $this->assertLessThan($lock, $lookups[0]);
        $this->assertLessThan($lookups[1], $lock, 'the in-transaction lookup is a plain SELECT: the lock must come before it');
        $this->assertLessThan($committed, $lock);
    }

    /** @test */
    public function create_replays_a_stored_key_while_the_ceiling_cannot_be_read(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $dto = new CreateBudgetRequestDto('Replay', 2569, 1, [new BudgetRequestItemDto('Item A', '1', '100')], 'replay-1');
        $id = $service->create(5, $dto);
        $this->assertNotNull($id);
        Database::getInstance()->exec('DROP TABLE budget_allocations');

        $this->assertSame($id, $service->create(5, $dto), 'a replay writes nothing, so it must not need the ceiling');
    }

    /** @test */
    public function update_takes_the_ceiling_lock_before_it_reads_the_committed_total(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');
        SqlLogStatement::$log = [];
        Database::getInstance()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [SqlLogStatement::class, []]);

        $this->assertTrue($this->setAmount($service, $id, '200'));

        $log = SqlLogStatement::$log;
        $lock = $this->firstIndexOf($log, 'SELECT id FROM budget_allocations');
        $committed = $this->firstIndexOf($log, 'SELECT COALESCE(SUM(total_amount)');
        $this->assertNotNull($lock, 'a raising edit must lock the allocation rows of the target organization');
        $this->assertNotNull($committed);
        $this->assertLessThan($committed, $lock);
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
