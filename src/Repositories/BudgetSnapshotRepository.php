<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\AccessScopeResolver;

/**
 * Read/write access for budget_monthly_snapshots — cumulative (YTD) figures at
 * a close-of-period date.
 *
 * Headline rule (PRP-1 §2): a year's total is the row at MAX(snapshot_date)
 * per grain, never a SUM across snapshot_date. This class is the only place
 * that knows the grain, and grainKey() is the single source of truth shared
 * with migration 103 and the tests.
 *
 * SQL stays portable (MySQL 8 and the SQLite unit harness): no window
 * functions, no MySQL-only syntax.
 */
class BudgetSnapshotRepository
{
    /** Amount columns summed into every read shape. */
    public const AMOUNT_COLUMNS = [
        'allocated_pba', 'allocated_received', 'act_returned', 'transfer', 'disbursed', 'pending',
        'po_commitment', 'remaining',
    ];

    /**
     * An organization's budget is its own row plus the money it moved to provincial
     * offices, so org-level totals read both scopes and count a transfer_recipient
     * row for its holder. Two grains of one report date, never of two dates.
     */
    private const ORG_SCOPES_SQL = "snapshot_scope IN ('org_total', 'transfer_recipient')";
    private const OWNER_SQL = 'COALESCE(holder_organization_id, organization_id)';
    /**
     * Details that repeat or complete an owner's report and are only right together with
     * it: transfer_recipient rows, the split by expense type and the named report lines.
     */
    private const DETAIL_SCOPES_SQL = "snapshot_scope IN ('transfer_recipient', 'expense_type', 'report_line')";
    /** The same rule for a query that reads the table as `s`. */
    private const OWNER_SQL_S = 'COALESCE(s.holder_organization_id, s.organization_id)';

    public const FISCAL_START_MONTH = 10; // October

    /**
     * The '|' encoding migration 103 backfills. Missing dimensions collapse to
     * -1 so two grains never share a key.
     */
    public static function grainKey(
        int $fiscalYear,
        string $scope,
        ?int $organizationId,
        string $snapshotDate,
        ?int $allocationId = null,
        ?int $planId = null,
        ?int $projectId = null,
        ?int $activityId = null,
        ?int $expenseTypeId = null,
        ?int $expenseItemId = null,
        ?int $holderOrganizationId = null,
        ?string $transferChannel = null,
        ?string $lineName = null,
    ): string {
        $key = implode('|', [
            $fiscalYear,
            $scope,
            $organizationId ?? -1,
            $snapshotDate,
            $allocationId ?? -1,
            $planId ?? -1,
            $projectId ?? -1,
            $activityId ?? -1,
            $expenseTypeId ?? -1,
            $expenseItemId ?? -1,
        ]);

        // Only these scopes have extra parts, so older keys stay valid.
        return $key . match ($scope) {
            'transfer_recipient' => '|' . ($holderOrganizationId ?? -1) . '|' . ($transferChannel ?? ''),
            'report_line' => '|' . sha1(self::lineKey((string) $lineName)),
            default => '',
        };
    }

    /** What makes two line names the same: the reports put spaces anywhere. */
    public static function lineKey(string $name): string
    {
        return (string) preg_replace('/\s+/u', '', $name);
    }

    /** @var array<string,bool> P3: per-request memo keyed by year+scope+orgs. */
    private array $hasSnapshotsCache = [];

    public function hasSnapshots(int $fiscalYear, ?array $orgIds, string $scope = 'org_total'): bool
    {
        $cacheKey = $fiscalYear . '|' . $scope . '|' . json_encode($orgIds);
        if (isset($this->hasSnapshotsCache[$cacheKey])) {
            return $this->hasSnapshotsCache[$cacheKey];
        }

        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);

        $found = Database::queryOne(
            "SELECT 1 AS found FROM budget_monthly_snapshots
             WHERE fiscal_year = ? AND snapshot_scope = ?" . $this->readableGrainSql($scope) . $this->activeOrgSql() . "{$scopeSql}
             LIMIT 1",
            array_merge([$fiscalYear, $scope], $scopeParams)
        ) !== null;

