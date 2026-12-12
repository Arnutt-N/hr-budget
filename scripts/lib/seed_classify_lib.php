<?php

declare(strict_types=1);

/**
 * Seed classification library (PR-02 / R02, dry-run only).
 *
 * Splits seed/demo rows from reference rows without touching any database:
 *   real     explicit production/reference origin and no test evidence
 *   test     demo/mock/e2e/test marker, test origin, or dev-only email domain
 *   pending  unknown or conflicting origin; a human decides, never a guess
 *
 * A zero amount is never test evidence (PRD R02: ห้ามตัดรายการเพราะยอดเป็นศูนย์).
 * Frozen archive tables (budgets, budget_allocations, budget_records) are
 * never classified here; the registry builder reports them as skipped.
 */

const SEED_FROZEN_TABLES = ['budgets', 'budget_allocations', 'budget_records'];

const SEED_ORIGIN_KEYS = ['origin', 'source', 'seed_kind', 'seed_source', 'data_source', 'data_origin'];
const SEED_TEST_ORIGINS = ['test', 'demo', 'mock', 'e2e', 'seed_test', 'test_seed', 'sample', 'fixture'];
const SEED_REAL_ORIGINS = ['production', 'prod', 'real', 'official', 'live', 'reference'];

/** Marker as its own token, so "Latest" / "contest" never fire. */
const SEED_TEST_MARKER_PATTERN = '/(^|[^a-z0-9])(demo|mock|e2e|test)([^a-z0-9]|$)/i';
const SEED_TEST_MARKER_THAI = ['ทดสอบ', 'สาธิต', 'จำลอง'];

/**
 * Classify one seed row.
 *
 * @param array<string,mixed> $row column => raw value (strings from SQL dumps)
 * @return array{class:string,reason:string}
 */
function seedClassifyRow(array $row): array
{
    $explicit = seedExplicitClass($row);
    if ($explicit !== null) {
        return ['class' => $explicit, 'reason' => 'explicit_classification'];
    }

    $origin = seedOriginValue($row);
    $isTestOrigin = $origin !== null && in_array($origin, SEED_TEST_ORIGINS, true);
    $isRealOrigin = $origin !== null && in_array($origin, SEED_REAL_ORIGINS, true);
    $marker = seedTestMarkerInRow($row);
    $testEmail = seedHasTestEmailDomain($row);

    if (($isTestOrigin || $marker !== null || $testEmail) && $isRealOrigin) {
        return ['class' => 'pending', 'reason' => 'conflicting_evidence'];
    }
    if ($marker !== null) {
        return ['class' => 'test', 'reason' => 'test_marker:' . $marker];
    }
    if ($testEmail) {
        return ['class' => 'test', 'reason' => 'test_email_domain'];
    }
    if ($isTestOrigin) {
        return ['class' => 'test', 'reason' => 'test_origin'];
    }
    if ($isRealOrigin) {
        return ['class' => 'real', 'reason' => 'real_origin'];
    }
    return [
        'class' => 'pending',
        'reason' => $origin === null ? 'unknown_origin' : 'unrecognized_origin',
    ];
}

function seedExplicitClass(array $row): ?string
{
    foreach (['classification', 'seed_class'] as $key) {
        $value = $row[$key] ?? null;
        if (is_string($value) && in_array(strtolower(trim($value)), ['real', 'test', 'pending'], true)) {
            return strtolower(trim($value));
        }
    }
    return null;
}

/** First recognized origin-ish field, normalized; null when absent/empty. */
function seedOriginValue(array $row): ?string
{
    foreach (SEED_ORIGIN_KEYS as $key) {
        $value = $row[$key] ?? null;
        if (is_string($value) && trim($value) !== '') {
            return strtolower(trim($value));
        }
    }
    return null;
}

/** Matched marker token (e.g. "e2e", "ทดสอบ"), or null when no test marker. */
function seedTestMarkerInRow(array $row): ?string
{
    foreach (seedScannableStrings($row) as $value) {
        if (preg_match(SEED_TEST_MARKER_PATTERN, $value, $m) === 1) {
            return strtolower($m[2]);
        }
        foreach (SEED_TEST_MARKER_THAI as $thai) {
            if (str_contains($value, $thai)) {
                return $thai;
            }
        }
    }
    return null;
}

