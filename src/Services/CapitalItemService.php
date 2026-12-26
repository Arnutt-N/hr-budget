<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\SaveCapitalItemsDto;
use App\Repositories\BudgetExecutionRepository;
use App\Repositories\BudgetSnapshotRepository;
use App\Repositories\CapitalLineItemRepository;
use App\Repositories\ExpenseStructureRepository;
use App\Repositories\ReportSettingRepository;

/**
 * Which budget items a fiscal year counts as capital spending.
 *
 * An expense type is recurring or capital as a whole, but the plan book of a year moves
 * some items across. An admin picks those items from the latest reports of the year. The
 * plan book total is stored beside them, so a wrong choice shows as a difference.
 */
final class CapitalItemService
{
    /** @var array<int,array<string,array<string,mixed>>> report lines by year: one save needs them twice */
    private array $linesByYear = [];

    public function __construct(
        private readonly BudgetSnapshotRepository $snapshots = new BudgetSnapshotRepository(),
        private readonly CapitalLineItemRepository $items = new CapitalLineItemRepository(),
        private readonly ReportSettingRepository $settings = new ReportSettingRepository(),
        private readonly ExpenseStructureRepository $expenseTypes = new ExpenseStructureRepository(),
        private readonly BudgetExecutionRepository $names = new BudgetExecutionRepository(),
    ) {}

    /** Capital spending of the act budget as the plan book of a year prints it. */
    private static function planCapitalKey(int $fiscalYear): string
    {
        return "plan_capital_{$fiscalYear}";
    }

    public function planCapital(int $fiscalYear): ?float
    {
        $stored = $this->settings->get(self::planCapitalKey($fiscalYear));

        return $stored === null || $stored === '' ? null : (float) $stored;
    }

    /**
     * The chosen report lines of the given owners. A choice that the latest reports no
     * longer name is counted as missing: its money is back under the type's default.
     *
     * @param list<array<string,mixed>> $lines BudgetSnapshotRepository::latestReportLines()
     * @param list<int>|null $orgIds the owners $lines was read for
     * @return array{lines:list<array<string,mixed>>,missing:int,is_configured:bool}
     */
    public function chosen(int $fiscalYear, array $lines, ?array $orgIds): array
    {
        $ofYear = $this->items->forYear($fiscalYear);
        $inScope = array_filter(
            $ofYear,
            static fn (array $item): bool => $orgIds === null || in_array($item['organization_id'], $orgIds, true)
        );
        $keys = array_fill_keys(array_map(CapitalLineItemRepository::key(...), $inScope), true);
        $found = array_intersect_key(self::itemsByKey($lines), $keys);

        return [
            'lines' => array_values($found),
            'missing' => count($keys) - count($found),
            // A year whose plan book needs no exception has only the total.
            'is_configured' => $ofYear !== [] || $this->planCapital($fiscalYear) !== null,
        ];
    }

