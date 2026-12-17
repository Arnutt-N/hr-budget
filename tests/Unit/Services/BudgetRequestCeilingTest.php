<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Repositories\BudgetRequestRepository;
use App\Services\BudgetRequest\BudgetCeilingExceededException;
use App\Services\BudgetRequest\BudgetCeilingUnavailableException;
use App\Services\BudgetRequest\NestedCeilingLockException;
use App\Services\BudgetRequest\StaleRevisionException;
use App\Services\BudgetRequestService;

final class BudgetRequestCeilingTest extends BudgetRequestServiceTestCase
{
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

    private function setAmount(BudgetRequestService $service, int $id, string $amount, int $revision = 1): void
    {
        $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(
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

        $this->setAmount($service, $id, '20000');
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

        $this->setAmount($service, $id, '35000');
        $this->assertSame('35000.00', $this->stored($id)['total_amount'], '40000 -> 35000 is still over 30000, but it is a decrease');
    }

    /** @test */
    public function update_that_keeps_the_total_is_allowed_while_the_request_is_over_the_ceiling(): void
    {
        [$service, $id] = $this->requestAlreadyOverItsCeiling();

        $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(requestTitle: 'Renamed', revision: 1));
        $this->setAmount($service, $id, '40000', 2);
        $this->assertSame(3, $this->stored($id)['revision'], 'a title-only edit and items rewritten to the same total both go through');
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
        $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(orgId: 3, revision: 1));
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

        $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(fiscalYear: 2571, revision: 1));
        $this->assertSame(2571, $this->stored($id)['fiscal_year'], 'no allocation for 2571 = no ceiling');
    }

    /** @test */
    public function update_without_an_allocation_for_the_org_has_no_ceiling(): void
    {
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');

        $this->setAmount($service, $id, '9000000');
        $this->assertSame('9000000.00', $this->stored($id)['total_amount'], 'no allocation row = no ceiling configured');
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

        $service->update(5, 'admin', $id, new UpdateBudgetRequestDto(requestTitle: 'Still editable', revision: 1));
        $this->assertSame(2, $this->stored($id)['revision'], 'an edit that adds no commitment never needs the ceiling');
    }

    /** @test */
    public function create_inside_an_outer_transaction_is_refused_before_it_takes_the_lock(): void
    {
        $this->seedCeiling('30000.00');
        Database::beginTransaction();

        try {
            (new BudgetRequestService())->create(5, new CreateBudgetRequestDto('Nested', 2569, 1, [
                new BudgetRequestItemDto('Item A', '1', '100'),
            ]));
            $this->fail('the ceiling lock cannot be the first statement of an outer transaction');
        } catch (NestedCeilingLockException) {
        }

        $this->assertTrue(Database::getInstance()->inTransaction(), 'the outer transaction stays with its owner');
        Database::rollback();
        $this->assertSame([], Database::query('SELECT id FROM budget_requests'));
    }

    /** @test */
    public function raising_update_inside_an_outer_transaction_is_refused_before_it_takes_the_lock(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');
        Database::beginTransaction();

        try {
            $this->setAmount($service, $id, '200');
            $this->fail('the ceiling lock cannot be the first statement of an outer transaction');
        } catch (NestedCeilingLockException) {
        }

        Database::rollback();
        $this->assertSame(['total_amount' => '100.00', 'revision' => 1, 'org_id' => 1, 'fiscal_year' => 2569, 'items' => '100.00'], $this->stored($id));
    }

    /** @test */
    public function move_whose_revision_is_ahead_of_its_read_is_stale_and_cannot_over_commit(): void
    {
        $this->seedCeiling('1000.00', 2);
        $service = new BudgetRequestService();
        $this->storeRequest($service, '900', 2);
        $id = $this->storeRequest($service, '10');

        // Read at revision 1 (total 10); the owner's other tab raises it to 500 before the write.
        $racing = $this->serviceThatRunsBetweenReadAndWrite(function () use ($service, $id): void {
            $this->setAmount($service, $id, '500');
        });

        try {
            $racing->update(5, 'admin', $id, new UpdateBudgetRequestDto(orgId: 2, revision: 2));
            $this->fail('a revision the read did not see must not move the request');
        } catch (StaleRevisionException) {
        }

        $this->assertSame('900.00', $this->bucketTotal(2), 'org 2 stays within its 1000 ceiling');
        $this->assertSame(['total_amount' => '500.00', 'revision' => 2, 'org_id' => 1, 'fiscal_year' => 2569, 'items' => '500.00'], $this->stored($id));
    }

    /** @test */
    public function edit_whose_revision_is_ahead_of_its_read_cannot_skip_the_ceiling(): void
    {
        $this->seedCeiling('1000.00');
        $service = new BudgetRequestService();
        $this->storeRequest($service, '900');
        $id = $this->storeRequest($service, '10');

        // The read sees total 10, so resending 10 looks like no growth. Before the write the
        // request drops to 1 and another request takes the room it left.
        $racing = $this->serviceThatRunsBetweenReadAndWrite(function () use ($service, $id): void {
            $this->setAmount($service, $id, '1');
            $this->storeRequest($service, '99');
        });

        try {
            $racing->update(5, 'admin', $id, new UpdateBudgetRequestDto(
                items: [new BudgetRequestItemDto('Item A', '1', '10')],
                revision: 2,
            ));
            $this->fail('a revision the read did not see must not rewrite the total');
        } catch (StaleRevisionException) {
        }

        $this->assertSame('1000.00', $this->bucketTotal(1), 'org 1 stays at its 1000 ceiling');
    }

    /** A service whose request read runs $between once, after the read and before the write. */
    private function serviceThatRunsBetweenReadAndWrite(\Closure $between): BudgetRequestService
    {
        return new BudgetRequestService(new class ($between) extends BudgetRequestRepository {
            public function __construct(private ?\Closure $between)
            {
            }

            public function findById(int $id): ?array
            {
                $row = parent::findById($id);
                $between = $this->between;
                $this->between = null;
                if ($between !== null) {
                    $between();
                }

                return $row;
            }
        });
    }

    private function bucketTotal(int $orgId): string
    {
        $row = Database::queryOne(
            'SELECT COALESCE(SUM(total_amount), 0) AS s FROM budget_requests WHERE fiscal_year = 2569 AND org_id = ?',
            [$orgId]
        );

        return number_format((float) ($row['s'] ?? 0), 2, '.', '');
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
    public function update_takes_the_ceiling_lock_before_it_reads_the_committed_total(): void
    {
        $this->seedCeiling('30000.00');
        $service = new BudgetRequestService();
        $id = $this->storeRequest($service, '100');
        SqlLogStatement::$log = [];
        Database::getInstance()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [SqlLogStatement::class, []]);

        $this->setAmount($service, $id, '200');

        $log = SqlLogStatement::$log;
        $lock = $this->firstIndexOf($log, 'SELECT id FROM budget_allocations');
        $committed = $this->firstIndexOf($log, 'SELECT COALESCE(SUM(total_amount)');
        $this->assertNotNull($lock, 'a raising edit must lock the allocation rows of the target organization');
        $this->assertNotNull($committed);
        $this->assertLessThan($committed, $lock);
    }
}
