<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Services\BudgetRequest\IdempotencyKeyConflictException;
use App\Services\BudgetRequest\RequestNotCreatedException;
use App\Services\BudgetRequestService;

final class BudgetRequestIdempotencyTest extends BudgetRequestServiceTestCase
{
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
        } catch (IdempotencyKeyConflictException) {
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
        $this->assertSame(1, $repo->insertAttempts, 'the answer comes from the collision, not an earlier lookup');
        $this->assertFalse(Database::getInstance()->inTransaction(), 'the failed transaction is rolled back');
        $this->assertSame([], $itemRepo->insertedItems, 'the loser writes no items');
        $this->assertSame([], $approvalRepo->logs, 'the loser logs no approval');
    }

    /** @test */
    public function create_that_loses_the_insert_race_with_other_content_is_a_conflict(): void
    {
        $repo = new RacedInsertRequestRepo($this->committedWinner($this->raceDto('Winner', 'k')));
        $service = new BudgetRequestService($repo, new StubItemRepo(), new StubApprovalRepo());

        $this->expectException(IdempotencyKeyConflictException::class);
        try {
            $service->create(5, $this->raceDto('Loser, other content', 'k'));
        } finally {
            $this->assertSame(1, $repo->insertAttempts);
            $this->assertFalse(Database::getInstance()->inTransaction());
        }
    }

    /** @test */
    public function create_fails_when_a_duplicate_key_has_no_winner_to_replay(): void
    {
        $repo = new RacedInsertRequestRepo(null);
        $service = new BudgetRequestService($repo, new StubItemRepo(), new StubApprovalRepo());

        $this->expectException(RequestNotCreatedException::class);
        try {
            $service->create(5, $this->raceDto('Same', 'k'));
        } finally {
            $this->assertFalse(Database::getInstance()->inTransaction());
        }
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
}