    /**
     * Everything the settings page shows.
     *
     * @return array{fiscal_year:int,plan_capital:?float,act_budget:float,capital_types:float,
     *   items:list<array<string,mixed>>}
     */
    public function settings(int $fiscalYear): array
    {
        $lines = $this->linesOfYear($fiscalYear);
        $chosen = [];
        foreach ($this->items->forYear($fiscalYear) as $item) {
            $chosen[CapitalLineItemRepository::key($item)] = $item;
        }
        // A chosen item without a line stays visible, so its amount is not lost silently.
        $all = $lines + $chosen;
        $types = array_column($this->expenseTypes->natures(), null, 'id');
        $organizationIds = array_values(array_unique(array_map('intval', array_column($all, 'organization_id'))));
        $organizations = $this->names->snapshotDisplayNames($organizationIds, [])['organizations'];

        $items = [];
        foreach ($all as $key => $line) {
            $items[] = [
                'key' => $key,
                'group_key' => self::groupKey($line),
                'organization_id' => (int) $line['organization_id'],
                'organization_name' => (string) ($organizations[$line['organization_id']] ?? ''),
                'expense_type_id' => (int) $line['expense_type_id'],
                'expense_type_name' => (string) ($types[$line['expense_type_id']]['name_th'] ?? ''),
                'line_name' => (string) $line['line_name'],
                'line_group' => (string) ($line['line_group'] ?? ''),
                'allocated_pba' => (float) ($line['allocated_pba'] ?? 0),
                'is_capital' => isset($chosen[$key]),
                'is_missing' => !isset($lines[$key]),
            ];
        }

        $capitalTypes = 0.0;
        foreach ($this->snapshots->latestExpenseTypeSums($fiscalYear, null) as $typeId => $sums) {
            if (($types[$typeId]['expenditure_nature'] ?? '') === 'capital') {
                $capitalTypes += $sums['allocated_pba'];
            }
        }

        return [
            'fiscal_year' => $fiscalYear,
            'plan_capital' => $this->planCapital($fiscalYear),
            'act_budget' => (float) ($this->snapshots->latestOrgSummary($fiscalYear, null)['allocated_pba'] ?? 0),
            'capital_types' => round($capitalTypes, 2),
            'items' => $items,
        ];
    }

    /** @return array<string,string> field => Thai message (empty = saved) */
    public function save(SaveCapitalItemsDto $dto, int $userId): array
    {
        $lines = $this->linesOfYear($dto->fiscalYear);
        $stored = array_map(CapitalLineItemRepository::key(...), $this->items->forYear($dto->fiscalYear));
        $known = $lines + array_fill_keys($stored, true);

        $items = [];
        foreach ($dto->items as $item) {
            $items[CapitalLineItemRepository::key($item)] = $item;
        }
        foreach ($items as $key => $item) {
            if (!isset($known[$key])) {
                return ['items' => "ไม่พบรายการ \"{$item['line_name']}\" ในรายงานล่าสุดของปีนี้"];
            }
            $group = self::chosenGroup($key, $lines, $items);
            if ($group !== null) {
                return ['items' => "เลือก \"{$item['line_name']}\" ซ้ำกับหมวด \"{$group}\" ที่เลือกไว้แล้ว"];
            }
        }

        Database::transaction(function () use ($dto, $items, $userId): void {
            $this->items->replaceYear($dto->fiscalYear, array_values($items), $userId);
            $this->settings->set(
                self::planCapitalKey($dto->fiscalYear), $dto->planCapital ?? '', $userId
            );
        });

        return [];
    }

    /** @return array<string,array<string,mixed>> the budget items in the latest reports of every owner */
    private function linesOfYear(int $fiscalYear): array
    {
        return $this->linesByYear[$fiscalYear]
            ??= self::itemsByKey($this->snapshots->latestReportLines($fiscalYear, null));
    }

    /**
     * A chosen group around an item: its amount already holds the item.
     *
     * @param array<string,array<string,mixed>> $lines
     * @param array<string,mixed> $chosen
     */
    private static function chosenGroup(string $key, array $lines, array $chosen): ?string
    {
        $seen = [$key => true];
        while (($group = self::groupKey($lines[$key] ?? [])) !== null && !isset($seen[$group])) {
            if (isset($chosen[$group])) {
                return (string) $lines[$key]['line_group'];
            }
            $seen[$group] = true;
            $key = $group;
        }

        return null;
    }

    /** @param array<string,mixed> $line */
    private static function groupKey(array $line): ?string
    {
        $group = (string) ($line['line_group'] ?? '');

        return $group === '' ? null : CapitalLineItemRepository::key(['line_name' => $group] + $line);
    }

    /**
     * Budget items only; integrated plans have no expense type.
     *
     * @param list<array<string,mixed>> $lines
     * @return array<string,array<string,mixed>>
     */
    private static function itemsByKey(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            if ($line['expense_type_id'] !== null) {
                $out[CapitalLineItemRepository::key($line)] = $line;
            }
        }

        return $out;
    }
}