function seedHasTestEmailDomain(array $row): bool
{
    foreach (seedScannableStrings($row) as $value) {
        if (preg_match('/@([a-z0-9.-]+\.(local|example))(\b|:)/i', $value) === 1) {
            return true;
        }
    }
    return false;
}

/**
 * String values worth marker-scanning. Origin/classification fields are
 * handled separately; credential-ish fields are never scanned.
 *
 * @return list<string>
 */
function seedScannableStrings(array $row): array
{
    $skip = array_merge(SEED_ORIGIN_KEYS, ['classification', 'seed_class', 'id']);
    $values = [];
    foreach ($row as $key => $value) {
        if (!is_string($value) || in_array($key, $skip, true)) {
            continue;
        }
        if (preg_match('/pass|secret|token|credential|api[_-]?key/i', (string) $key) === 1) {
            continue;
        }
        $values[] = $value;
    }
    return $values;
}

/**
 * Build the classification registry: counts per class per table plus the
 * reversible id list per class. Frozen tables are skipped, never classified.
 *
 * @param array<string,list<array<string,mixed>>> $rowsByTable
 * @return array{tables:array<string,array{counts:array<string,int>,ids:array<string,list<mixed>>}>,total:array<string,int>,skipped_frozen:list<string>}
 */
function seedBuildRegistry(array $rowsByTable): array
{
    $tables = [];
    $total = ['real' => 0, 'test' => 0, 'pending' => 0];
    $skippedFrozen = [];

    foreach ($rowsByTable as $table => $rows) {
        if (in_array($table, SEED_FROZEN_TABLES, true)) {
            $skippedFrozen[] = $table;
            continue;
        }
        $counts = ['real' => 0, 'test' => 0, 'pending' => 0];
        $ids = ['real' => [], 'test' => [], 'pending' => []];
        foreach ($rows as $row) {
            $class = seedClassifyRow($row)['class'];
            $counts[$class]++;
            $total[$class]++;
            if (array_key_exists('id', $row) && $row['id'] !== null && $row['id'] !== '') {
                $ids[$class][] = seedNormalizeId($row['id']);
            }
        }
        $tables[$table] = ['counts' => $counts, 'ids' => $ids];
    }

    return ['tables' => $tables, 'total' => $total, 'skipped_frozen' => $skippedFrozen];
}

function seedNormalizeId(mixed $id): mixed
{
    if (is_string($id) && preg_match('/^-?\d+$/', trim($id)) === 1) {
        return (int) trim($id);
    }
    return is_scalar($id) ? $id : (string) $id;
}

/**
 * Manifest entries not yet applied, in manifest order. Pure report: this
 * helper never writes a ledger (112/113 included when missing).
 *
 * @param list<string> $manifest
 * @param list<string> $applied
 * @return list<string>
 */
function seedMigrationLedgerMissing(array $manifest, array $applied): array
{
    $appliedSet = [];
    foreach ($applied as $entry) {
        $entry = trim((string) $entry);
        if ($entry !== '' && !str_starts_with($entry, '#')) {
            $appliedSet[$entry] = true;
        }
    }
    $missing = [];
    foreach ($manifest as $entry) {
        $entry = trim((string) $entry);
        if ($entry === '' || str_starts_with($entry, '#')) {
            continue;
        }
        if (!isset($appliedSet[$entry])) {
            $missing[] = $entry;
        }
    }
    return $missing;
}

/**
 * Read seed rows from a SQL dump: table => list of column => raw value.
 * Reuses the PR-01 parsers when present; minimal local reader otherwise.
 *
 * @return array<string,list<array<string,string>>>
 */
function seedRowsFromSql(string $sql): array
{
    $repairLib = __DIR__ . '/thai_repair_plan_lib.php';
    if (is_file($repairLib)) {
        require_once $repairLib;
    }
    if (function_exists('parseSeedSchema') && function_exists('parseSeedInserts')) {
        $schema = parseSeedSchema($sql);
        $byId = parseSeedInserts($sql, $schema);
        $rows = [];
        foreach ($byId as $table => $rowsById) {
            $rows[$table] = array_values($rowsById);
        }
        return $rows;
    }
    return seedFallbackRowsFromSql($sql);
}

