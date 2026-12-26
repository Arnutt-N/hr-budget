<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetSnapshotRepository;

/**
 * The two ways to read the same org-level money.
 *
 *  - owner: everything belongs to the unit that holds the budget, including what it
 *    moved to provincial offices.
 *  - spender: money moved to another unit is shown at the unit that spends it.
 *
 * Both views are built from the same rows of the same reports, so their grand totals
 * are equal as long as no organization filter is applied: the filter picks owners in one
 * view and receiving units in the other. Which report counts is decided per owner (its latest one): an
 * office that disappears from the latest report has no money there any more, and its
 * older row must not be added back.
 */
final class BudgetSnapshotViews
{
    public const OWNER = 'owner';
    public const SPENDER = 'spender';
    public const ALL = [self::OWNER, self::SPENDER];

    public const LABELS = [
        self::OWNER => 'ตามเจ้าของงบ',
        self::SPENDER => 'ตามผู้ใช้เงิน',
    ];

    /** Spender rows without a unit of their own; never a real organization id. */
    public const NO_UNIT = 0;
    public const CLOSED_UNIT = -1;
    public const PSEUDO_UNIT_LABELS = [
        self::NO_UNIT => 'ไม่ระบุจังหวัด',
        self::CLOSED_UNIT => 'หน่วยงานที่ปิดใช้งาน',
    ];

    /**
     * @param array<int,array<string,mixed>> $rows BudgetSnapshotRepository::orgLevelRows()
     * @param list<int>|null $orgIds units the caller may see; null = all
     * @return array<int,array{amounts:array<string,float>,as_of_date:string,ytd_by_month:array<int,float>}>
     *         keyed by organization id (or a pseudo unit)
     */
    public static function build(array $rows, string $view, ?array $orgIds): array
    {
        $reports = self::latestReportPerMonth($rows);
        $months = self::monthsPresent($reports);

        $out = [];
        foreach ($reports as $byMonth) {
            $latest = $byMonth[array_key_last($byMonth)];
            foreach ($latest as $row) {
                $unit = self::unitOf($row, $view);
                $out[$unit] ??= [
                    'amounts' => array_fill_keys(BudgetSnapshotRepository::AMOUNT_COLUMNS, 0.0),
                    'as_of_date' => '',
                    'ytd_by_month' => [],
                ];
                foreach (BudgetSnapshotRepository::AMOUNT_COLUMNS as $column) {
                    $out[$unit]['amounts'][$column] = self::add($out[$unit]['amounts'][$column], $row[$column] ?? 0);
                }
                $out[$unit]['as_of_date'] = max($out[$unit]['as_of_date'], (string) $row['snapshot_date']);
            }
        }

        foreach ($reports as $byMonth) {
            $carried = [];
            foreach ($months as $index) {
                // A month without a report keeps the owner's last one.
                $carried = $byMonth[$index] ?? $carried;
                foreach ($carried as $row) {
                    $unit = self::unitOf($row, $view);
                    if (!isset($out[$unit])) {
                        // Had money once, none in the latest report: no row to split.
                        continue;
                    }
                    $month = (($index + BudgetSnapshotRepository::FISCAL_START_MONTH - 1) % 12) + 1;
                    $out[$unit]['ytd_by_month'][$month] = self::add(
                        $out[$unit]['ytd_by_month'][$month] ?? 0.0,
                        $row['disbursed'] ?? 0
                    );
                }
            }
        }

        return $orgIds === null
            ? $out
            : array_intersect_key($out, array_fill_keys(array_map('intval', $orgIds), true));
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<int,list<array<string,mixed>>>> owner => fiscal month index
     *         (0 = Oct, ascending) => rows of the latest report in that month
     */
    private static function latestReportPerMonth(array $rows): array
    {
        $reports = [];
        foreach ($rows as $row) {
            $date = (string) $row['snapshot_date'];
            $month = BudgetSnapshotRepository::monthOf($date);
            if ($month === null) {
                continue;
            }
            $index = ($month - BudgetSnapshotRepository::FISCAL_START_MONTH + 12) % 12;
            $owner = (int) $row['owner_id'];
            $current = $reports[$owner][$index][0]['snapshot_date'] ?? null;
            if ($current === null || $date > (string) $current) {
                $reports[$owner][$index] = [$row];
            } elseif ($date === (string) $current) {
                $reports[$owner][$index][] = $row;
            }
        }

        return array_map(static function (array $byMonth): array {
            ksort($byMonth);

            return $byMonth;
        }, $reports);
    }

    /**
     * @param array<int,array<int,list<array<string,mixed>>>> $reports
     * @return list<int> fiscal month indexes that have a report of any owner
     */
    private static function monthsPresent(array $reports): array
    {
        $months = [];
        foreach ($reports as $byMonth) {
            $months += array_fill_keys(array_keys($byMonth), true);
        }
        ksort($months);

        return array_keys($months);
    }

    /** @param array<string,mixed> $row */
    private static function unitOf(array $row, string $view): int
    {
        if ($view === self::OWNER) {
            return (int) $row['owner_id'];
        }
        if ($row['unit_id'] === null) {
            return self::NO_UNIT;
        }

        return (int) ($row['unit_is_active'] ?? 0) === 1 ? (int) $row['unit_id'] : self::CLOSED_UNIT;
    }

    private static function add(float $sum, mixed $value): float
    {
        return (float) bcadd(
            number_format($sum, 2, '.', ''),
            number_format((float) $value, 2, '.', ''),
            2
        );
    }
}
