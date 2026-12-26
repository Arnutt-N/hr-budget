<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\SaveDisbursementKpiDto;
use App\Repositories\ReportSettingRepository;

/**
 * The compulsory KPI "การเบิกจ่ายงบประมาณ" of the Civil Service Commission (OCSC).
 *
 * Two indicators, each scored twice a year on five levels. Round 1 (October to March)
 * runs from the target of quarter 1 (level 1) to that of quarter 2 (level 5), round 2
 * (April to September) from quarter 3 to quarter 4. The score is prorated between levels
 * and is nothing below level 1. The rate is measured against the act budget, so it is
 * not the usage rate of the other cards, which use the net budget and count pending money.
 *
 * Money returned under a transfer act (act_returned) is not mentioned by the rule, so an
 * admin decides for each year whether it leaves the budget that is measured.
 */
final class DisbursementKpiService
{
    /** Quarter targets the OCSC has published. An admin can replace them, and adds later years. */
    private const PUBLISHED = [
        2569 => [
            'spending' => [38.0, 61.0, 81.0, 100.0],
            'disbursement' => [33.0, 55.0, 76.0, 93.0],
            'source' => 'หนังสือสำนักงาน ก.พ. ที่ นร 1012.4/ว 1 ลงวันที่ 5 มกราคม 2569',
        ],
        2570 => [
            'spending' => [43.0, 63.0, 84.0, 100.0],
            'disbursement' => [39.0, 58.0, 80.0, 93.0],
            'source' => 'หนังสือสำนักงาน ก.พ. ที่ นร 1012.4/ว 29 ลงวันที่ 27 ตุลาคม 2569',
        ],
    ];

    private const TOP_LEVEL = 5;
    private const BUDDHIST_ERA_OFFSET = 543;
    /** Hides float noise at a level boundary; finer than a satang on any budget of the agency. */
    private const PERCENT_PRECISION = 10;

    public function __construct(
        private readonly BudgetSnapshotService $snapshots = new BudgetSnapshotService(),
        private readonly ReportSettingRepository $settings = new ReportSettingRepository(),
    ) {}

    /**
     * Everything the settings page shows.
     *
     * @return array{fiscal_year:int,spending:?list<float>,disbursement:?list<float>,
     *   deduct_act_returned:bool,is_saved:bool,source:?string,act_budget:float,
     *   act_returned:float,as_of_date:?string}
     */
    public function settings(int $fiscalYear): array
    {
        $summary = $this->snapshots->summary($fiscalYear, null);

        return ['fiscal_year' => $fiscalYear] + $this->targets($fiscalYear) + [
            'act_budget' => (float) $summary['allocated_pba'],
            'act_returned' => (float) $summary['act_returned'],
            'as_of_date' => $summary['as_of_date'],
        ];
    }

    public function save(SaveDisbursementKpiDto $dto, int $userId): void
    {
        $values = [
            'spending' => implode(',', $dto->spending),
            'disbursement' => implode(',', $dto->disbursement),
            'deduct_returned' => $dto->deductActReturned ? '1' : '0',
        ];
        Database::transaction(function () use ($dto, $values, $userId): void {
            foreach ($values as $name => $value) {
                $this->settings->set(self::key($name, $dto->fiscalYear), $value, $userId);
            }
        });
    }

    /**
     * The scores of the year so far, for the dashboard.
     *
     * @param list<int>|null $orgIds null = no filter; [] = deny all
     * @return array{fiscal_year:int,is_configured:bool,deduct_act_returned:bool,rounds:list<array<string,mixed>>}
     *   rounds is empty without targets, and without a report that shows an act budget
     */
    public function result(int $fiscalYear, ?array $orgIds = null, ?string $source = null): array
    {
        $targets = $this->targets($fiscalYear);
        $out = [
            'fiscal_year' => $fiscalYear,
            'is_configured' => $targets['spending'] !== null && $targets['disbursement'] !== null,
            'deduct_act_returned' => $targets['deduct_act_returned'],
            'rounds' => [],
        ];
        if (!$out['is_configured'] || !$this->snapshots->shouldUseSnapshots($fiscalYear, $orgIds, $source)) {
            return $out;
        }

        $firstRoundEnd = ($fiscalYear - self::BUDDHIST_ERA_OFFSET) . '-03-31';
        $latest = $this->snapshots->summary($fiscalYear, $orgIds);
        $reports = (string) $latest['as_of_date'] > $firstRoundEnd
            ? [1 => $this->snapshots->summary($fiscalYear, $orgIds, $firstRoundEnd), 2 => $latest]
            : [1 => $latest];

        foreach ($reports as $round => $report) {
            $base = (float) $report['allocated_pba']
                + ($targets['deduct_act_returned'] ? (float) $report['act_returned'] : 0.0);
            if ($report['as_of_date'] === null || $base <= 0) {
                continue;
            }
            $paid = (float) $report['disbursed'];
            $out['rounds'][] = [
                'round' => $round,
                'as_of_date' => $report['as_of_date'],
                'base' => round($base, 2),
                'act_returned' => (float) $report['act_returned'],
                'indicators' => [
                    self::score('spending', $paid + (float) $report['po'], $base, $targets['spending'], $round),
                    self::score('disbursement', $paid, $base, $targets['disbursement'], $round),
                ],
            ];
        }

        return $out;
    }

    /**
     * @param list<float> $quarters
     * @return array{key:string,amount:float,percent:float,level:float,targets:list<float>,
     *   to_level_1:float,to_level_5:float} the last two are the baht still missing
     */
    private static function score(string $key, float $amount, float $base, array $quarters, int $round): array
    {
        [$lowest, $highest] = array_slice($quarters, ($round - 1) * 2, 2);
        $step = ($highest - $lowest) / (self::TOP_LEVEL - 1);
        $percent = round($amount / $base * 100, self::PERCENT_PRECISION);
        $level = $percent < $lowest ? 0.0 : min((float) self::TOP_LEVEL, 1 + ($percent - $lowest) / $step);
        $missing = static fn (float $target): float => max(0.0, round($base * $target / 100 - $amount, 2));

        return [
            'key' => $key,
            'amount' => round($amount, 2),
            'percent' => round($percent, 2),
            'level' => round($level, 2),
            'targets' => array_map(
                static fn (int $n): float => round($lowest + $step * $n, 4),
                range(0, self::TOP_LEVEL - 1)
            ),
            'to_level_1' => $missing($lowest),
            'to_level_5' => $missing($highest),
        ];
    }

    /**
     * @return array{spending:?list<float>,disbursement:?list<float>,deduct_act_returned:bool,
     *   is_saved:bool,source:?string}
     */
    private function targets(int $fiscalYear): array
    {
        $published = self::PUBLISHED[$fiscalYear] ?? null;
        $spending = $this->settings->get(self::key('spending', $fiscalYear));
        $disbursement = $this->settings->get(self::key('disbursement', $fiscalYear));
        $isSaved = $spending !== null && $disbursement !== null;
        $percents = static fn (string $stored): array => array_map('floatval', explode(',', $stored));

        return [
            'spending' => $isSaved ? $percents($spending) : ($published['spending'] ?? null),
            'disbursement' => $isSaved ? $percents($disbursement) : ($published['disbursement'] ?? null),
            'deduct_act_returned' => $this->settings->get(self::key('deduct_returned', $fiscalYear)) === '1',
            'is_saved' => $isSaved,
            'source' => $published['source'] ?? null,
        ];
    }

    private static function key(string $name, int $fiscalYear): string
    {
        return "kpi_{$name}_{$fiscalYear}";
    }
}
