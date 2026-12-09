<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\StrategicService;

/**
 * Strategic linkage and expenditure-nature reads on the in-memory SQLite
 * harness: node filtering, link joins, the row-over-category nature override
 * and org scope.
 */
final class StrategicServiceTest extends RbacSqliteTestCase
{
    use BudgetDocumentFixture;

    private int $orgA;
    private int $orgB;
    private int $planId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBudgetDocumentSchema($this->pdo);
        $this->orgA = $this->makeOrg(null, 0);
        $this->orgB = $this->makeOrg(null, 0);
        $this->planId = $this->makePlan();
    }

    private function service(): StrategicService
    {
        return new StrategicService();
    }

    public function testExpenditureNatureUsesTheRowOverrideThenTheCategoryDefault(): void
    {
        $recurring = $this->makeExpenseType('recurring');
        $capital = $this->makeExpenseType('capital');

        $this->insertBudgetLineItem(['expense_type_id' => $recurring, 'allocated_pba' => 100, 'source' => 'manual']);
        $this->insertBudgetLineItem(['expense_type_id' => $recurring, 'allocated_pba' => 50, 'source' => 'computed']);
        $this->insertBudgetLineItem(['expense_type_id' => $capital, 'allocated_pba' => 200, 'source' => 'manual']);
        // Per-row override: a capital category row explicitly marked recurring.
        $this->insertBudgetLineItem(['expense_type_id' => $capital, 'expenditure_nature' => 'recurring', 'allocated_pba' => 40, 'source' => 'manual']);

        $report = $this->service()->expenditureNature($this->makeAdmin(), 2568);

        self::assertNotNull($report);
        $byNature = [];
        foreach ($report['rows'] as $row) {
            $byNature[(string) $row['expenditure_nature']] = $row;
        }
        self::assertSame(190.0, (float) $byNature['recurring']['total_allocated']);
        self::assertSame(140.0, (float) $byNature['recurring']['manual_allocated']);
        self::assertSame(50.0, (float) $byNature['recurring']['computed_allocated']);
        self::assertSame(3, (int) $byNature['recurring']['line_count']);
        self::assertSame(200.0, (float) $byNature['capital']['total_allocated']);
        self::assertSame(390.0, $report['totals']['total_allocated']);
    }

    public function testExpenditureNatureIsScopedAndDeniesAnExplicitForeignOrg(): void
    {
        $recurring = $this->makeExpenseType('recurring');
        $this->insertBudgetLineItem(['expense_type_id' => $recurring, 'allocated_pba' => 100, 'ministry_id' => $this->orgA]);
        $this->insertBudgetLineItem(['expense_type_id' => $recurring, 'allocated_pba' => 70, 'ministry_id' => $this->orgB]);
        $user = $this->viewerFor($this->orgA);

        $report = $this->service()->expenditureNature($user, 2568);
        self::assertSame(100.0, (float) $report['rows'][0]['total_allocated']);
        self::assertNull($this->service()->expenditureNature($user, 2568, $this->orgB));
    }

    public function testStrategicLinksReturnOnlyActiveNodesAndScopedLinks(): void
    {
        $allocation = $this->insertStrategicNode(['node_type' => 'allocation_strategy']);
        $this->insertStrategicNode(['node_type' => 'master_plan', 'is_active' => 0]);
        $this->insertStrategicLink(['organization_id' => $this->orgA, 'plan_id' => $this->planId, 'allocation_strategy_id' => $allocation]);
        $this->insertStrategicLink(['organization_id' => $this->orgB, 'plan_id' => $this->planId, 'allocation_strategy_id' => $allocation]);

        $report = $this->service()->strategicLinks($this->viewerFor($this->orgA), 2568);

        self::assertNotNull($report);
        self::assertCount(1, $report['nodes']);
        self::assertCount(1, $report['links']);
        self::assertSame($this->orgA, (int) $report['links'][0]['organization_id']);
        self::assertSame('แผนทดสอบ', $report['links'][0]['plan_name']);
    }

    public function testStrategicLinksDenyAnExplicitForeignOrg(): void
    {
        self::assertNull($this->service()->strategicLinks($this->viewerFor($this->orgA), 2568, $this->orgB));
    }
}
