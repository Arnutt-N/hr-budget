<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateQuarterlyPlanDto;
use App\Services\QuarterlyPlanService;

/**
 * Quarterly plan service on the in-memory SQLite harness: total computation,
 * org-scoped reads, BOLA on writes and the plan-vs-actual quarterly merge.
 */
final class QuarterlyPlanServiceTest extends RbacSqliteTestCase
{
    use BudgetDocumentFixture;
    use BudgetSnapshotFixture;

    private int $orgA;
    private int $orgB;
    private int $planId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBudgetDocumentSchema($this->pdo);
        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec('CREATE TABLE budget_trackings (
            id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, organization_id INTEGER,
            record_month INTEGER, disbursed REAL DEFAULT 0, allocated REAL DEFAULT 0, transfer REAL DEFAULT 0
        )');
        $this->orgA = $this->makeOrg(null, 0);
        $this->orgB = $this->makeOrg(null, 0);
        $this->planId = $this->makePlan(['fiscal_year' => 2568]);
    }

    private function service(): QuarterlyPlanService
    {
        return new QuarterlyPlanService();
    }

    private function dto(int $organizationId, array $overrides = []): CreateQuarterlyPlanDto
    {
        return new CreateQuarterlyPlanDto(
            fiscalYear: $overrides['fiscalYear'] ?? 2568,
            organizationId: $organizationId,
            planId: $overrides['planId'] ?? $this->planId,
            q1Amount: $overrides['q1Amount'] ?? '100',
            q2Amount: $overrides['q2Amount'] ?? '100',
            q3Amount: $overrides['q3Amount'] ?? '100',
            q4Amount: $overrides['q4Amount'] ?? '100',
            totalAmount: $overrides['totalAmount'] ?? null,
        );
    }

    public function testCreateStoresTheComputedTotal(): void
    {
        $result = $this->service()->create($this->editorFor($this->orgA), $this->dto($this->orgA));

        self::assertTrue($result['ok']);
        $row = Database::queryOne('SELECT * FROM budget_quarterly_plans WHERE id = ?', [$result['id']]);
        self::assertNotNull($row);
        self::assertSame(400.0, (float) $row['total_amount']);
        self::assertSame($this->orgA, (int) $row['organization_id']);
    }

    public function testCreateDeniesAnOrganizationOutsideTheEditReach(): void
    {
        $result = $this->service()->create($this->editorFor($this->orgA), $this->dto($this->orgB));

        self::assertFalse($result['ok']);
        self::assertSame('forbidden', $result['error']);
        self::assertSame(0, (int) Database::queryOne('SELECT COUNT(*) AS n FROM budget_quarterly_plans')['n']);
    }

    public function testCreateRejectsAnUnknownOrganization(): void
    {
        $result = $this->service()->create($this->makeAdmin(), $this->dto(9999));

        self::assertFalse($result['ok']);
        self::assertSame('organization_not_found', $result['error']);
    }

    public function testListIsScopedToTheCallersOrganizations(): void
    {
        $this->insertQuarterlyPlan(['organization_id' => $this->orgA, 'plan_id' => $this->planId, 'q1_amount' => 10, 'total_amount' => 10]);
        $this->insertQuarterlyPlan(['organization_id' => $this->orgB, 'plan_id' => $this->planId, 'q1_amount' => 20, 'total_amount' => 20]);

        $rows = $this->service()->list($this->viewerFor($this->orgA), 2568);

        self::assertCount(1, $rows);
        self::assertSame($this->orgA, (int) $rows[0]['organization_id']);
    }

    public function testListDeniesAnExplicitForeignOrganization(): void
    {
        self::assertNull($this->service()->list($this->viewerFor($this->orgA), 2568, $this->orgB));
    }

    public function testUpdateAndDeleteRecheckTheRowsOrganization(): void
    {
        $foreignId = $this->insertQuarterlyPlan(['organization_id' => $this->orgB, 'plan_id' => $this->planId]);
        $ownId = $this->insertQuarterlyPlan(['organization_id' => $this->orgA, 'plan_id' => $this->planId]);
        $user = $this->editorFor($this->orgA);

        $updateForeign = $this->service()->update($user, $foreignId, $this->dto($this->orgB));
        self::assertSame('forbidden', $updateForeign['error']);
        self::assertSame('forbidden', $this->service()->delete($user, $foreignId)['error']);

        self::assertTrue($this->service()->update($user, $ownId, $this->dto($this->orgA))['ok']);
        self::assertTrue($this->service()->delete($user, $ownId)['ok']);
        self::assertNull(Database::queryOne('SELECT id FROM budget_quarterly_plans WHERE id = ?', [$ownId]));
    }

    public function testVsActualMergesQuarterlyPlanWithSnapshotDeltas(): void
    {
        $this->insertQuarterlyPlan([
            'organization_id' => $this->orgA,
            'plan_id' => $this->planId,
            'q1_amount' => 30,
            'q2_amount' => 35,
            'q3_amount' => 200,
            'q4_amount' => 10,
            'total_amount' => 275,
        ]);
        // YTD disbursed 10, 20, ... 120 → quarterly deltas 30 each.
        $this->seedSnapshotYear($this->pdo, 2568, $this->orgA);

        $report = $this->service()->vsActual($this->makeAdmin(), 2568, $this->orgA);

        self::assertNotNull($report);
        self::assertCount(4, $report['quarters']);
        self::assertSame([30.0, 30.0, 30.0, 30.0], array_map(static fn (array $q): float => $q['actual_disbursed'], $report['quarters']));
        self::assertSame([30.0, 35.0, 200.0, 10.0], array_map(static fn (array $q): float => $q['plan_amount'], $report['quarters']));
        self::assertSame(['on_track', 'warning', 'behind', 'on_track'], array_map(static fn (array $q): string => $q['status'], $report['quarters']));
        self::assertSame(100.0, $report['quarters'][0]['execution_pct']);
        self::assertSame('snapshot', $report['data_source']);
    }

    public function testCreateRejectsUnknownReferencesWith422Code(): void
    {
        $dto = new CreateQuarterlyPlanDto(
            fiscalYear: 2568,
            organizationId: $this->orgA,
            planId: $this->planId,
            projectId: 9999,
            q1Amount: '10',
        );

        $result = $this->service()->create($this->editorFor($this->orgA), $dto);

        self::assertFalse($result['ok']);
        self::assertSame('reference_not_found', $result['error']);
    }

    public function testVsActualFallsBackToTrackingsWithoutSnapshots(): void
    {
        $this->insertQuarterlyPlan([
            'organization_id' => $this->orgA,
            'plan_id' => $this->planId,
            'q1_amount' => 100,
            'q2_amount' => 100,
            'q3_amount' => 100,
            'q4_amount' => 100,
            'total_amount' => 400,
        ]);
        // No snapshots seeded: monthly tracking flows must surface, not zeros.
        $this->pdo->exec("INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, disbursed, allocated, transfer) VALUES
            (2568, {$this->orgA}, 11, 80, 100, 0),
            (2568, {$this->orgA}, 2, 60, 100, 0)");

        $report = $this->service()->vsActual($this->makeAdmin(), 2568, $this->orgA);

        self::assertNotNull($report);
        self::assertSame('tracking', $report['data_source']);
        self::assertSame([80.0, 60.0, 0.0, 0.0], array_map(static fn (array $q): float => $q['actual_disbursed'], $report['quarters']));
    }

    public function testVsActualDeniesAnExplicitForeignOrganization(): void
    {
        self::assertNull($this->service()->vsActual($this->viewerFor($this->orgA), 2568, $this->orgB));
    }

    public function testVsActualSupportsMultiOrgIdsAndSubtreeExpansion(): void
    {
        $subA = $this->makeOrg($this->orgA, 3);
        $this->insertQuarterlyPlan([
            'organization_id' => $this->orgA,
            'plan_id' => $this->planId,
            'q1_amount' => 100,
            'total_amount' => 100,
        ]);
        $this->insertQuarterlyPlan([
            'organization_id' => $subA,
            'plan_id' => $this->planId,
            'q1_amount' => 50,
            'total_amount' => 50,
        ]);
        $this->insertQuarterlyPlan([
            'organization_id' => $this->orgB,
            'plan_id' => $this->planId,
            'q1_amount' => 200,
            'total_amount' => 200,
        ]);

        $report = $this->service()->vsActual($this->makeAdmin(), 2568, [$this->orgA, $this->orgB]);

        self::assertNotNull($report);
        self::assertNull($report['organization_id']);
        self::assertSame([$this->orgA, $this->orgB], $report['organization_ids']);
        self::assertSame(350.0, (float) $report['quarters'][0]['plan_amount']);
    }

    public function testVsActualDeniesMultiOrgIdsWhenAnyOrgIsOutsideScope(): void
    {
        self::assertNull($this->service()->vsActual($this->viewerFor($this->orgA), 2568, [$this->orgA, $this->orgB]));
    }

    public function testVsActualWithExactOrgsExcludesDescendants(): void
    {
        $subA = $this->makeOrg($this->orgA, 3);
        $this->insertQuarterlyPlan([
            'organization_id' => $this->orgA,
            'plan_id' => $this->planId,
            'q1_amount' => 100,
            'total_amount' => 100,
        ]);
        $this->insertQuarterlyPlan([
            'organization_id' => $subA,
            'plan_id' => $this->planId,
            'q1_amount' => 50,
            'total_amount' => 50,
        ]);

        $report = $this->service()->vsActual($this->makeAdmin(), 2568, [$this->orgA], true);

        self::assertNotNull($report);
        self::assertSame(100.0, (float) $report['quarters'][0]['plan_amount']);
    }
}
