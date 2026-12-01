<?php

declare(strict_types=1);

use App\Helpers\FiscalCode;

const FISCAL_PREFLIGHT_REASON_MESSAGES = [
    'SOURCE_DUPLICATE' => 'รหัสซ้ำในไฟล์ต้นทาง',
    'ORPHAN_CHILD' => 'ไม่พบรหัสแม่ active ในไฟล์หรือฐานข้อมูล',
    'ALREADY_EXISTS_IN_DB' => 'รหัสมีอยู่แล้วในฐานข้อมูล',
    'INVALID_CODE' => 'รูปแบบรหัสไม่ถูกต้อง',
    'MISSING_NAME' => 'ไม่มีชื่อในแถว',
    'INACTIVE_PARENT' => 'รหัสแม่ในไฟล์ไม่ active',
    'UNSUPPORTED_EXPENSE_CATEGORY' => 'หมวดหมู่รหัสงบประมาณไม่ถูกต้อง',
    'ACTIVITY_CONFLICT' => 'รหัสกิจกรรมในปีนี้มีชื่อต่างจากไฟล์ต้นทาง',
    'FISCAL_YEAR_MISMATCH' => 'ปีงบประมาณของไฟล์ไม่ตรงกับปีที่เลือก',
];

const FISCAL_IMPORT_EXIT_OK = 0;
const FISCAL_IMPORT_EXIT_USAGE = 1;
const FISCAL_IMPORT_EXIT_VALIDATION = 2;
const FISCAL_IMPORT_EXIT_PARTIAL = 3;
const FISCAL_IMPORT_EXIT_ROLLBACK = 4;

/**
 * Decide every row once. Dry-run and write consume this same result.
 *
 * Parent policy: an active parent already in the DB is accepted; a parent in
 * the file is also accepted. An inactive parent is never used.
 *
 * @param list<array<string,mixed>> $rows
 * @param array{categories?: array<string,array{id:int,is_active:bool}>, activities?: array<string,array{name_th:string,fiscal_year:int,is_active:bool,deleted_at:?string}>} $context
 * @param array<string,mixed> $config
 * @return array{source: array<string,mixed>, summary: array<string,mixed>, planned_rows: list<array<string,mixed>>, findings: list<array<string,mixed>>}
 */
function buildFiscalImportDecisions(array $rows, array $context, array $config): array
{
    $categories = $context['categories'] ?? [];
    $activities = $context['activities'] ?? [];
    $year = (int) ($config['fiscal_year'] ?? 0);
    $source = [
        'fiscal_year' => $year,
        'budget_file' => (string) ($config['budget_file'] ?? ''),
        'budget_sheet' => (string) ($config['budget_sheet'] ?? ''),
        'activity_file' => (string) ($config['activity_file'] ?? ''),
        'activity_sheet' => (string) ($config['activity_sheet'] ?? ''),
    ];

    $parentsFromFile = [];
    foreach ($rows as $row) {
        if (($row['kind'] ?? '') === 'parent' && ($row['reason_code'] ?? null) === null) {
            $parentsFromFile[(string) ($row['code'] ?? '')] = true;
        }
    }

    $plannedRows = [];
    $findings = [];

    foreach ($rows as $row) {
        $kind = (string) ($row['kind'] ?? '');
        $code = (string) ($row['code'] ?? '');
        $reason = $row['reason_code'] ?? null;

        // Orphan is a decision about the DB + file parent set, not a parser fact.
        // Recompute it here as part of the single shared decision set.
        if ($reason === 'ORPHAN_CHILD') {
            $reason = null;
        }

        if (!is_string($reason) || $reason === '') {
            $reason = fiscalImportRowDecisionReason($row, $kind, $code, $categories, $activities, $parentsFromFile, $year);
        }

        if (is_string($reason) && $reason !== '') {
            $findings[] = fiscalImportPreflightFinding($row, $reason);
            continue;
        }

        $planned = [
            'kind' => $kind,
            'code' => $code,
            'name' => (string) ($row['name'] ?? ''),
            'source_file' => (string) ($row['source_file'] ?? ''),
            'source_sheet' => (string) ($row['source_sheet'] ?? ''),
            'row_number' => (int) ($row['row_number'] ?? 0),
            'action' => 'insert',
            'reason_code' => isset($categories[$code]) || isset($activities[$code])
                ? 'ALREADY_EXISTS_IN_DB'
                : null,
        ];
        if (isset($categories[$code])) {
            $planned['action'] = 'skip';
        }
        if (isset($activities[$code])) {
            $planned['action'] = 'skip';
        }
        if ($kind === 'child') {
            $parentCode = FiscalCode::parent13($code);
            $planned['parent_code'] = $parentCode;
            $planned['parent_id'] = $categories[$parentCode]['id'] ?? null;
        }
        if ($kind === 'activity') {
            $planned['fiscal_year'] = $year;
        }
        $plannedRows[] = $planned;
    }

    $counts = array_fill_keys(array_keys(FISCAL_PREFLIGHT_REASON_MESSAGES), 0);
    foreach ($findings as $finding) {
        $reason = (string) $finding['reason_code'];
        $counts[$reason] = ($counts[$reason] ?? 0) + 1;
    }

    return [
        'source' => $source,
        'summary' => [
            'source_rows' => count($rows),
            'planned_new_rows' => count(array_filter($plannedRows, static fn (array $row): bool => $row['action'] === 'insert')),
            'finding_count' => count($findings),
            'finding_counts' => $counts,
        ],
        'planned_rows' => $plannedRows,
        'findings' => $findings,
    ];
}

