<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetSnapshotRepository;
use App\Repositories\ExpenseStructureRepository;

/**
 * The year's budget split by expense type, for the dashboard.
 *
 * Counts the same reports of the same owners as BudgetSnapshotService::summary(), so
 * the types plus "unspecified" always equal the headline figures. Unspecified is money
 * the report prints without a type, or an owner whose report was imported before the
 * split existed; it is shown instead of being spread over the types.
 *
 * A type with items that CapitalItemService counts as capital comes twice: once without
 * those items, once with only them. Integrated plans (แผนงานบูรณาการ) cut across the
 * types, so they are given beside them and never added.
 */
final class BudgetExpenseTypeService
{
    /** expense_types.code of the five budget types of the act, in the order of the plan book. */
    private const TYPE_CODES = [
        'ET-dda6', // งบบุคลากร
        'ET-57d1', // งบดำเนินงาน
        'ET-8d6b', // งบเงินอุดหนุน
        'ET-dc9b', // งบรายจ่ายอื่น
        'ET-914f', // งบลงทุน
    ];

    /** Rounding allowance of one report table, in baht. */
    private const TOLERANCE = 0.05;

    public function __construct(
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
        private readonly BudgetSnapshotRepository $repo = new BudgetSnapshotRepository(),
        private readonly CapitalItemService $capitalItems = new CapitalItemService(),
        private readonly ExpenseStructureRepository $expenseTypes = new ExpenseStructureRepository(),
    ) {}

    /**
     * @param list<int>|null $orgIds null = no filter; [] = deny all
     * @return array{
     *   fiscal_year:int, data_source:string, as_of_date:?string,
     *   types:list<array<string,mixed>>, unspecified:?array<string,float>,
     *   integrated:?array<string,mixed>, capital_items:array{is_configured:bool,missing:int}
     * } types is empty when the year has no split at all
     */
    public function breakdown(int $fiscalYear, ?array $orgIds = null, ?string $source = null): array
    {
        $summary = $this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source)
            ? $this->snapshots->summary($fiscalYear, $orgIds)
            : null;
        $sums = $summary === null ? [] : $this->repo->latestExpenseTypeSums($fiscalYear, $orgIds);
        $out = [
            'fiscal_year' => $fiscalYear,
            'data_source' => $summary === null ? 'tracking' : 'snapshot',
            'as_of_date' => $summary['as_of_date'] ?? null,
            'types' => [],
            'unspecified' => null,
            'integrated' => null,
            'capital_items' => ['is_configured' => false, 'missing' => 0],
        ];
        if ($summary === null || $sums === []) {
            return $out;
        }

        $lines = $this->repo->latestReportLines($fiscalYear, $orgIds);
        $chosen = $this->capitalItems->chosen($fiscalYear, $lines, $orgIds);
        $out['capital_items'] = ['is_configured' => $chosen['is_configured'], 'missing' => $chosen['missing']];
        $out['integrated'] = $this->integrated($lines);
        $capitalLines = [];
        foreach ($chosen['lines'] as $line) {
            $capitalLines[(int) $line['expense_type_id']][] = $line;
        }

        $rest = [
            'allocated_pba' => (float) $summary['allocated_pba'],
            'total_budget' => (float) $summary['total_budget'],
            'total_used' => (float) $summary['total_used'],
        ];
        foreach ($this->types() as $type) {
            $id = (int) $type['id'];
            $nature = (string) $type['expenditure_nature'];
            $money = $this->money($sums[$id] ?? []);
            $rest = self::minus($rest, $money);
            $moved = $nature === 'capital' ? [] : ($capitalLines[$id] ?? []);
            $capital = $this->moneyOfLines($moved);
            $identity = ['id' => $id, 'name' => (string) $type['name_th']];
            $out['types'][] = $identity + ['nature' => $nature, 'is_by_item' => false]
                + $this->withDerived(self::minus($money, $capital));
            if ($moved !== []) {
                $out['types'][] = $identity + ['nature' => 'capital', 'is_by_item' => true]
                    + $this->withDerived($capital);
            }
        }
        if (max(array_map('abs', $rest)) > self::TOLERANCE * count(self::TYPE_CODES)) {
            $out['unspecified'] = $this->withDerived($rest);
        }

        return $out;
    }

    /**
     * The integrated plans of the year, a part of the same money.
     *
     * @param list<array<string,mixed>> $lines
     * @return array<string,mixed>|null null when the reports name none
     */
    private function integrated(array $lines): ?array
    {
        $plans = [];
        foreach ($lines as $line) {
            if ($line['expense_type_id'] === null) {
                $plans[BudgetSnapshotRepository::lineKey((string) $line['line_name'])][] = $line;
            }
        }
        if ($plans === []) {
            return null;
        }

        return $this->withDerived($this->moneyOfLines(array_merge(...array_values($plans)))) + [
            'plans' => array_map(
                fn (array $ofPlan): array => ['name' => (string) $ofPlan[0]['line_name']]
                    + $this->withDerived($this->moneyOfLines($ofPlan)),
                array_values($plans)
            ),
        ];
    }

    /** @return list<array<string,mixed>> in the order of TYPE_CODES */
    private function types(): array
    {
        $byCode = array_column($this->expenseTypes->natures(), null, 'code');

        return array_values(array_filter(array_map(
            static fn (string $code): ?array => $byCode[$code] ?? null,
            self::TYPE_CODES
        )));
    }

    /**
     * @param list<array<string,mixed>> $lines
     * @return array{allocated_pba:float,total_budget:float,total_used:float}
     */
    private function moneyOfLines(array $lines): array
    {
        $sums = [];
        foreach (BudgetSnapshotRepository::AMOUNT_COLUMNS as $column) {
            $sums[$column] = array_sum(array_map('floatval', array_column($lines, $column)));
        }

        return $this->money($sums);
    }

    /**
     * @param array{allocated_pba:float,total_budget:float,total_used:float} $money
     * @param array{allocated_pba:float,total_budget:float,total_used:float} $part
     * @return array{allocated_pba:float,total_budget:float,total_used:float}
     */
    private static function minus(array $money, array $part): array
    {
        return [
            'allocated_pba' => round($money['allocated_pba'] - $part['allocated_pba'], 2),
            'total_budget' => round($money['total_budget'] - $part['total_budget'], 2),
            'total_used' => round($money['total_used'] - $part['total_used'], 2),
        ];
    }

    /**
     * @param array<string,float> $sums amount columns of one type
     * @return array{allocated_pba:float,total_budget:float,total_used:float}
     */
    private function money(array $sums): array
    {
        $add = static fn (string ...$columns): float => round(
            array_sum(array_map(static fn (string $column): float => $sums[$column] ?? 0.0, $columns)),
            2
        );

        return [
            'allocated_pba' => $add('allocated_pba'),
            'total_budget' => (float) $this->snapshots->netBudget($sums),
            'total_used' => $add('disbursed', 'pending', 'po_commitment'),
        ];
    }

    /**
     * @param array{allocated_pba:float,total_budget:float,total_used:float} $money
     * @return array<string,float>
     */
    private function withDerived(array $money): array
    {
        return $money + [
            'remaining' => round($money['total_budget'] - $money['total_used'], 2),
            'used_percent' => $money['total_budget'] > 0
                ? round($money['total_used'] / $money['total_budget'] * 100, 1)
                : 0.0,
        ];
    }
}
