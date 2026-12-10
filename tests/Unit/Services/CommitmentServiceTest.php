<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\UpsertCommitmentDto;
use App\Services\CommitmentService;

/**
 * Commitment service on the in-memory SQLite harness: schedule sync in one
 * transaction, soft delete, summary grouping and org-scope enforcement.
 */
final class CommitmentServiceTest extends RbacSqliteTestCase
{
    use BudgetDocumentFixture;

    private int $orgA;
    private int $orgB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBudgetDocumentSchema($this->pdo);
        $this->orgA = $this->makeOrg(null, 0);
        $this->orgB = $this->makeOrg(null, 0);
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS provinces (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS districts (id INTEGER PRIMARY KEY)');
        // id 10 exists in both provinces and districts.
        $this->pdo->exec('INSERT OR IGNORE INTO provinces (id) VALUES (10)');
        $this->pdo->exec('INSERT OR IGNORE INTO districts (id) VALUES (10)');
    }

    private function service(): CommitmentService
    {
        return new CommitmentService();
    }

    /** @param list<array{schedule_fiscal_year:int,schedule_type:string,amount:string}> $schedules */
    private function dto(int $organizationId, array $overrides = [], array $schedules = []): UpsertCommitmentDto
    {
        return new UpsertCommitmentDto(
            fiscalYear: $overrides['fiscalYear'] ?? 2568,
            organizationId: $organizationId,
            itemName: $overrides['itemName'] ?? 'รายการผูกพันทดสอบ',
            commitmentStatus: $overrides['commitmentStatus'] ?? 'ongoing',
            budgetSource: $overrides['budgetSource'] ?? 'budgetary',
            totalCeiling: $overrides['totalCeiling'] ?? '1000',
            provinceId: $overrides['provinceId'] ?? null,
            schedules: $schedules,
        );
    }