/**
 * @param array<string,mixed> $row
 * @param array<string,array{id:int,is_active:bool}> $categories
 * @param array<string,array{name_th:string,fiscal_year:int,is_active:bool,deleted_at:?string}> $activities
 * @param array<string,bool> $parentsFromFile
 */
function fiscalImportRowDecisionReason(
    array $row,
    string $kind,
    string $code,
    array $categories,
    array $activities,
    array $parentsFromFile,
    int $year
): ?string {
    if ($code === '') {
        return 'INVALID_CODE';
    }
    if ($kind === 'child' && !FiscalCode::isValidExpenseCategory($code)) {
        return 'UNSUPPORTED_EXPENSE_CATEGORY';
    }
    if (isset($categories[$code]) || ($kind !== 'activity' && isset($activities[$code]))) {
        return null;
    }
    if ($kind === 'parent' || $kind === 'child') {
        if (isset($categories[$code])) {
            return null;
        }
        if ($kind === 'child') {
            $parentCode = FiscalCode::parent13($code);
            if (isset($categories[$parentCode]) && !$categories[$parentCode]['is_active']) {
                return 'INACTIVE_PARENT';
            }
            if (!isset($parentsFromFile[$parentCode]) && !isset($categories[$parentCode])) {
                return 'ORPHAN_CHILD';
            }
        }
    }
    if ($kind === 'activity') {
        $existing = $activities[$code] ?? null;
        if ($existing !== null) {
            if ((int) $existing['fiscal_year'] !== $year) {
                return null;
            }
            if (($existing['name_th'] ?? '') !== (string) ($row['name'] ?? '')) {
                return 'ACTIVITY_CONFLICT';
            }
        }
    }

    return null;
}

/**
 * Build a legacy preflight report from parsed source rows.
 *
 * @param list<array<string,mixed>> $rows
 * @param array<string,int> $existingCategoryCodes
 * @param array<string,int> $existingActivityCodes
 * @param array<string,mixed> $config
 * @return array{source: array<string,mixed>, summary: array<string,mixed>, planned_rows: list<array<string,mixed>>, findings: list<array<string,mixed>>}
 */
function buildFiscalImportPreflightReport(
    array $rows,
    array $existingCategoryCodes,
    array $existingActivityCodes,
    array $config
): array {
    $categories = [];
    foreach ($existingCategoryCodes as $code => $id) {
        $categories[(string) $code] = ['id' => (int) $id, 'is_active' => true];
    }
    $activities = [];
    foreach ($existingActivityCodes as $code => $ignored) {
        $activities[(string) $code] = [
            'name_th' => '',
            'fiscal_year' => (int) ($config['fiscal_year'] ?? 0),
            'is_active' => true,
            'deleted_at' => null,
        ];
    }

    // ponytail: legacy adapter kept for the existing preflight test only;
    // importer and new tests call buildFiscalImportDecisions() directly.
    return buildFiscalImportDecisions($rows, ['categories' => $categories, 'activities' => $activities], $config);
}