/** @return array<string,list<array{name:string,type:string}>> */
function seedFallbackSchema(string $sql): array
{
    $schema = [];
    preg_match_all(
        '/CREATE TABLE `(\w+)` \((.*?)\)(?:\s+ENGINE|\s*;|\s*\nCREATE TABLE|\s*$)/s',
        $sql,
        $matches,
        PREG_SET_ORDER
    );
    foreach ($matches as $match) {
        $columns = [];
        foreach (preg_split('/\r?\n/', $match[2]) ?: [] as $line) {
            if (preg_match('/^\s*`(\w+)`\s+(\S+)/', $line, $col) === 1) {
                $columns[] = ['name' => $col[1], 'type' => $col[2]];
            }
        }
        $schema[$match[1]] = $columns;
    }
    return $schema;
}

/**
 * Minimal INSERT reader for dumps without the PR-01 library.
 *
 * @return array<string,list<array<string,string>>>
 */
function seedFallbackRowsFromSql(string $sql): array
{
    $schema = seedFallbackSchema($sql);
    $rows = [];
    preg_match_all(
        '/INSERT INTO `(\w+)`\s*(?:\(([^)]*)\))?\s*VALUES\s+(.*?);\s*(?:\n|$)/s',
        $sql,
        $matches,
        PREG_SET_ORDER
    );
    foreach ($matches as $match) {
        $table = $match[1];
        $names = [];
        if (trim($match[2] ?? '') !== '') {
            preg_match_all('/`(\w+)`/', $match[2], $cols);
            $names = $cols[1];
        } else {
            $names = array_column($schema[$table] ?? [], 'name');
        }
        if ($names === [] || !in_array('id', $names, true)) {
            continue;
        }
        foreach (seedSplitSqlTuples($match[3]) as $tuple) {
            $values = seedParseSqlTupleValues($tuple);
            if (count($values) !== count($names)) {
                continue;
            }
            $row = [];
            foreach ($names as $index => $name) {
                $row[$name] = seedSqlTokenValue($values[$index]);
            }
            $rows[$table][] = $row;
        }
    }
    return $rows;
}

/** Raw token comparison key: strings lose quotes, numbers stay textual. */
function seedSqlTokenValue(string $token): string
{
    $token = trim($token);
    if (strlen($token) >= 2 && $token[0] === "'" && $token[strlen($token) - 1] === "'") {
        $inner = substr($token, 1, -1);
        return str_replace(['\\\'', "''"], ["'", "'"], $inner);
    }
    return $token;
}

/** Split a VALUES tuple list on top-level commas, respecting quotes. */
function seedSplitSqlTuples(string $values): array
{
    $tuples = [];
    $depth = 0;
    $inString = false;
    $start = null;
    for ($i = 0, $len = strlen($values); $i < $len; $i++) {
        $ch = $values[$i];
        if ($inString) {
            if ($ch === '\\') {
                $i++;
            } elseif ($ch === "'") {
                if (($values[$i + 1] ?? '') === "'") {
                    $i++;
                } else {
                    $inString = false;
                }
            }
            continue;
        }
        if ($ch === "'") {
            $inString = true;
        } elseif ($ch === '(') {
            if ($depth === 0) {
                $start = $i;
            }
            $depth++;
        } elseif ($ch === ')') {
            $depth--;
            if ($depth === 0 && $start !== null) {
                $tuples[] = substr($values, $start, $i - $start + 1);
                $start = null;
            }
        }
    }
    return $tuples;
}

/** Split one tuple body on top-level commas; unquote string literals. */
function seedParseSqlTupleValues(string $tuple): array
{
    $body = substr($tuple, 1, -1);
    $values = [];
    $inString = false;
    $current = '';
    for ($i = 0, $len = strlen($body); $i < $len; $i++) {
        $ch = $body[$i];
        if ($inString) {
            if ($ch === '\\' && $i + 1 < $len) {
                $current .= $body[++$i];
            } elseif ($ch === "'") {
                if (($body[$i + 1] ?? '') === "'") {
                    $current .= "'";
                    $i++;
                } else {
                    $inString = false;
                }
            } else {
                $current .= $ch;
            }
            continue;
        }
        if ($ch === "'") {
            $inString = true;
        } elseif ($ch === ',') {
            $values[] = trim($current);
            $current = '';
        } else {
            $current .= $ch;
        }
    }
    $values[] = trim($current);
    return $values;
}