        return $this->hasSnapshotsCache[$cacheKey] = $found;
    }

    /**
     * A row counts as present only if the readers can use it. Legacy
     * allocation-level rows keep organization_id NULL (069), and an org_total
     * row carrying dimension ids is rejected by every org-level query; counting
     * either here would flip a year to the snapshot path and read zeros.
     */
    private function readableGrainSql(string $scope): string
    {
        if ($scope !== 'org_total') {
            return '';
        }

        return ' AND organization_id IS NOT NULL'
            . ' AND plan_id IS NULL AND project_id IS NULL AND activity_id IS NULL'
            . ' AND expense_type_id IS NULL AND expense_item_id IS NULL AND allocation_id IS NULL';
    }

    private function activeOrgSql(string $orgColumn = 'organization_id'): string
    {
        return AccessScopeResolver::activeOrgSql($orgColumn);
    }

    public function latestDate(
        int $fiscalYear,
        ?array $orgIds,
        ?string $asOfDate = null,
        string $scope = 'org_total',
    ): ?string {
        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);
        $row = Database::queryOne(
            "SELECT MAX(snapshot_date) AS as_of_date FROM budget_monthly_snapshots
             WHERE fiscal_year = ? AND snapshot_scope = ?" . $this->readableGrainSql($scope)
               . $this->activeOrgSql() . " AND (? IS NULL OR snapshot_date <= ?){$scopeSql}",
            array_merge([$fiscalYear, $scope, $asOfDate, $asOfDate], $scopeParams)
        );
        $date = $row['as_of_date'] ?? null;

        return $date === null ? null : (string) $date;
    }

    /**
     * Distinct fiscal years that have snapshots in scope, newest first.
     *
     * @param list<int>|null $orgIds
     * @return list<int>
     */
    public function availableFiscalYears(?array $orgIds, string $scope = 'org_total'): array
    {
        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);
        $rows = Database::query(
            "SELECT DISTINCT fiscal_year FROM budget_monthly_snapshots
             WHERE snapshot_scope = ?" . $this->readableGrainSql($scope) . $this->activeOrgSql() . "{$scopeSql}
             ORDER BY fiscal_year DESC",
            array_merge([$scope], $scopeParams)
        );

        return array_map(static fn (array $r): int => (int) $r['fiscal_year'], $rows);
    }

    /**
     * Report dates with a row of the caller's units: their own budget, or money another
     * unit moved to them.
     *
     * @param list<int>|null $orgIds
     * @return list<string>
     */
    public function availableDates(int $fiscalYear, ?array $orgIds): array
    {
        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds);
        $rows = Database::query(
            'SELECT DISTINCT snapshot_date FROM budget_monthly_snapshots
             WHERE fiscal_year = ? AND ' . self::ORG_SCOPES_SQL . $this->readableGrainSql('org_total')
            . $this->activeOrgSql() . "{$scopeSql}
             ORDER BY snapshot_date",
            array_merge([$fiscalYear], $scopeParams)
        );

        return array_map(static fn (array $r): string => (string) $r['snapshot_date'], $rows);
    }

    /**
     * Sum of the rows of each owner's latest report: what it holds and what it moved.
     *
     * @param list<int>|null $orgIds
     * @return array{
     *   allocated_pba:float, allocated_received:float, act_returned:float, transfer:float, disbursed:float,
     *   pending:float, po:float, remaining:float, as_of_date:?string,
     *   moved_allocate:float, moved_on_behalf:float
     * } moved_* is the part of transfer that other units spend for the owners
     */
    public function latestOrgSummary(int $fiscalYear, ?array $orgIds, ?string $asOfDate = null): array
    {
        [$latestSql, $latestParams] = $this->latestReportSql($fiscalYear, $orgIds, $asOfDate);
        $dimensionlessSql = ' AND s.plan_id IS NULL AND s.project_id IS NULL AND s.activity_id IS NULL'
            . ' AND s.expense_type_id IS NULL AND s.expense_item_id IS NULL AND s.allocation_id IS NULL';

        // The join already limits the rows to the owners and dates the caller may see.
        $row = Database::queryOne(
            'SELECT MAX(s.snapshot_date) AS as_of_date' . $this->amountSums()
            . ", SUM(CASE WHEN s.transfer_channel = 'allocate' THEN s.transfer ELSE 0 END) AS moved_allocate"
            . ", SUM(CASE WHEN s.transfer_channel = 'on_behalf' THEN s.transfer ELSE 0 END) AS moved_on_behalf"
            . ' FROM budget_monthly_snapshots s
             INNER JOIN (' . $latestSql . ') latest
               ON latest.owner_id = ' . self::OWNER_SQL_S . '
              AND latest.max_date = s.snapshot_date
             WHERE s.fiscal_year = ? AND s.' . self::ORG_SCOPES_SQL . $dimensionlessSql,
            array_merge($latestParams, [$fiscalYear])
        ) ?? [];

        $summary = [];
        foreach (self::AMOUNT_COLUMNS as $column) {
            $key = $column === 'po_commitment' ? 'po' : $column;
            $summary[$key] = (float) ($row[$column] ?? 0);
        }
        $summary['as_of_date'] = isset($row['as_of_date']) ? (string) $row['as_of_date'] : null;
        $summary['moved_allocate'] = (float) ($row['moved_allocate'] ?? 0);
        $summary['moved_on_behalf'] = (float) ($row['moved_on_behalf'] ?? 0);

        return $summary;
    }

    /**
     * Date of each owner's latest report.
     *
     * @param list<int>|null $orgIds
     * @return array{0:string,1:array<int,mixed>} SELECT of owner_id and max_date, and its params
     */
    private function latestReportSql(int $fiscalYear, ?array $orgIds, ?string $asOfDate): array
    {
        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds, self::OWNER_SQL);

        // An org_total row must carry no dimension ids. Without this predicate
        // a dim-bearing row that shares the org's latest date (insertable today
        // because the DTO accepts dims on any scope) is summed into the headline.
        return [
            'SELECT ' . self::OWNER_SQL . ' AS owner_id, MAX(snapshot_date) AS max_date
               FROM budget_monthly_snapshots
              WHERE fiscal_year = ? AND ' . self::ORG_SCOPES_SQL . '
                AND (? IS NULL OR snapshot_date <= ?)' . $scopeSql . '
                AND plan_id IS NULL AND project_id IS NULL AND activity_id IS NULL
                AND expense_type_id IS NULL AND expense_item_id IS NULL AND allocation_id IS NULL'
            . $this->activeOrgSql(self::OWNER_SQL) . '
              GROUP BY ' . self::OWNER_SQL,
            array_merge([$fiscalYear, $asOfDate, $asOfDate], $scopeParams),
        ];
    }

    /**
     * The split by expense type of each owner's latest report. An owner whose latest
     * report has no split adds nothing: an older split must not stand in for it.
     *
     * @param list<int>|null $orgIds
     * @return array<int,array<string,float>> expense_type_id => amount columns
     */
    public function latestExpenseTypeSums(int $fiscalYear, ?array $orgIds): array
    {
        [$latestSql, $latestParams] = $this->latestReportSql($fiscalYear, $orgIds, null);
        $rows = Database::query(
            'SELECT s.expense_type_id' . $this->amountSums() . "
             FROM budget_monthly_snapshots s
             INNER JOIN ({$latestSql}) latest
               ON latest.owner_id = s.organization_id AND latest.max_date = s.snapshot_date
             WHERE s.fiscal_year = ? AND s.snapshot_scope = 'expense_type'
             GROUP BY s.expense_type_id",
            array_merge($latestParams, [$fiscalYear])
        );

        $out = [];
        foreach ($rows as $row) {
            foreach (self::AMOUNT_COLUMNS as $column) {
                $out[(int) $row['expense_type_id']][$column] = (float) ($row[$column] ?? 0);
            }
        }

        return $out;
    }

    /**
     * The named lines of each owner's latest report: budget items (expense_type_id set)
     * and integrated plans (expense_type_id null). They overlap; never add them up.
     *
     * @param list<int>|null $orgIds
     * @return list<array<string,mixed>>
     */
    public function latestReportLines(int $fiscalYear, ?array $orgIds): array
    {
        [$latestSql, $latestParams] = $this->latestReportSql($fiscalYear, $orgIds, null);

        return Database::query(
            'SELECT s.organization_id, s.expense_type_id, s.line_name, s.line_group' . $this->amountSelect() . "
             FROM budget_monthly_snapshots s
             INNER JOIN ({$latestSql}) latest
               ON latest.owner_id = s.organization_id AND latest.max_date = s.snapshot_date
             WHERE s.fiscal_year = ? AND s.snapshot_scope = 'report_line'
             ORDER BY s.organization_id, s.expense_type_id, s.id",
            array_merge($latestParams, [$fiscalYear])
        );
    }

    /**
     * YTD amounts per calendar month: each owner's latest report within that
     * month (its rows summed), carried forward from earlier months, summed
     * across owners.
     *
     * fiscal_month is derived in PHP from snapshot_date, so a NULL column
     * (legacy rows) and both drivers agree. Rows whose date cannot be parsed
     * are skipped.
     *
     * Carry-forward is what keeps the delta invariant: when one organization
     * has no row for a month (imports can be partial, and the real documents
     * skip some periods), its last known YTD still belongs in that month's
     * stock. Summing only the orgs that happen to have a row makes the next
     * month's delta swing negative against a smaller base.
     *
     * @param list<int>|null $orgIds
     * @return array<int,array<string,mixed>> keyed by calendar month 1..12
     */
    public function monthlyOrgSeries(int $fiscalYear, ?array $orgIds, ?string $asOfDate = null): array
    {
        [$scopeSql, $scopeParams] = AccessScopeResolver::appendFilter($orgIds, self::OWNER_SQL);
        $rows = Database::query(
            'SELECT ' . self::OWNER_SQL . ' AS organization_id, snapshot_date' . $this->amountSums()
            . ' FROM budget_monthly_snapshots
             WHERE fiscal_year = ? AND ' . self::ORG_SCOPES_SQL . '
               AND ' . self::OWNER_SQL . ' IS NOT NULL
               AND plan_id IS NULL AND project_id IS NULL AND activity_id IS NULL
               AND expense_type_id IS NULL AND expense_item_id IS NULL
               AND (? IS NULL OR snapshot_date <= ?)' . $this->activeOrgSql(self::OWNER_SQL) . "{$scopeSql}
             GROUP BY " . self::OWNER_SQL . ', snapshot_date',
            array_merge([$fiscalYear, $asOfDate, $asOfDate], $scopeParams)
        );

        // Keep each organization's latest row per month.
        $perOrg = [];
        foreach ($rows as $row) {
            $month = self::monthOf((string) $row['snapshot_date']);
            if ($month === null) {
                continue;
            }
            $orgKey = (string) ($row['organization_id'] ?? -1);
            $current = $perOrg[$orgKey][$month] ?? null;
            if ($current === null || (string) $row['snapshot_date'] > (string) $current['snapshot_date']) {
                $perOrg[$orgKey][$month] = $row;
            }
        }

        // Fiscal months in Oct..Sep order: index 0 = Oct (month 10).
        $months = [];
        foreach ($perOrg as $orgRows) {
            foreach (array_keys($orgRows) as $month) {
                $months[$month] = ($month - self::FISCAL_START_MONTH + 12) % 12;
            }
        }
        asort($months);

        $series = [];
        foreach ($months as $month => $index) {
            $series[$month] = ['as_of_date' => ''];
            foreach (self::AMOUNT_COLUMNS as $column) {
                $series[$month][$column] = 0.0;
            }
            foreach ($perOrg as $orgRows) {
                $latest = null;
                $latestIndex = -1;
                foreach ($orgRows as $orgMonth => $row) {
                    $orgIndex = ($orgMonth - self::FISCAL_START_MONTH + 12) % 12;
                    if ($orgIndex <= $index && $orgIndex > $latestIndex) {
                        $latest = $row;
                        $latestIndex = $orgIndex;
                    }
                }
                if ($latest === null) {
                    continue;
                }
                foreach (self::AMOUNT_COLUMNS as $column) {
                    $val = $latest[$column] ?? 0;
                    $numStr = is_numeric((string) $val) && stripos((string) $val, 'e') === false
                        ? (string) $val
                        : number_format((float) $val, 2, '.', '');
                    $series[$month][$column] = (float) bcadd(
                        number_format((float) $series[$month][$column], 2, '.', ''),
                        $numStr,
                        2
                    );
                }
                $series[$month]['as_of_date'] = max($series[$month]['as_of_date'], (string) $latest['snapshot_date']);
            }
        }
        ksort($series);

        return $series;
    }

    /**
     * Every activity_item row for the year (all close-of-period dates) within
     * scope/asOfDate — the history the quarterly delta splits need.
     *
     * @param array{sql:string,params:array<int,mixed>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function activityRows(
        int $fiscalYear,
        ?int $orgId,
        ?array $scopeFilter = null,
        ?string $asOfDate = null,
    ): array {
        $sql = "SELECT organization_id, plan_id, project_id, activity_id,
                       expense_type_id, expense_item_id, snapshot_date"
            . $this->amountSelect()
            . " FROM budget_monthly_snapshots
              WHERE fiscal_year = ? AND snapshot_scope = 'activity_item'
                AND (? IS NULL OR snapshot_date <= ?)" . $this->activeOrgSql();
        $params = [$fiscalYear, $asOfDate, $asOfDate];
        if ($orgId !== null) {
            $sql .= " AND organization_id = ?";
            $params[] = $orgId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }

        return Database::query($sql, $params);
    }

    /**
     * Every dimensionless org-level row for the year (all close-of-period dates up to
     * asOfDate): what each owner holds itself, and what it moved to other units.
     *
     * Rows are not filtered by organization: which report of an owner is the latest
     * one can only be decided from all of its rows (see BudgetSnapshotViews).
     *
     * @return array<int,array<string,mixed>> amounts plus owner_id, unit_id (null = the
     *         report names no unit), unit_is_active and snapshot_date
     */
    public function orgLevelRows(int $fiscalYear, ?string $asOfDate = null): array
    {
        return Database::query(
            'SELECT ' . self::OWNER_SQL . ' AS owner_id, organization_id AS unit_id, snapshot_date,
                    (SELECT _u.is_active FROM organizations _u
                      WHERE _u.id = budget_monthly_snapshots.organization_id) AS unit_is_active'
            . $this->amountSelect()
            . ' FROM budget_monthly_snapshots
              WHERE fiscal_year = ? AND ' . self::ORG_SCOPES_SQL . '
                AND ' . self::OWNER_SQL . ' IS NOT NULL
                AND plan_id IS NULL AND project_id IS NULL AND activity_id IS NULL
                AND expense_type_id IS NULL AND expense_item_id IS NULL AND allocation_id IS NULL
                AND (? IS NULL OR snapshot_date <= ?)' . $this->activeOrgSql(self::OWNER_SQL),
            [$fiscalYear, $asOfDate, $asOfDate]
        );
    }

    /**
     * Grain keys of the persisted detail rows (DETAIL_SCOPES_SQL) of one fiscal year.
     *
     * @return list<array{grain_key:string,owner_id:int,snapshot_date:string}>
     */
    public function detailGrains(int $fiscalYear): array
    {
        return array_map(
            static fn (array $row): array => [
                'grain_key' => (string) $row['grain_key'],
                'owner_id' => (int) $row['owner_id'],
                'snapshot_date' => (string) $row['snapshot_date'],
            ],
            Database::query(
                'SELECT grain_key, ' . self::OWNER_SQL . ' AS owner_id, snapshot_date
                 FROM budget_monthly_snapshots
                 WHERE ' . self::DETAIL_SCOPES_SQL . ' AND fiscal_year = ?',
                [$fiscalYear]
            )
        );
    }

    /**
     * True when the year has money moved to other units that the caller may see, as the
     * owner or as the receiving unit; only then do the two report views differ.
     *
     * @param list<int>|null $orgIds
     */
    public function hasRecipients(int $fiscalYear, ?array $orgIds): bool
    {
        [$unitSql, $unitParams] = AccessScopeResolver::appendFilter($orgIds, 'organization_id');
        [$holderSql, $holderParams] = AccessScopeResolver::appendFilter($orgIds, 'holder_organization_id');
        $scopeSql = $orgIds === null ? '' : ' AND ((1=1' . $unitSql . ') OR (1=1' . $holderSql . '))';

        return Database::queryOne(
            "SELECT 1 AS found FROM budget_monthly_snapshots
             WHERE fiscal_year = ? AND snapshot_scope = 'transfer_recipient'"
            . $this->activeOrgSql('holder_organization_id') . "{$scopeSql}
             LIMIT 1",
            array_merge([$fiscalYear], $unitParams, $holderParams)
        ) !== null;
    }

    /** @param array<string,mixed> $row */
    public static function activityReadGrainKey(array $row): string
    {
        return implode('|', [
            $row['organization_id'] ?? -1,
            $row['plan_id'] ?? -1,
            $row['activity_id'] === null ? ($row['project_id'] ?? -1) : -1,
            $row['activity_id'] ?? -1,
            $row['expense_type_id'] ?? -1,
            $row['expense_item_id'] ?? -1,
        ]);
    }

    /**
     * Latest activity/expense-item snapshot per grain (activity_item scope).
     *
     * @param array{sql:string,params:array<int,mixed>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function latestActivityBreakdown(
        int $fiscalYear,
        ?int $orgId,
        ?array $scopeFilter = null,
        ?string $asOfDate = null,
    ): array {
        $latest = [];
        foreach ($this->activityRows($fiscalYear, $orgId, $scopeFilter, $asOfDate) as $row) {
            $grain = self::activityReadGrainKey($row);
            if (!isset($latest[$grain]) || (string) $row['snapshot_date'] > (string) $latest[$grain]['snapshot_date']) {
                $latest[$grain] = $row;
            }
        }

        $out = [];
        foreach ($latest as $row) {
            $item = [
                'organization_id' => isset($row['organization_id']) ? (int) $row['organization_id'] : null,
                'plan_id' => isset($row['plan_id']) ? (int) $row['plan_id'] : null,
                'project_id' => isset($row['project_id']) ? (int) $row['project_id'] : null,
                'activity_id' => isset($row['activity_id']) ? (int) $row['activity_id'] : null,
                'expense_type_id' => isset($row['expense_type_id']) ? (int) $row['expense_type_id'] : null,
                'expense_item_id' => isset($row['expense_item_id']) ? (int) $row['expense_item_id'] : null,
                'as_of_date' => (string) $row['snapshot_date'],
            ];
            foreach (self::AMOUNT_COLUMNS as $column) {
                $item[$column] = (float) ($row[$column] ?? 0);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Portable upsert over grain_key inside one transaction.
     *
     * Inserts are counted from a pre-query of existing grain keys inside the
     * transaction; MySQL reports rowCount 2 for an update and SQLite reports 1
     * for both, so updates = total rows - inserts.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array{inserted:int, updated:int}
     */
    public function upsertBatch(array $rows, string $batchId): array
    {
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        $isSqlite = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $columns = [
            'fiscal_year', 'snapshot_scope', 'organization_id', 'fiscal_month',
            'plan_id', 'project_id', 'activity_id', 'expense_type_id', 'expense_item_id',
            'holder_organization_id', 'transfer_channel', 'line_name', 'line_group',
            'snapshot_date', ...self::AMOUNT_COLUMNS,
            'import_batch_id', 'grain_key',
        ];
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

        $set = [];
        foreach ($columns as $column) {
            if ($column === 'grain_key') {
                continue;
            }
            $set[] = $isSqlite
                ? "{$column} = excluded.{$column}"
                : "{$column} = VALUES({$column})";
        }
        $conflict = $isSqlite
            ? 'ON CONFLICT(grain_key) DO UPDATE SET ' . implode(', ', $set)
            : 'ON DUPLICATE KEY UPDATE ' . implode(', ', $set);

        Database::beginTransaction();
        try {
            $keys = array_map(static fn (array $r): string => (string) $r['grain_key'], $rows);
            $existing = $this->existingGrainKeys($keys);
            $inserted = 0;

            foreach ($rows as $row) {
                $row['import_batch_id'] = $batchId;
                $params = [];
                foreach ($columns as $column) {
                    $params[] = $row[$column] ?? null;
                }
                Database::query(
                    "INSERT INTO budget_monthly_snapshots (" . implode(', ', $columns) . ")
                     VALUES ({$placeholders}) {$conflict}",
                    $params
                );
                if (!isset($existing[$row['grain_key']])) {
                    $inserted++;
                    $existing[$row['grain_key']] = true;
                }
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        return ['inserted' => $inserted, 'updated' => count($rows) - $inserted];
    }

    /**
     * Row-level diff of a candidate batch against persisted rows, one entry
     * per input row in order. Status is:
     *  - new: no persisted row for the grain
     *  - changed: persisted row exists and an amount or the line_group differs
     *  - unchanged: persisted row exists and all of them match
     *
     * One read per batch: fetch the persisted row for each candidate grain and
     * compare the amount columns with bc-scaled equality. The batch hash only
     * labels provenance; this compare is what makes a re-import a no-op even
     * when the row was last written by another batch with the same values.
     *
     * @param array<int,array<string,mixed>> $rows canonical candidate rows
     * @return list<array{status:string, changes:array<string,array{from:string,to:string}>}>
     */
    public function classifyBatch(array $rows): array
    {
        $rows = array_values($rows);
        if ($rows === []) {
            return [];
        }
        $keys = array_map(
            static fn (array $r): string => (string) ($r['grain_key'] ?? ''),
            $rows
        );
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        // net_budget is derived (received + returned + transfer), never a
        // persisted column, so it cannot diverge once the amounts match.
        $existing = Database::query(
            "SELECT grain_key, line_group" . $this->amountSelect()
            . " FROM budget_monthly_snapshots WHERE grain_key IN ({$placeholders})",
            $keys
        );
        $byGrain = [];
        foreach ($existing as $row) {
            $byGrain[(string) $row['grain_key']] = $row;
        }

        $out = [];
        foreach ($rows as $row) {
            $grain = (string) ($row['grain_key'] ?? '');
            if (!isset($byGrain[$grain])) {
                $out[] = ['status' => 'new', 'changes' => []];
                continue;
            }
            $persisted = $byGrain[$grain];
            $changes = [];
            foreach (self::AMOUNT_COLUMNS as $column) {
                $from = self::scale2($persisted[$column] ?? '0');
                $to = self::scale2($row[$column] ?? '0');
                if ($from !== $to) {
                    $changes[$column] = ['from' => $from, 'to' => $to];
                }
            }
            $group = (string) ($persisted['line_group'] ?? '');
            $newGroup = (string) ($row['line_group'] ?? '');
            if ($group !== $newGroup) {
                $changes['line_group'] = ['from' => $group, 'to' => $newGroup];
            }
            $out[] = ['status' => $changes === [] ? 'unchanged' : 'changed', 'changes' => $changes];
        }

        return $out;
    }

    /**
     * PR-03 rollback by batch id (content hash).
     *
     * The batch manifest (migration 114) recorded every row the batch wrote
     * together with its prior persisted values (empty = insert). Rollback
     * replays the manifest in reverse, but only while the live row still
     * hashes to the batch hash; a row edited after import carries different
     * values and is kept, so rollback never overwrites a later edit.
     * Restores priors for updated rows, deletes rows the batch inserted.
     *
     * ponytail: without migration 114 there is no manifest and rollback is
     * a reported no-op (skipped = labelled rows) rather than a guess.
     *
     * @return array{batch_id:string, deleted:int, skipped:int, restored:int}
     */
    public function rollbackBatch(string $batchId): array
    {
        $deleted = 0;
        $skipped = 0;
        $restored = 0;

        Database::beginTransaction();
        try {
            $manifest = $this->batchManifest($batchId);

            if ($manifest === []) {
                // No manifest for this batch (pre-114 import): count the
                // labelled rows as skipped so the caller sees nothing moved.
                $labelled = Database::queryOne(
                    'SELECT COUNT(*) AS n FROM budget_monthly_snapshots WHERE import_batch_id = ?',
                    [$batchId]
                );
                $skipped = (int) ($labelled['n'] ?? 0);
                Database::commit();

                return [
                    'batch_id' => $batchId,
                    'deleted' => 0,
                    'skipped' => $skipped,
                    'restored' => 0,
                ];
            }

            foreach ($manifest as $entry) {
                $grain = (string) ($entry['grain_key'] ?? '');
                $live = Database::queryOne(
                    'SELECT id, grain_key, organization_id, fiscal_year, snapshot_scope,
                            snapshot_date, plan_id, project_id, activity_id,
                            expense_type_id, expense_item_id' . $this->amountSelect() . '
                     FROM budget_monthly_snapshots WHERE grain_key = ?',
                    [$grain]
                );
                if ($live === null) {
                    // Already gone (deleted by hand): nothing to roll back.
                    $skipped++;
                    continue;
                }
                if (!self::rowMatchesImported($live, $entry['imported'])) {
                    // Edited after import: keep the later edit.
                    $skipped++;
                    continue;
                }
                $prior = is_array($entry['prior'] ?? null) ? $entry['prior'] : null;
                if ($prior === null) {
                    Database::query(
                        'DELETE FROM budget_monthly_snapshots WHERE grain_key = ?',
                        [$grain]
                    );
                    $deleted++;
                    continue;
                }
                $this->restorePrior($prior);
                $restored++;
            }

            Database::query(
                'DELETE FROM budget_snapshot_batches WHERE import_batch_id = ?',
                [$batchId]
            );
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        return [
            'batch_id' => $batchId,
            'deleted' => $deleted,
            'skipped' => $skipped,
            'restored' => $restored,
        ];
    }

    /**
     * The batch manifest recorded at import time (migration 114): one entry
     * per grain with the imported row and its prior persisted values (null
     * prior = the batch inserted this grain). Empty when the table does not
     * exist yet.
     *
     * @return list<array{grain_key:string, imported:array<string,mixed>, prior:?array<string,mixed>}>
     */
    private function batchManifest(string $batchId): array
    {
        try {
            $rows = Database::query(
                'SELECT grain_key, imported_json, prior_json
                 FROM budget_snapshot_batches WHERE import_batch_id = ? ORDER BY grain_key',
                [$batchId]
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $imported = json_decode((string) ($row['imported_json'] ?? ''), true);
            $priorRaw = $row['prior_json'] ?? null;
            $prior = ($priorRaw === null || $priorRaw === '')
                ? null
                : json_decode((string) $priorRaw, true);
            $out[] = [
                'grain_key' => (string) ($row['grain_key'] ?? ''),
                'imported' => is_array($imported) ? $imported : [],
                'prior' => is_array($prior) ? $prior : null,
            ];
        }

        return $out;
    }

    /**
     * PR-03 rollback guard: true when the live row still holds exactly the
     * values this batch imported. Any later edit changes an amount, so the
     * grain is skipped and the newer value survives. Compared per column
     * with bc-scaled equality — no whole-batch hash re-derivation.
     *
     * @param array<string,mixed> $live persisted row
     * @param array<string,mixed> $imported imported row from the manifest
     */
    private static function rowMatchesImported(array $live, array $imported): bool
    {
        foreach (self::AMOUNT_COLUMNS as $column) {
            if (self::scale2($live[$column] ?? '0') !== self::scale2($imported[$column] ?? '0')) {
                return false;
            }
        }

        return true;
    }

    private static function scale2(mixed $value): string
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
     * Record the batch manifest (migration 114) inside the import
     * transaction: every row this batch wrote, plus the values it replaced
     * (null prior = insert) so rollback can restore them. A missing table
     * (pre-114) skips the manifest; rollback then reports a no-op.
     *
     * @param array<int,array<string,mixed>> $rows imported (canonical) rows
     * @param array<string,array<string,mixed>|null> $priors grain => prior row or null
     */
    public function recordBatchManifest(string $batchId, array $rows, array $priors): void
    {
        try {
            foreach ($rows as $row) {
                $grain = (string) ($row['grain_key'] ?? '');
                $prior = $priors[$grain] ?? null;
                Database::query(
                    'INSERT INTO budget_snapshot_batches
                        (import_batch_id, grain_key, imported_json, prior_json)
                     VALUES (?, ?, ?, ?)',
                    [
                        $batchId,
                        $grain,
                        json_encode($row),
                        $prior === null ? null : json_encode($prior),
                    ]
                );
            }
        } catch (\Throwable) {
            // ponytail: pre-114 databases have no manifest table; the import
            // itself must still succeed, rollback degrades to a no-op.
        }
    }

    /**
     * Persisted rows for the given grains, keyed by grain_key. Used by the
     * service to capture priors before an upsert overwrites them.
     *
     * @param list<string> $grainKeys
     * @return array<string,array<string,mixed>>
     */
    public function rowsByGrain(array $grainKeys): array
    {
        if ($grainKeys === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($grainKeys), '?'));
        $rows = Database::query(
            "SELECT grain_key, line_group" . $this->amountSelect()
            . " FROM budget_monthly_snapshots WHERE grain_key IN ({$placeholders})",
            $grainKeys
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['grain_key']] = $row;
        }

        return $out;
    }

    /** @param array<string,mixed> $prior */
    private function restorePrior(array $prior): void
    {
        $sets = [];
        $params = [];
        foreach (self::AMOUNT_COLUMNS as $column) {
            $sets[] = "{$column} = ?";
            // A batch recorded before act_returned existed has no value for it.
            $params[] = $prior[$column] ?? ($column === 'act_returned' ? '0.00' : null);
        }
        // A batch recorded before line_group existed changed no group.
        if (array_key_exists('line_group', $prior)) {
            $sets[] = 'line_group = ?';
            $params[] = $prior['line_group'];
        }
        $params[] = $prior['grain_key'] ?? null;
        Database::query(
            'UPDATE budget_monthly_snapshots SET ' . implode(', ', $sets) . ' WHERE grain_key = ?',
            $params
        );
    }

    /**
     * @param list<string> $keys
     * @return array<string,true>
     */
    private function existingGrainKeys(array $keys): array
    {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $rows = Database::query(
            "SELECT grain_key FROM budget_monthly_snapshots WHERE grain_key IN ({$placeholders})",
            $keys
        );
        $found = [];
        foreach ($rows as $row) {
            $found[(string) $row['grain_key']] = true;
        }

        return $found;
    }

    /**
     * Which of the given org ids exist, as an id => true map (one query).
     *
     * @param list<int> $organizationIds
     * @return array<int,true>
     */
    public function existingOrganizationIds(array $organizationIds): array
    {
        $organizationIds = array_values(array_filter(
            array_map('intval', $organizationIds),
            static fn (int $id): bool => $id > 0
        ));
        if ($organizationIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($organizationIds), '?'));
        $rows = Database::query(
            "SELECT id FROM organizations WHERE id IN ({$placeholders})",
            $organizationIds
        );
        $found = [];
        foreach ($rows as $row) {
            $found[(int) $row['id']] = true;
        }

        return $found;
    }

    /** Select fragment for the summed amount columns, aliased as plain names. */
    private function amountSums(): string
    {
        return implode('', array_map(
            static fn (string $column): string => ", COALESCE(SUM({$column}), 0) AS {$column}",
            self::AMOUNT_COLUMNS
        ));
    }

    /** Select fragment for the amount columns, aliased as plain names. */
    private function amountSelect(): string
    {
        return ', ' . implode(', ', self::AMOUNT_COLUMNS);
    }

    /**
     * Integer month of a 'YYYY-MM-DD' string, or null when it cannot be read.
     * Single implementation shared with the snapshot DTO and the
     * budget-execution builder (thermo Q6); the copy in the builder lacked
     * the 1..12 range check the other two had.
     */
    public static function monthOf(string $date): ?int
    {
        if (preg_match('/^\d{4}-(\d{2})-\d{2}$/', $date, $m) !== 1) {
            return null;
        }
        $month = (int) $m[1];

        return $month >= 1 && $month <= 12 ? $month : null;
    }

}