/**
 * @param array{parents_written:int, children_written:int, activities_written:int, categories_skipped:int, activities_skipped:int, errors:int, findings?:list<array<string,mixed>>} $stats
 */
function buildFiscalImportSummary(array $stats): string
{
    $written = sprintf(
        'Written %d parents, %d children, %d activities.',
        $stats['parents_written'],
        $stats['children_written'],
        $stats['activities_written']
    );
    $sourceRows = $stats['parents_written'] + $stats['children_written']
        + $stats['activities_written'] + $stats['categories_skipped']
        + $stats['activities_skipped'] + $stats['errors'];
    $header = $stats['errors'] === 0
        ? 'IMPORT COMPLETE: '
        : 'PARTIAL IMPORT: ';
    $summary = $header . $written . sprintf(' Read %d source rows.', $sourceRows);
    foreach ($stats['findings'] ?? [] as $finding) {
        $summary .= sprintf(
            ' [ERROR] %s %s row %d: %s',
            $finding['reason_code'],
            $finding['code'],
            $finding['row_number'],
            $finding['message']
        );
    }

    return $summary;
}

/**
 * Find active activities for one fiscal year, keyed by activity code.
 *
 * @param \PDO $pdo
 * @param list<string> $codes
 * @return array<string,array{name_th:string,fiscal_year:int,is_active:bool,deleted_at:?string}>
 */
/**
 * Expand lookup keys with the 13-digit parent of every 20-digit child, so a
 * parent that exists only in the database is included in the context.
 *
 * @param list<string> $parents
 * @param list<string> $children
 * @return list<string>
 */
function categoryContextCodes(array $parents, array $children): array
{
    $codes = array_merge($parents, $children);
    foreach ($children as $code) {
        if (strlen($code) === 20) {
            $codes[] = substr($code, 0, 13);
        }
    }

    return array_values(array_unique($codes));
}

/**
 * Category facts for the shared decision set. Active existing parents are reused.
 *
 * @param list<string> $codes
 * @return array<string,array{id:int,is_active:bool}>
 */
function existingCategoryContext(\PDO $pdo, array $codes): array
{
    if ($codes === []) {
        return [];
    }

    $found = [];
    foreach (array_chunk($codes, 500) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $pdo->prepare(
            "SELECT fiscal_code, id, is_active FROM budget_categories WHERE fiscal_code IN ({$marks})"
        );
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $found[(string) $row['fiscal_code']] = [
                'id' => (int) $row['id'],
                'is_active' => (bool) $row['is_active'],
            ];
        }
    }

    return $found;
}

function findExistingActivities(\PDO $pdo, array $codes, int $fiscalYear): array
{
    if ($codes === []) {
        return [];
    }

    $found = [];
    foreach (array_chunk($codes, 500) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $pdo->prepare(
            "SELECT activity_code, name_th, fiscal_year, is_active, deleted_at
             FROM plans WHERE activity_code IN ({$marks}) AND fiscal_year = ?
             AND is_active = 1 AND deleted_at IS NULL"
        );
        $stmt->execute([...$chunk, $fiscalYear]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $found[(string) $row['activity_code']] = [
                'name_th' => (string) $row['name_th'],
                'fiscal_year' => (int) $row['fiscal_year'],
                'is_active' => (bool) $row['is_active'],
                'deleted_at' => $row['deleted_at'] === null ? null : (string) $row['deleted_at'],
            ];
        }
    }

    return $found;
}

/**
 * @param array{name_th:string,fiscal_year:int,is_active:bool,deleted_at:?string} $existing
 */
function fiscalActivityDecision(string $sourceName, array $existing): string
{
    return $sourceName === $existing['name_th'] ? 'skip' : 'ACTIVITY_CONFLICT';
}

/**
 * Describe one row-level finding.
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function fiscalImportPreflightFinding(array $row, string $reasonCode): array
{
    return [
        'reason_code' => $reasonCode,
        'message' => FISCAL_PREFLIGHT_REASON_MESSAGES[$reasonCode] ?? $reasonCode,
        'kind' => (string) ($row['kind'] ?? ''),
        'code' => (string) ($row['code'] ?? ''),
        'name' => (string) ($row['name'] ?? ''),
        'source_file' => (string) ($row['source_file'] ?? ''),
        'source_sheet' => (string) ($row['source_sheet'] ?? ''),
        'row_number' => (int) ($row['row_number'] ?? 0),
    ];
}
