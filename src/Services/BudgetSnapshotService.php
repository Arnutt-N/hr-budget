<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BudgetSnapshotRepository;

/**
 * Snapshot reads and imports for cumulative (YTD) budget figures.
 *
 * All month/quarter deltas are computed in PHP from YTD snapshots, never from
 * SQL window functions, so MySQL and SQLite answer identically.
 *
 * Delta invariant (PRP-1 §2): each month's flow is
 * ytd[m] - ytd[previous available month], with the first month at 0. SUM of
 * the deltas up to the latest period always equals that period's YTD figure.
 */
final class BudgetSnapshotService
{
    use \App\Repositories\ReferencesExistence;

    private const MONEY_SCALE = 2;

    /** Reconciliation tolerance, in baht. */
    private const TOLERANCE = '0.05';

    /** Thai month labels in fiscal-year order (Oct → Sep). */
    private const MONTH_LABELS = [
        'ต.ค.', 'พ.ย.', 'ธ.ค.', 'ม.ค.', 'ก.พ.', 'มี.ค.',
        'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.',
    ];

    private const FISCAL_START_MONTH = 10; // October

    /** Quarter-end calendar months for the Thai fiscal year (Q1..Q4). */
    private const QUARTER_END_MONTHS = [12, 3, 6, 9];

