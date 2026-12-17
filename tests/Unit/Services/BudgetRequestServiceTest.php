<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\ApprovalActionDto;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\TrackingItemDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Services\BudgetRequest\RequestNotUpdatedException;
use App\Services\BudgetRequest\StaleRevisionException;
use App\Services\BudgetRequestService;

final class BudgetRequestServiceTest extends BudgetRequestServiceTestCase
{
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

    /** @test */
    public function update_fails_for_approved_request(): void
    {
        [$service] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'approved']);

        $this->expectException(RequestNotUpdatedException::class);
        $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'New'));
    }

    /** @test */
    public function update_succeeds_for_draft(): void
    {
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft', 'revision' => 1]);

        $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated', revision: 1));
        $this->assertSame('Updated', $reqRepo->lastUpdateData['data']['request_title']);
        $this->assertSame('modified', $approvalRepo->logs[0]['action']);
    }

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
        [$service, $reqRepo, , $approvalRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft', 'revision' => 1]);
        $reqRepo->setUpdateWhereRevisionResult(false);

        $threw = false;
        try {
            $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Updated', revision: 1));
        } catch (StaleRevisionException) {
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

        try { $service->create(5, $dto); $this->fail('expected WriteDeniedException'); } catch (\App\Services\BudgetRequest\WriteDeniedException $e) { $this->assertTrue(true); }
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

        $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(
            requestTitle: 'First save',
            items: [new BudgetRequestItemDto('Item A', '1', '100')],
            revision: 1,
        ));

        $threw = false;
        try {
            $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(
                requestTitle: 'Stale tab',
                items: [new BudgetRequestItemDto('Item B', '9', '999')],
                revision: 1,
            ));
        } catch (StaleRevisionException) {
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

        $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'Saved', revision: 1));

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

        $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(revision: 1));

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
        $service->update(5, 'staff', $id, new UpdateBudgetRequestDto(requestTitle: 'Saved', revision: 1));

        $this->expectException(StaleRevisionException::class);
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
    public function update_conflict_inside_an_outer_transaction_leaves_that_transaction_alive(): void
    {
        [$service, $reqRepo] = $this->makeService(['id' => 1, 'created_by' => 5, 'request_status' => 'draft', 'revision' => 1]);
        $reqRepo->setUpdateWhereRevisionResult(false);

        Database::beginTransaction();
        Database::insert('activity_logs', ['user_id' => 5, 'action' => 'outer.marker', 'details' => '{}']);
        try {
            $service->update(5, 'staff', 1, new UpdateBudgetRequestDto(requestTitle: 'Stale', revision: 1));
            $this->fail('expected StaleRevisionException');
        } catch (StaleRevisionException) {
        }

        $this->assertTrue(Database::getInstance()->inTransaction(), 'a lost revision must only unwind its own savepoint');
        Database::commit();
        $this->assertCount(1, Database::query("SELECT id FROM activity_logs WHERE action = 'outer.marker'"));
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
