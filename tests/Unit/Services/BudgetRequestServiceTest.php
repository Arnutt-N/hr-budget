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
    private bool $deleteWhereStatusResult = true;

    public function __construct(?array $findByIdReturn = []) {
        $this->findByIdReturn = $findByIdReturn;
    }

    public function setUpdateWhereStatusResult(bool $result): void {
        $this->updateWhereStatusResult = $result;
    }

    public function setDeleteWhereStatusResult(bool $result): void {
        $this->deleteWhereStatusResult = $result;
    }

    public function findById(int $id): ?array { $this->lastFindById = ['id' => $id]; return $this->findByIdReturn; }
    public function insert(array $data): int { $this->insertCalledWith = $data; return $this->insertResult ?? 1; }
    public function update(int $id, array $data): bool { $this->lastUpdateData = ['id' => $id, 'data' => $data]; return true; }
    public function updateWhereStatus(int $id, string $expectedStatus, array $data): bool {
        $this->lastUpdateData = ['id' => $id, 'expected_status' => $expectedStatus, 'data' => $data];
        return $this->updateWhereStatusResult;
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
            "CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER);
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
                id INTEGER PRIMARY KEY, request_title TEXT, request_status TEXT,
                current_level INTEGER, created_by INTEGER, org_id INTEGER,
                approved_at TEXT, rejected_at TEXT, rejected_reason TEXT
             );
             CREATE TABLE budget_request_approvals (
                id INTEGER PRIMARY KEY, budget_request_id INTEGER, action TEXT,
                level INTEGER, user_id INTEGER, note TEXT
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

        $this->assertTrue($service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated')));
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
        $reqRepo->setUpdateWhereStatusResult(false);

        $this->assertFalse($service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated')));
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
}
