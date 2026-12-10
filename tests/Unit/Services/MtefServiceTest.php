<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Repositories\MtefRepository;
use App\Services\MtefService;

/**
 * MTEF and outside-budget fund reads on the in-memory SQLite harness:
 * grouping, org scope and the grainKey mirror of migration 108.
 */
final class MtefServiceTest extends RbacSqliteTestCase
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
    }

    private function service(): MtefService
    {
        return new MtefService();
    }

    public function testGrainKeyMirrorsTheMigrationEncoding(): void
    {
        $key = MtefRepository::grainKey(2569, 2570, 3, null, null, null, 'budgetary', 'forward_estimate');

        self::assertSame('2569|2570|3|-1|-1|-1|budgetary|forward_estimate', $key);
        self::assertNotSame(
            $key,
            MtefRepository::grainKey(2569, 2570, 3, 5, null, null, 'budgetary', 'forward_estimate')
        );
        self::assertNotSame(
            $key,
            MtefRepository::grainKey(2569, 2570, 3, null, null, null, 'non_budgetary', 'forward_estimate')
        );
    }

    public function testSummaryGroupsByTargetYearProjectionAndSource(): void
    {
        $this->insertMtef(['organization_id' => $this->orgA, 'target_fiscal_year' => 2569, 'projection_type' => 'approved_act', 'amount' => 100]);
        $this->insertMtef(['organization_id' => $this->orgB, 'target_fiscal_year' => 2569, 'projection_type' => 'approved_act', 'amount' => 50]);
        $this->insertMtef(['organization_id' => $this->orgA, 'target_fiscal_year' => 2570, 'projection_type' => 'forward_estimate', 'amount' => 200]);
        $this->insertMtef(['organization_id' => $this->orgA, 'target_fiscal_year' => 2570, 'projection_type' => 'forward_estimate', 'budget_source' => 'non_budgetary', 'amount' => 30]);

        $report = $this->service()->summary($this->makeAdmin(), 2569);

        self::assertNotNull($report);
        self::assertCount(3, $report['rows']);
        self::assertSame(150.0, (float) $report['rows'][0]['total_amount']);
        self::assertSame('forward_estimate', $report['rows'][1]['projection_type']);
        self::assertSame(200.0, (float) $report['rows'][1]['total_amount']);
    }

    public function testSummaryIsScopedAndDeniesAnExplicitForeignOrg(): void
    {
        $this->insertMtef(['organization_id' => $this->orgA, 'amount' => 100]);
        $this->insertMtef(['organization_id' => $this->orgB, 'amount' => 50]);
        $user = $this->viewerFor($this->orgA);

        $report = $this->service()->summary($user, 2569);
        self::assertSame(100.0, (float) $report['rows'][0]['total_amount']);
        self::assertNull($this->service()->summary($user, 2569, $this->orgB));
    }

    public function testByAgencyGroupsPerOrganizationAndTargetYear(): void
    {
        $this->insertMtef(['organization_id' => $this->orgA, 'target_fiscal_year' => 2569, 'amount' => 100]);
        $this->insertMtef(['organization_id' => $this->orgA, 'target_fiscal_year' => 2570, 'amount' => 120]);

        $report = $this->service()->byAgency($this->makeAdmin(), 2569);

        self::assertCount(2, $report['rows']);
        self::assertSame(2569, (int) $report['rows'][0]['target_fiscal_year']);
        self::assertSame(120.0, (float) $report['rows'][1]['total_amount']);
    }

    public function testNonBudgetaryFundsAreScopedAndFilteredByBaseYear(): void
    {
        $this->insertFundPlan(['organization_id' => $this->orgA, 'base_fiscal_year' => 2569, 'amount' => 10]);
        $this->insertFundPlan(['organization_id' => $this->orgB, 'base_fiscal_year' => 2569, 'amount' => 20]);
        $this->insertFundPlan(['organization_id' => $this->orgA, 'base_fiscal_year' => 2570, 'amount' => 30]);
        $user = $this->viewerFor($this->orgA);

        $report = $this->service()->nonBudgetaryFunds($user, 2569);

        self::assertCount(1, $report['rows']);
        self::assertSame(10.0, (float) $report['rows'][0]['amount']);
        self::assertNull($this->service()->nonBudgetaryFunds($user, 2569, $this->orgB));
    }
}