    public function testCreateWritesTheCommitmentAndItsSchedules(): void
    {
        $result = $this->service()->create($this->editorFor($this->orgA), $this->dto($this->orgA, [], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '400'],
            ['schedule_fiscal_year' => 2569, 'schedule_type' => 'future_committed', 'amount' => '600'],
        ]));

        self::assertTrue($result['ok']);
        $schedules = Database::query(
            'SELECT * FROM multi_year_commitment_schedules WHERE commitment_id = ? ORDER BY schedule_fiscal_year',
            [$result['id']]
        );
        self::assertCount(2, $schedules);
        self::assertSame(400.0, (float) $schedules[0]['amount']);
    }

    public function testCreateDeniesAnOrganizationOutsideTheEditReach(): void
    {
        $result = $this->service()->create($this->editorFor($this->orgA), $this->dto($this->orgB));

        self::assertFalse($result['ok']);
        self::assertSame('forbidden', $result['error']);
        self::assertSame(0, (int) Database::queryOne('SELECT COUNT(*) AS n FROM multi_year_commitments')['n']);
    }

    public function testUpdateReplacesTheScheduleRows(): void
    {
        $user = $this->editorFor($this->orgA);
        $created = $this->service()->create($user, $this->dto($this->orgA, [], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '400'],
            ['schedule_fiscal_year' => 2569, 'schedule_type' => 'future_committed', 'amount' => '600'],
        ]));
        $id = (int) $created['id'];

        $result = $this->service()->update($user, $id, $this->dto($this->orgA, [], [
            ['schedule_fiscal_year' => 2570, 'schedule_type' => 'future_committed', 'amount' => '500'],
        ]));

        self::assertTrue($result['ok']);
        $schedules = Database::query(
            'SELECT schedule_fiscal_year FROM multi_year_commitment_schedules WHERE commitment_id = ? ORDER BY schedule_fiscal_year',
            [$id]
        );
        self::assertSame([2570], array_map(static fn (array $row): int => (int) $row['schedule_fiscal_year'], $schedules));
    }

    public function testUpdateAndDeleteRecheckTheRowsOrganization(): void
    {
        $foreignId = $this->insertCommitment(['organization_id' => $this->orgB]);
        $user = $this->editorFor($this->orgA);

        self::assertSame('forbidden', $this->service()->update($user, $foreignId, $this->dto($this->orgB))['error']);
        self::assertSame('forbidden', $this->service()->delete($user, $foreignId)['error']);
        self::assertNotNull(Database::queryOne('SELECT id FROM multi_year_commitments WHERE id = ?', [$foreignId]));
    }

    public function testSoftDeleteHidesTheCommitmentFromListAndSummary(): void
    {
        $user = $this->editorFor($this->orgA);
        $created = $this->service()->create($user, $this->dto($this->orgA, [], [
            ['schedule_fiscal_year' => 2568, 'schedule_type' => 'current_fy', 'amount' => '100'],
        ]));

        self::assertTrue($this->service()->delete($user, (int) $created['id'])['ok']);
        self::assertSame([], $this->service()->list($user, 2568));
        self::assertSame([], $this->service()->summary($user, 2568)['rows']);
        $row = Database::queryOne('SELECT deleted_at FROM multi_year_commitments WHERE id = ?', [$created['id']]);
        self::assertNotNull($row['deleted_at']);
    }

    public function testListFiltersByStatusSourceAndProvince(): void
    {
        $this->insertCommitment(['organization_id' => $this->orgA, 'commitment_status' => 'waitlist', 'budget_source' => 'non_budgetary', 'province_id' => 10]);
        $this->insertCommitment(['organization_id' => $this->orgA, 'commitment_status' => 'ongoing', 'budget_source' => 'budgetary', 'province_id' => 20]);

        $service = $this->service();
        $admin = $this->makeAdmin();
        self::assertCount(1, $service->list($admin, 2568, null, 'waitlist'));
        self::assertCount(1, $service->list($admin, 2568, null, null, 'non_budgetary'));
        self::assertCount(1, $service->list($admin, 2568, null, null, null, 20));
    }

    public function testSummaryGroupsByScheduleYearAndType(): void
    {
        $this->insertSchedule($this->insertCommitment(['organization_id' => $this->orgA]), 2568, 'current_fy', 100);
        $c2 = $this->insertCommitment(['organization_id' => $this->orgA]);
        $this->insertSchedule($c2, 2569, 'future_committed', 200);
        $this->insertSchedule($c2, 2570, 'future_committed', 50);

        $rows = $this->service()->summary($this->makeAdmin(), 2568)['rows'];

        self::assertCount(3, $rows);
        self::assertSame(2569, (int) $rows[1]['schedule_fiscal_year']);
        self::assertSame('future_committed', $rows[1]['schedule_type']);
        self::assertSame(200.0, (float) $rows[1]['total_amount']);
        self::assertSame(1, (int) $rows[1]['commitment_count']);
    }

    public function testCreateRejectsUnknownReferencesWith422Code(): void
    {
        $dto = new UpsertCommitmentDto(
            fiscalYear: 2568,
            organizationId: $this->orgA,
            planId: 9999,
            itemName: 'รายการผูกพันทดสอบ',
        );

        $result = $this->service()->create($this->editorFor($this->orgA), $dto);

        self::assertFalse($result['ok']);
        self::assertSame('reference_not_found', $result['error']);
        self::assertSame(0, (int) Database::queryOne('SELECT COUNT(*) AS n FROM multi_year_commitments')['n']);
    }

    public function testCreateAndUpdateRejectUnknownProvinceAndDistrict(): void
    {
        $user = $this->editorFor($this->orgA);

        $badProvince = new UpsertCommitmentDto(
            fiscalYear: 2568,
            organizationId: $this->orgA,
            itemName: 'รายการผูกพันทดสอบ',
            provinceId: 9999,
        );
        $result = $this->service()->create($user, $badProvince);
        self::assertFalse($result['ok']);
        self::assertSame('reference_not_found', $result['error']);

        $badDistrict = new UpsertCommitmentDto(
            fiscalYear: 2568,
            organizationId: $this->orgA,
            itemName: 'รายการผูกพันทดสอบ',
            districtId: 9999,
        );
        $result = $this->service()->create($user, $badDistrict);
        self::assertFalse($result['ok']);
        self::assertSame('reference_not_found', $result['error']);
        self::assertSame(0, (int) Database::queryOne('SELECT COUNT(*) AS n FROM multi_year_commitments')['n']);

        $good = new UpsertCommitmentDto(
            fiscalYear: 2568,
            organizationId: $this->orgA,
            itemName: 'รายการผูกพันทดสอบ',
            provinceId: 10,
            districtId: 10,
        );
        $created = $this->service()->create($user, $good);
        self::assertTrue($created['ok']);

        $result = $this->service()->update($user, (int) $created['id'], $badDistrict);
        self::assertFalse($result['ok']);
        self::assertSame('reference_not_found', $result['error']);
    }

    public function testShowIsScopedToTheCallersOrganizations(): void
    {
        $foreignId = $this->insertCommitment(['organization_id' => $this->orgB]);
        $ownId = $this->insertCommitment(['organization_id' => $this->orgA]);
        $user = $this->viewerFor($this->orgA);

        self::assertNull($this->service()->show($user, $foreignId));
        self::assertSame([], $this->service()->show($user, $ownId)['schedules']);
        self::assertNull($this->service()->list($user, 2568, $this->orgB));
    }
}
