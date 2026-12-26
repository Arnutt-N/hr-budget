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
                'act_returned' => 0.0,
                'transfer' => 0.0,
                'allocated' => 0.0,
                'disbursed' => 0.0,
                'pending' => 0.0,
                'po' => 0.0,
                'total_budget' => 0.0,
                'moved_allocate' => 0.0,
                'moved_on_behalf' => 0.0,
                'total_used' => 0.0,
                'remaining' => 0.0,
                'used_percent' => 0.0,
                'as_of_date' => null,
                'data_source' => 'tracking',
            ];
        }

        $row = $this->repo->latestOrgSummary($fiscalYear, $orgIds, $asOfDate);
        $allocatedReceived = $row['allocated_received'];
        $actReturned = $row['act_returned'];
        $transfer = $row['transfer'];
        $disbursed = $row['disbursed'];
        $pending = $row['pending'];
        $po = $row['po'];

        $totalBudget = $allocatedReceived + $actReturned + $transfer;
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
            'act_returned' => $actReturned,
            'transfer' => $transfer,
            'disbursed' => $disbursed,
            'pending' => $pending,
            'po' => $po,
            'total_budget' => $totalBudget,
            // Part of total_budget that other units spend for the owners.
            'moved_allocate' => $row['moved_allocate'],
            'moved_on_behalf' => $row['moved_on_behalf'],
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
     * PR-03 content hash: sha256 over the canonical (sorted, bc-scaled) rows.
     * Same file re-import hashes identically, so the second import is a no-op;
     * any changed amount, year or org changes the hash and forces re-preview.
     * The batch id IS this hash, which is what makes rollback-by-batch safe:
     * only rows still carrying the batch's hash may be rolled back.
     */
    public static function contentHash(array $rows): string
    {
        $canonical = [];
        foreach ($rows as $row) {
            $actReturned = self::scaleStatic($row['act_returned'] ?? '0');
            // Hashed only when present: a file from before the column existed keeps
            // the hash (= batch id) it was imported under.
            $canonical[] = ($actReturned === '0.00' ? [] : ['act_returned' => $actReturned])
                + (isset($row['line_group']) ? ['line_group' => (string) $row['line_group']] : []) + [
                'organization_id' => (int) ($row['organization_id'] ?? 0),
                'fiscal_year' => (int) ($row['fiscal_year'] ?? 0),
                'snapshot_scope' => (string) ($row['snapshot_scope'] ?? 'org_total'),
                'snapshot_date' => (string) ($row['snapshot_date'] ?? ''),
                'allocated_pba' => self::scaleStatic($row['allocated_pba'] ?? '0'),
                'allocated_received' => self::scaleStatic($row['allocated_received'] ?? '0'),
                'transfer' => self::scaleStatic($row['transfer'] ?? '0'),
                'disbursed' => self::scaleStatic($row['disbursed'] ?? '0'),
                'pending' => self::scaleStatic($row['pending'] ?? '0'),
                'po_commitment' => self::scaleStatic($row['po_commitment'] ?? '0'),
                'remaining' => self::scaleStatic($row['remaining'] ?? '0'),
                'net_budget' => self::scaleStatic($row['net_budget'] ?? '0'),
                'plan_id' => isset($row['plan_id']) ? (int) $row['plan_id'] : null,
                'project_id' => isset($row['project_id']) ? (int) $row['project_id'] : null,
                'activity_id' => isset($row['activity_id']) ? (int) $row['activity_id'] : null,
                'expense_type_id' => isset($row['expense_type_id']) ? (int) $row['expense_type_id'] : null,
                'expense_item_id' => isset($row['expense_item_id']) ? (int) $row['expense_item_id'] : null,
                'grain_key' => (string) ($row['grain_key'] ?? ''),
            ];
        }
        usort(
            $canonical,
            static fn (array $a, array $b): int => $a['grain_key'] <=> $b['grain_key']
        );

        return hash('sha256', (string) json_encode([
            'schema' => 'pr03-canonical-v1',
            'rows' => $canonical,
        ]));
    }

    private static function scaleStatic(mixed $value): string
    {
        if (is_float($value) || is_int($value)) {
            return bcadd(number_format((float) $value, 2, '.', ''), '0', 2);
        }
        $str = trim((string) $value);
        if (!is_numeric($str)) {
            return '0.00';
        }
        if (stripos($str, 'e') !== false) {
            $str = number_format((float) $str, 2, '.', '');
        }

        return bcadd($str, '0', 2);
    }

    /**
     * Dry-run preview of a batch: content hash, row count, whether every grain
     * already holds identical values (unchanged), projected insert/update
     * counts, and the row-level diff (new, changed, unchanged). The dialog
     * binds the confirm step to this preview: a changed file hashes
     * differently and the preview is re-run before any real write.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param list<int>|null $rowIndexes original client row indexes (defaults to 0..n-1)
     * @return array{
     *   content_hash:string, valid_count:int, unchanged:bool, row_count:int,
     *   inserted:int, updated:int,
     *   diff:array{
     *     new:list<array{index:int,organization_id:?int,snapshot_scope:string,snapshot_date:string,grain_key:string}>,
     *     changed:list<array{index:int,organization_id:?int,snapshot_scope:string,snapshot_date:string,grain_key:string,changes:array<string,array{from:string,to:string}>}>,
     *     unchanged:list<array{index:int,organization_id:?int,snapshot_scope:string,snapshot_date:string,grain_key:string}>
     *   }
     * }
     */
    public function previewBatch(array $rows, ?array $rowIndexes = null): array
    {
        $rows = array_values($rows);
        $hash = self::contentHash($rows);
        $statuses = $this->repo->classifyBatch($rows);

        $new = [];
        $changed = [];
        $unchangedRows = [];
        foreach ($rows as $position => $row) {
            $status = $statuses[$position] ?? ['status' => 'new', 'changes' => []];
            $summary = $this->rowSummary($row, $rowIndexes[$position] ?? $position);
            if ($status['status'] === 'new') {
                $new[] = $summary;
            } elseif ($status['status'] === 'changed') {
                $summary['changes'] = $status['changes'];
                $changed[] = $summary;
            } else {
                $unchangedRows[] = $summary;
            }
        }

        return [
            'content_hash' => $hash,
            'valid_count' => count($rows),
            'unchanged' => $rows !== [] && count($unchangedRows) === count($rows),
            'row_count' => count($rows),
            'inserted' => count($new),
            'updated' => count($changed),
            'diff' => [
                'new' => $new,
                'changed' => $changed,
                'unchanged' => $unchangedRows,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array{index:int,organization_id:?int,snapshot_scope:string,snapshot_date:string,grain_key:string}
     */
    private function rowSummary(array $row, int $index): array
    {
        return [
            'index' => $index,
            'organization_id' => isset($row['organization_id']) ? (int) $row['organization_id'] : null,
            'snapshot_scope' => (string) ($row['snapshot_scope'] ?? 'org_total'),
            'snapshot_date' => (string) ($row['snapshot_date'] ?? ''),
            'grain_key' => (string) ($row['grain_key'] ?? ''),
        ];
    }

    /**
     * Roll back one imported batch by its content hash (the batch id).
     *
     * Only rows whose current values still hash to the batch hash are
     * removed; a row edited after the import no longer matches and is kept,
     * so a rollback never overwrites a later edit. Rows the batch inserted
     * are deleted; rows it merely updated are restored from the batch's
     * prior-values snapshot when one was recorded.
     *
     * ponytail: prior-values restore needs migration 114's snapshot table;
     * until it runs this deletes batch-inserted rows and reports updated
     * rows as skipped (kept at their imported values) rather than guessing.
     *
     * @return array{batch_id:string, deleted:int, skipped:int, restored:int}
     */
    public function rollbackBatch(string $batchId): array
    {
        if (preg_match('/^[0-9a-f]{64}$/', $batchId) !== 1) {
            throw new \InvalidArgumentException('batch_id ต้องเป็น content hash 64 หลัก');
        }

        return $this->repo->rollbackBatch($batchId);
    }

    /**
     * Validate rows, then (unless dry-run) upsert them in one batch.
     *
     * A row must satisfy net_budget = allocated_received + act_returned + transfer
     * and remaining = net_budget - disbursed - pending - po_commitment within
     * 0.05 baht; the checks run in bc math, not float comparison.
     *
     * $allowedOrgIds is the caller's disbursement.record org scope: null means
     * unrestricted (hasAll), a list means rows outside it are rejected. Without
     * this a scoped grantee could write another organization's figures.
     *
     * PR-03: the batch id is the content hash of the canonical rows, so
     * re-importing the same file is a no-op (inserted=updated=0, unchanged).
     * The upsert runs in Repository::upsertBatch's single transaction; any
     * failure mid-batch rolls every row back (verified by test).
     *
     * Dry run goes through previewBatch() (the single dry-run path) and
     * reports projected inserted/updated counts plus the row-level diff.
     * A real write only touches new/changed rows, so its inserted/updated
     * counts equal the dry-run projection.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param list<int>|null $allowedOrgIds
     * @return array{
     *   valid_count:int, errors:list<array{index:int,field:string,message:string}>,
     *   inserted:int, updated:int, dry_run:bool, content_hash:string,
     *   batch_id:?string, unchanged:bool,
     *   diff:array{
     *     new:list<array<string,mixed>>, changed:list<array<string,mixed>>,
     *     unchanged:list<array<string,mixed>>,
     *     unmatched:list<array{index:int,organization_id:?int,snapshot_date:string,errors:array<string,string>}>
     *   }
     * }
     */
    public function import(array $rows, bool $dryRun = true, ?array $allowedOrgIds = null): array
    {
        $errors = [];
        $valid = [];
        $validIndexes = [];
        $unmatched = [];

        // One existence query per table for the whole batch, not one per row.
        $knownOrgs = $this->repo->existingOrganizationIds(array_values(array_unique([
            ...array_map('intval', array_column($rows, 'organization_id')),
            ...array_map('intval', array_column($rows, 'holder_organization_id')),
        ])));
        $detailErrors = $this->detailErrors(array_values($rows));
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
            $rowErrors = $this->reconcile($row, $knownOrgs, $allowed, $knownDimensions)
                + ($detailErrors[$index] ?? []);
            if ($rowErrors !== []) {
                foreach ($rowErrors as $field => $message) {
                    $errors[] = ['index' => $index, 'field' => $field, 'message' => $message];
                }
                $unmatched[] = [
                    'index' => $index,
                    'organization_id' => isset($row['organization_id']) ? (int) $row['organization_id'] : null,
                    'snapshot_date' => (string) ($row['snapshot_date'] ?? ''),
                    'errors' => $rowErrors,
                ];
                continue;
            }
            $valid[] = $row;
            $validIndexes[] = $index;
        }

        $contentHash = self::contentHash($valid);
        $result = [
            'valid_count' => count($valid),
            'errors' => $errors,
            'inserted' => 0,
            'updated' => 0,
            'dry_run' => $dryRun,
            'content_hash' => $contentHash,
            'batch_id' => null,
            'unchanged' => false,
            'diff' => [
                'new' => [],
                'changed' => [],
                'unchanged' => [],
                'unmatched' => $unmatched,
            ],
        ];

        if ($dryRun) {
            $preview = $this->previewBatch($valid, $validIndexes);
            $result['inserted'] = $preview['inserted'];
            $result['updated'] = $preview['updated'];
            $result['unchanged'] = $preview['unchanged'];
            $result['content_hash'] = $preview['content_hash'];
            $result['diff'] = [
                'new' => $preview['diff']['new'],
                'changed' => $preview['diff']['changed'],
                'unchanged' => $preview['diff']['unchanged'],
                'unmatched' => $unmatched,
            ];

            return $result;
        }

        if ($errors !== []) {
            return $result;
        }

        // Same file, same canonical rows: the batch already wrote these exact
        // values. Re-importing must not move totals (idempotent no-op).
        // Only new/changed grains are written, so the update count matches
        // the dry-run projection.
        $statuses = $this->repo->classifyBatch($valid);
        $toWrite = [];
        foreach ($valid as $position => $row) {
            if (($statuses[$position]['status'] ?? 'new') !== 'unchanged') {
                $toWrite[] = $row;
            }
        }
        if ($valid !== [] && $toWrite === []) {
            $result['unchanged'] = true;
            $result['batch_id'] = $contentHash;
            return $result;
        }

        // Capture priors BEFORE the upsert overwrites them, then write rows
        // and manifest in one transaction so a mid-batch failure leaves no
        // partial rows and no orphan manifest.
        $grains = array_map(
            static fn (array $r): string => (string) ($r['grain_key'] ?? ''),
            $toWrite
        );
        $priors = $this->repo->rowsByGrain($grains);

        \App\Core\Database::beginTransaction();
        try {
            $counts = $this->repo->upsertBatch($toWrite, $contentHash);
            $this->repo->recordBatchManifest($contentHash, $toWrite, $priors);
            \App\Core\Database::commit();
        } catch (\Throwable $e) {
            \App\Core\Database::rollback();
            throw $e;
        }
        $result['inserted'] = $counts['inserted'];
        $result['updated'] = $counts['updated'];
        $result['batch_id'] = $contentHash;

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
            $budget = $this->netBudget($series[$month]);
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
            $budgetByMonth[(int) $month] = (float) $this->netBudget($row);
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
        $disbursed = $this->scale($row['disbursed'] ?? '0');
        $pending = $this->scale($row['pending'] ?? '0');
        $po = $this->scale($row['po_commitment'] ?? '0');

        $errors = [];

        // fk_bms_org would otherwise reject the insert at commit time and turn
        // a bad row into a 500. Reject it as a field error instead.
        // A transfer writes figures for two units, so both must be in the caller's
        // scope; the receiving one may be missing (the report names no office).
        $isRecipient = ($row['snapshot_scope'] ?? 'org_total') === 'transfer_recipient';
        foreach ($isRecipient ? ['organization_id', 'holder_organization_id'] : ['organization_id'] as $field) {
            if ($isRecipient && $field === 'organization_id' && ($row[$field] ?? null) === null) {
                continue;
            }
            $organizationId = (int) ($row[$field] ?? 0);
            if ($organizationId <= 0 || !isset($knownOrgs[$organizationId])) {
                $errors[$field] = 'ไม่พบหน่วยงานนี้ในระบบ';
            } elseif ($allowedOrgs !== null && !isset($allowedOrgs[$organizationId])) {
                // Outside the caller's disbursement.record org scope: cross-org write.
                $errors[$field] = 'ไม่มีสิทธิ์นำเข้าข้อมูลของหน่วยงานนี้';
            }
        }

        foreach ($knownDimensions as $field => $knownIds) {
            $dimensionId = isset($row[$field]) ? (int) $row[$field] : null;
            if ($dimensionId !== null && $dimensionId !== 0 && !isset($knownIds[$dimensionId])) {
                $errors[$field] = 'ไม่พบรายการอ้างอิงนี้ในระบบ';
            }
        }

        $netBudget = $this->netBudget($row);
        if (!$this->withinTolerance($netBudget, $this->scale($row['net_budget'] ?? '0'))) {
            $errors['net_budget'] = 'งบสุทธิต้องเท่ากับงบที่ได้รับจัดสรรบวก พ.ร.บ. โอนกลับและโอนเปลี่ยนแปลง (อนุโลม 0.05 บาท)';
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

    /**
     * Detail rows that do not belong to a report of the same file. An owner's own row
     * leaves out what it moved to other units, so a transfer without that row would count
     * money twice; a split by expense type only describes the report it came with. Both
     * need their owner's row of the same report in the same file, and none of that report
     * may stay behind from an earlier file.
     *
     * @param list<array<string,mixed>> $rows
     * @return array<int,array<string,string>> row index => field => Thai message
     */
    private function detailErrors(array $rows): array
    {
        $ownerRowIndex = [];
        $detailIndexes = [];
        $years = [];
        foreach ($rows as $index => $row) {
            $scope = (string) ($row['snapshot_scope'] ?? 'org_total');
            if ($scope === 'activity_item') {
                continue;
            }
            $ownerField = $scope === 'transfer_recipient' ? 'holder_organization_id' : 'organization_id';
            $report = (int) ($row[$ownerField] ?? 0) . '|' . ($row['snapshot_date'] ?? '');
            $years[(int) ($row['fiscal_year'] ?? 0)] = true;
            if ($scope === 'org_total') {
                $ownerRowIndex[$report] = $index;
            } else {
                $detailIndexes[$report][$index] = $ownerField;
            }
        }

        $errors = [];
        foreach (array_diff_key($detailIndexes, $ownerRowIndex) as $indexes) {
            foreach ($indexes as $index => $ownerField) {
                $errors[$index][$ownerField] = 'ไฟล์ต้องมีแถวของหน่วยเจ้าของงบในวันที่เดียวกันด้วย';
            }
        }

        $grains = array_fill_keys(array_column($rows, 'grain_key'), true);
        foreach (array_keys($years) as $year) {
            foreach ($this->repo->detailGrains($year) as $stored) {
                $index = $ownerRowIndex[$stored['owner_id'] . '|' . $stored['snapshot_date']] ?? null;
                if ($index !== null && !isset($grains[$stored['grain_key']])) {
                    $errors[$index]['snapshot_date'] = 'มีแถวผู้รับโอน แถวแยกประเภทงบ หรือแถวรายการของงวดนี้จากไฟล์เดิมที่ไม่อยู่ในไฟล์นี้'
                        . ' ให้ย้อนชุดข้อมูลเดิมก่อนนำเข้า';
                }
            }
        }

        return $errors;
    }

    /**
     * งบสุทธิ = ได้รับจัดสรร + พ.ร.บ. โอนกลับ + โอนเปลี่ยนแปลง.
     *
     * @param array<string,mixed> $row
     */
    public function netBudget(array $row): string
    {
        return bcadd(
            bcadd(
                $this->scale($row['allocated_received'] ?? '0'),
                $this->scale($row['act_returned'] ?? '0'),
                self::MONEY_SCALE
            ),
            $this->scale($row['transfer'] ?? '0'),
            self::MONEY_SCALE
        );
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

}