    public function __construct(
        private readonly BudgetSnapshotRepository $repo = new BudgetSnapshotRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /**
     * True when a read for this year/scope should use snapshots: rows exist
     * and the caller did not force ?source=tracking.
     *
     * The single place the source-resolution rule (PRP-1 §2) is written; the
     * three aggregate readers all call it.
     *
     * @param list<int>|null $orgIds
     */
    public function shouldUseSnapshots(
        int $fiscalYear,
        ?array $orgIds,
        ?string $source,
        string $scope = 'org_total',
    ): bool {
        return $source !== 'tracking' && $this->repo->hasSnapshots($fiscalYear, $orgIds, $scope);
    }

    /**
     * Headline summary for one fiscal year.
     *
     * When snapshots exist, the figures are the per-org MAX(snapshot_date) rows.
     * When none exist, zero amounts with data_source='tracking' (PR 1B wires
     * the tracking fallback in the calling services; this method only reports
     * the source).
     *
     * @param list<int>|null $orgIds
     * @return array<string,mixed>
     */
    public function summary(int $fiscalYear, ?array $orgIds, ?string $asOfDate = null): array
    {
        if (!$this->repo->hasSnapshots($fiscalYear, $orgIds)) {
            return [
                'fiscal_year' => $fiscalYear,
                'allocated_pba' => 0.0,
                'allocated_received' => 0.0,
                'transfer' => 0.0,
                'allocated' => 0.0,
                'disbursed' => 0.0,
                'pending' => 0.0,
                'po' => 0.0,
                'total_budget' => 0.0,
                'total_used' => 0.0,
                'remaining' => 0.0,
                'used_percent' => 0.0,
                'as_of_date' => null,
                'data_source' => 'tracking',
            ];
        }

        $row = $this->repo->latestOrgSummary($fiscalYear, $orgIds, $asOfDate);
        $allocatedReceived = $row['allocated_received'];
        $transfer = $row['transfer'];
        $disbursed = $row['disbursed'];
        $pending = $row['pending'];
        $po = $row['po'];

        $totalBudget = $allocatedReceived + $transfer;
        $totalUsed = $disbursed + $pending + $po;
        $remaining = $totalBudget - $totalUsed;
        $usedPercent = $totalBudget > 0 ? ($totalUsed / $totalBudget) * 100 : 0.0;

        return [
            'fiscal_year' => $fiscalYear,
            // allocated mirrors DashboardService::summary()'s key so PR 1B can
            // swap the source without renaming response fields.
            'allocated' => $allocatedReceived,
            'allocated_pba' => $row['allocated_pba'],
            'allocated_received' => $allocatedReceived,
            'transfer' => $transfer,
            'disbursed' => $disbursed,
            'pending' => $pending,
            'po' => $po,
            'total_budget' => $totalBudget,
            'total_used' => $totalUsed,
            'remaining' => $remaining,
            'used_percent' => round($usedPercent, 1),
            'as_of_date' => $row['as_of_date'],
            'data_source' => 'snapshot',
        ];
    }

    /**
     * Monthly (delta) and cumulative series plus quarterly deltas.
     *
     * @param list<int>|null $orgIds
     * @return array<string,mixed>
     */
    public function monthlySeries(int $fiscalYear, ?array $orgIds, ?string $asOfDate = null): array
    {
        if (!$this->repo->hasSnapshots($fiscalYear, $orgIds)) {
            return [
                'labels' => self::MONTH_LABELS,
                'deltas' => array_fill(0, 12, 0.0),
                'cumulative' => array_fill(0, 12, 0.0),
                'cumulative_budget' => array_fill(0, 12, 0.0),
                'quarterly' => [
                    ['quarter' => 1, 'label' => 'ไตรมาส 1 (ต.ค.–ธ.ค.)', 'disbursed' => 0.0],
                    ['quarter' => 2, 'label' => 'ไตรมาส 2 (ม.ค.–มี.ค.)', 'disbursed' => 0.0],
                    ['quarter' => 3, 'label' => 'ไตรมาส 3 (เม.ย.–มิ.ย.)', 'disbursed' => 0.0],
                    ['quarter' => 4, 'label' => 'ไตรมาส 4 (ก.ค.–ก.ย.)', 'disbursed' => 0.0],
                ],
                'has_negative_adjustment' => false,
                'data_source' => 'tracking',
                'as_of_date' => null,
            ];
        }

        $series = $this->repo->monthlyOrgSeries($fiscalYear, $orgIds, $asOfDate);
        $deltas = $this->computeMonthlyDeltas($series);

        return [
            'labels' => self::MONTH_LABELS,
            'deltas' => $deltas['labels_order'],
            'cumulative' => $deltas['cumulative'],
            // Net budget stock at each fiscal month, carrying the previous
            // available value forward — the month-grain counterpart of
            // 'cumulative' that Analytics reads for its budget rows.
            'cumulative_budget' => $deltas['cumulative_budget'],
            'quarterly' => $this->computeQuarterlyDeltas($series),
            'has_negative_adjustment' => $deltas['has_negative'],
            'data_source' => 'snapshot',
            'as_of_date' => $this->repo->latestDate($fiscalYear, $orgIds, $asOfDate),
        ];
    }

    /**
     * Validate rows, then (unless dry-run) upsert them in one batch.
     *
     * A row must satisfy net_budget = allocated_received + transfer and
     * remaining = net_budget - disbursed - pending - po_commitment within
     * 0.05 baht; the checks run in bc math, not float comparison.
     *
     * $allowedOrgIds is the caller's disbursement.record org scope: null means
     * unrestricted (hasAll), a list means rows outside it are rejected. Without
     * this a scoped grantee could write another organization's figures.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param list<int>|null $allowedOrgIds
     * @return array{
     *   valid_count:int, errors:list<array{index:int,field:string,message:string}>,
     *   inserted:int, updated:int, dry_run:bool
     * }
     */
    public function import(array $rows, bool $dryRun = true, ?array $allowedOrgIds = null): array
    {
        $errors = [];
        $valid = [];

        // One existence query per table for the whole batch, not one per row.
        $orgIds = array_map(static fn (array $r): int => (int) ($r['organization_id'] ?? 0), $rows);
        $knownOrgs = $this->repo->existingOrganizationIds(array_values(array_unique($orgIds)));
        $allowed = $allowedOrgIds === null
            ? null
            : array_fill_keys(array_map('intval', $allowedOrgIds), true);

        // Migration 103 dimension FKs would otherwise fail at commit as a 500.
        $knownDimensions = [];
        foreach ([
            'plan_id' => 'plans',
            'project_id' => 'projects',
            'activity_id' => 'activities',
            'expense_type_id' => 'expense_types',
            'expense_item_id' => 'expense_items',
        ] as $field => $table) {
            $ids = array_map(static fn (array $r): int => (int) ($r[$field] ?? 0), $rows);
            $knownDimensions[$field] = $this->existingIds($table, array_values(array_unique($ids)));
        }

        foreach (array_values($rows) as $index => $row) {
            $rowErrors = $this->reconcile($row, $knownOrgs, $allowed, $knownDimensions);
            if ($rowErrors !== []) {
                foreach ($rowErrors as $field => $message) {
                    $errors[] = ['index' => $index, 'field' => $field, 'message' => $message];
                }
                continue;
            }
            $valid[] = $row;
        }

        $result = [
            'valid_count' => count($valid),
            'errors' => $errors,
            'inserted' => 0,
            'updated' => 0,
            'dry_run' => $dryRun,
        ];

        if ($dryRun || $errors !== []) {
            return $result;
        }

        $counts = $this->repo->upsertBatch($valid, $this->newBatchId());
        $result['inserted'] = $counts['inserted'];
        $result['updated'] = $counts['updated'];

        return $result;
    }

    /**
     * Close-of-period dates that have org_total rows, oldest first.
     *
     * @param list<int>|null $orgIds
     * @return list<string>
     */
    public function availableDates(int $fiscalYear, ?array $orgIds): array
    {
        return $this->repo->availableDates($fiscalYear, $orgIds);
    }

    /**
     * Monthly disbursed deltas in fiscal order, with cumulative YTD and the
     * per-month net budget stock.
     *
     * @param array<int,array<string,mixed>> $series keyed by calendar month
     * @return array{labels_order:list<float>, cumulative:list<float>, cumulative_budget:list<float>, has_negative:bool}
     */
    private function computeMonthlyDeltas(array $series): array
    {
        $labelsOrder = [];
        $cumulative = [];
        $cumulativeBudget = [];
        $previousYtd = '0.00';
        $previousBudget = '0.00';
        $hasNegative = false;

        for ($i = 0; $i < 12; $i++) {
            $month = (($i + self::FISCAL_START_MONTH - 1) % 12) + 1;
            if (!isset($series[$month])) {
                $labelsOrder[] = 0.0;
                $cumulative[] = (float) $previousYtd;
                $cumulativeBudget[] = (float) $previousBudget;
                continue;
            }
            $ytd = $this->scale($series[$month]['disbursed']);
            $budget = bcadd(
                $this->scale($series[$month]['allocated_received']),
                $this->scale($series[$month]['transfer']),
                self::MONEY_SCALE
            );
            $delta = bcsub($ytd, $previousYtd, self::MONEY_SCALE);
            if (bccomp($delta, '0', self::MONEY_SCALE) < 0) {
                $hasNegative = true;
            }
            $labelsOrder[] = (float) $delta;
            $cumulative[] = (float) $ytd;
            $cumulativeBudget[] = (float) $budget;
            $previousYtd = $ytd;
            $previousBudget = $budget;
        }

        return [
            'labels_order' => $labelsOrder,
            'cumulative' => $cumulative,
            'cumulative_budget' => $cumulativeBudget,
            'has_negative' => $hasNegative,
        ];
    }

    /**
     * Quarter disbursed = last available YTD at/inside the quarter minus the
     * last available YTD before it (Q1 base 0), plus the net budget stock at
     * the quarter's last available snapshot. Snapshot-delta semantics, not a
     * sum of month deltas.
     *
     * @param array<int,array<string,mixed>> $series keyed by calendar month
     * @return list<array{quarter:int,label:string,disbursed:float,budget:float}>
     */
    private function computeQuarterlyDeltas(array $series): array
    {
        $disbursedByMonth = [];
        $budgetByMonth = [];
        foreach ($series as $month => $row) {
            $disbursedByMonth[(int) $month] = $row['disbursed'];
            $budgetByMonth[(int) $month] = (float) bcadd(
                $this->scale($row['allocated_received']),
                $this->scale($row['transfer']),
                self::MONEY_SCALE
            );
        }

        $disbursedEnds = $this->quarterEndValues($disbursedByMonth);
        $budgetEnds = $this->quarterEndValues($budgetByMonth);

        $labels = [
            1 => 'ไตรมาส 1 (ต.ค.–ธ.ค.)',
            2 => 'ไตรมาส 2 (ม.ค.–มี.ค.)',
            3 => 'ไตรมาส 3 (เม.ย.–มิ.ย.)',
            4 => 'ไตรมาส 4 (ก.ค.–ก.ย.)',
        ];

        $out = [];
        $previous = '0.00';
        foreach ($disbursedEnds as $position => $ytd) {
            $current = $this->scale($ytd);
            $out[] = [
                'quarter' => $position + 1,
                'label' => $labels[$position + 1],
                'disbursed' => (float) bcsub($current, $previous, self::MONEY_SCALE),
                'budget' => $budgetEnds[$position],
            ];
            $previous = $current;
        }

        return $out;
    }

    /**
     * The value at each fiscal quarter's last available month, Q1..Q4.
     *
     * A quarter with no data carries the previous value forward, which makes a
     * quarter's delta equal "last available YTD inside the quarter minus the
     * last available period before it". The real document skips some
     * quarter-ends (2568 has no March or June snapshot), so using the previous
     * AVAILABLE period — not the previous nominal quarter — keeps an empty
     * quarter at zero instead of dumping its movement into the next one.
     *
     * @param array<int,float|int|string> $byMonth calendar month 1..12 => value
     * @return list<float>
     */
    public function quarterEndValues(array $byMonth): array
    {
        $out = [];
        $previous = '0.00';
        $startMonth = self::FISCAL_START_MONTH;

        foreach (self::QUARTER_END_MONTHS as $position => $month) {
            $value = null;
            // Fiscal months of this quarter, in Oct..Sep order.
            for ($offset = $position * 3, $end = $offset + 2; $offset <= $end; $offset++) {
                $calendarMonth = (($startMonth - 1 + $offset) % 12) + 1;
                if (isset($byMonth[$calendarMonth])) {
                    $value = $this->scale($byMonth[$calendarMonth]);
                }
            }
            $previous = $value ?? $previous;
            $out[] = (float) $previous;
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,true> $knownOrgs organization ids that exist
     * @param array<int,true>|null $allowedOrgs disbursement.record scope; null = unrestricted
     * @param array<string,array<int,true>> $knownDimensions dimension field => existing ids
     * @return array<string,string> field => Thai message (empty = reconciled)
     */
    private function reconcile(array $row, array $knownOrgs, ?array $allowedOrgs, array $knownDimensions = []): array
    {
        $allocatedReceived = $this->scale($row['allocated_received'] ?? '0');
        $transfer = $this->scale($row['transfer'] ?? '0');
        $disbursed = $this->scale($row['disbursed'] ?? '0');
        $pending = $this->scale($row['pending'] ?? '0');
        $po = $this->scale($row['po_commitment'] ?? '0');

        $errors = [];

        // fk_bms_org would otherwise reject the insert at commit time and turn
        // a bad row into a 500. Reject it as a field error instead.
        $organizationId = (int) ($row['organization_id'] ?? 0);
        if ($organizationId <= 0 || !isset($knownOrgs[$organizationId])) {
            $errors['organization_id'] = 'ไม่พบหน่วยงานนี้ในระบบ';
        } elseif ($allowedOrgs !== null && !isset($allowedOrgs[$organizationId])) {
            // Outside the caller's disbursement.record org scope: cross-org write.
            $errors['organization_id'] = 'ไม่มีสิทธิ์นำเข้าข้อมูลของหน่วยงานนี้';
        }

        foreach ($knownDimensions as $field => $knownIds) {
            $dimensionId = isset($row[$field]) ? (int) $row[$field] : null;
            if ($dimensionId !== null && $dimensionId !== 0 && !isset($knownIds[$dimensionId])) {
                $errors[$field] = 'ไม่พบรายการอ้างอิงนี้ในระบบ';
            }
        }

        $netBudget = bcadd($allocatedReceived, $transfer, self::MONEY_SCALE);
        if (!$this->withinTolerance($netBudget, $this->scale($row['net_budget'] ?? '0'))) {
            $errors['net_budget'] = 'งบสุทธิต้องเท่ากับงบที่ได้รับจัดสรรบวกโอนเปลี่ยนแปลง (อนุโลม 0.05 บาท)';
        }

        $expectedRemaining = bcsub(
            $netBudget,
            bcadd(bcadd($disbursed, $pending, self::MONEY_SCALE), $po, self::MONEY_SCALE),
            self::MONEY_SCALE
        );
        if (!$this->withinTolerance($expectedRemaining, $this->scale($row['remaining'] ?? '0'))) {
            $errors['remaining'] = 'คงเหลือต้องเท่ากับงบสุทธิหักเบิกจ่าย ขออนุมัติวงเงิน และ PO (อนุโลม 0.05 บาท)';
        }

        return $errors;
    }

    /** True when |a - b| <= 0.05 (both scale 2), the rounding allowance. */
    private function withinTolerance(string $a, string $b): bool
    {
        $diff = bcsub($a, $b, self::MONEY_SCALE);
        if (bccomp($diff, '0', self::MONEY_SCALE) < 0) {
            $diff = bcsub('0', $diff, self::MONEY_SCALE);
        }

        return bccomp($diff, self::TOLERANCE, self::MONEY_SCALE) <= 0;
    }

    /** Round a numeric string to scale 2; non-numeric becomes "0.00". */
    private function scale(mixed $value): string
    {
        if (is_float($value) || is_int($value)) {
            return bcadd(number_format((float) $value, self::MONEY_SCALE, '.', ''), '0', self::MONEY_SCALE);
        }
        $str = trim((string) $value);
        if (!is_numeric($str)) {
            return '0.00';
        }
        if (stripos($str, 'e') !== false) {
            $str = number_format((float) $str, self::MONEY_SCALE, '.', '');
        }

        return bcadd($str, '0', self::MONEY_SCALE);
    }

    private function newBatchId(): string
    {
        return 'snap-' . bin2hex(random_bytes(8));
    }
}
