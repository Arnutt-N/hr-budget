<?php

declare(strict_types=1);

// thaiTextIsCorrupted() lives here so static analysis sees one file.
require_once __DIR__ . '/thai_text_audit_lib.php';

/**
 * Thai repair planner (Phase 1 / R01, dry-run only).
 *
 * Compares a corrupted seed SQL dump against a clean reference dump by
 * primary key + match keys, and decides per text cell:
 *   repair    unique clean value, only non-? bytes differ
 *   skip      already clean, or no clean row
 *   ambiguous multiple clean candidates, or clean value itself tainted
 *   conflict  non-text columns of the matched row differ (row drifted)
 *   truncated clean value longer than the corrupted stored value
 *
 * Matching never guesses from length or id alone: a repair needs the same
 * id, the same match-key values (when keys are configured), and a value
 * equal everywhere the corrupted cell is not '?'.
 */

const THAI_REPAIR_TEXT_TYPES = ['varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext'];

/** Base type of a MySQL column definition, e.g. 'varchar(500)' -> 'varchar'. */
function thaiRepairBaseType(string $type): string
{
    $type = rtrim(trim($type), ',');
    $paren = strpos($type, '(');
    return strtolower($paren === false ? $type : substr($type, 0, $paren));
}

/**
 * Parse CREATE TABLE column definitions in declaration order.
 *
 * @return array<string,list<array{name:string,type:string}>>
 */
function parseSeedSchema(string $sql): array
{
    $schema = [];
    // ENGINE suffix is optional in hand-edited dumps; without it a
    // non-greedy match would swallow the next table (review finding 7).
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

/** Split a VALUES tuple list on top-level commas, respecting quotes. */
function splitSqlTuples(string $values): array
{
    $tuples = [];
    $depth = 0;
    $inString = false;
    $start = null;
    $length = strlen($values);
    for ($i = 0; $i < $length; $i++) {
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
function parseSqlTupleValues(string $tuple): array
{
    $body = substr($tuple, 1, -1);
    $values = [];
    $inString = false;
    $quoted = false;
    $current = '';
    $length = strlen($body);
    for ($i = 0; $i < $length; $i++) {
        $ch = $body[$i];
        if ($inString) {
            if ($ch === '\\' && $i + 1 < $length) {
                $next = $body[++$i];
                // mysqldump escapes; any other escaped byte stands for itself.
                $current .= ['0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a"][$next] ?? $next;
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
            $quoted = true;
            $current = ltrim($current);
        } elseif ($ch === ',') {
            $values[] = $quoted ? $current : trim($current);
            $current = '';
            $quoted = false;
        } elseif (!$quoted || !ctype_space($ch)) {
            $current .= $ch;
        }
    }
    $values[] = $quoted ? $current : trim($current);
    return $values;
}

/** Raw token comparison key: strings lose quotes, numbers stay textual. */
function sqlTokenValue(string $token): string
{
    // parseSqlTupleValues already unquotes. Trimming here would drop spaces
    // that belong to the stored text.
    if (strlen($token) >= 2 && $token[0] === "'" && $token[strlen($token) - 1] === "'") {
        $inner = substr($token, 1, -1);
        return str_replace(['\\\'', "''"], ["'", "'"], $inner);
    }
    return $token;
}

/**
 * Parse INSERT statements into rows keyed by table and id token.
 *
 * @param array<string,list<array{name:string,type:string}>> $schema
 * @return array<string,array<string,array<string,string>>> table => id => column => raw value
 */
function parseSeedInserts(string $sql, array $schema): array
{
    $rows = [];
    // Optional column list: mysqldump emits `INSERT INTO `t` VALUES ...`
    // for most tables but `INSERT INTO `t` (`id`, ...) VALUES ...` for
    // `folders`. Column-list order wins over schema order (finding 4).
    preg_match_all(
        '/INSERT INTO `(\w+)`\s*(?:\(([^)]*)\))?\s*VALUES\s+(.*?);\s*(?:\n|$)/s',
        $sql,
        $matches,
        PREG_SET_ORDER
    );
    foreach ($matches as $match) {
        $table = $match[1];
        $columns = $schema[$table] ?? [];
        if ($columns === []) {
            continue;
        }
        $schemaNames = array_column($columns, 'name');
        $listNames = [];
        if (trim($match[2] ?? '') !== '') {
            preg_match_all('/`(\w+)`/', $match[2], $cols);
            $listNames = $cols[1];
        }
        $names = $listNames !== [] ? $listNames : $schemaNames;
        if (!in_array('id', $names, true)) {
            continue;
        }
        foreach (splitSqlTuples($match[3]) as $tuple) {
            $values = parseSqlTupleValues($tuple);
            if (count($values) !== count($names)) {
                continue;
            }
            $row = [];
            foreach ($names as $index => $name) {
                $row[$name] = sqlTokenValue($values[$index]);
            }
            $rows[$table][$row['id']] = $row;
        }
    }
    return $rows;
}

/**
 * Segment a value into anchor runs: maximal runs of non-anchor bytes
 * between single anchor bytes. Shape: [gap, anchor, gap, anchor, ..., gap]
 * where gaps are byte counts (all gaps, zero included) and anchors are
 * the literal bytes. A pure-'?' value has one gap and no anchors.
 *
 * @return array{gaps:list<int>,anchors:string}
 */
function thaiRepairSegments(string $value, callable $isAnchor): array
{
    $gaps = [];
    $anchors = '';
    $gap = 0;
    $length = strlen($value);
    for ($i = 0; $i < $length; $i++) {
        if ($isAnchor($value[$i])) {
            $gaps[] = $gap;
            $gap = 0;
            $anchors .= $value[$i];
        } else {
            $gap++;
        }
    }
    $gaps[] = $gap;
    return ['gaps' => $gaps, 'anchors' => $anchors];
}

/**
 * True when $clean matches $corrupt everywhere except '?' positions.
 *
 * The damage replaced every non-ASCII *byte* with one '?' (measured:
 * 87 '?' for a 29-character / 87-byte Thai name), while ASCII bytes
 * survived verbatim. Compatibility walks both values anchor by anchor:
 * the ASCII skeleton must be identical and every gap between anchors
 * (zero gaps included, review finding 1) must hold the same byte count.
 * Pure-'?' values have no anchors, so only their byte length can be
 * checked; the caller must not treat that as proof (review finding 2).
 */
function thaiRepairCompatible(string $corrupt, string $clean): bool
{
    $cleanSeg = thaiRepairSegments(
        $clean,
        static fn (string $byte): bool => ord($byte) < 0x80
    );
    $corruptSeg = thaiRepairSegments(
        $corrupt,
        static fn (string $byte): bool => $byte !== '?'
    );
    if ($cleanSeg['anchors'] !== $corruptSeg['anchors']) {
        return false;
    }
    return $cleanSeg['gaps'] === $corruptSeg['gaps'];
}

/** True when the value has no ASCII anchor bytes at all (pure damage). */
function thaiRepairIsAnchorless(string $value): bool
{
    $length = strlen($value);
    for ($i = 0; $i < $length; $i++) {
        if (ord($value[$i]) < 0x80 && $value[$i] !== '?') {
            return false;
        }
    }
    return true;
}

/**
 * Build the dry-run repair plan.
 *
 * @param array<string,list<array{name:string,type:string}>> $cleanSchema
 * @param array<string,list<array{name:string,type:string}>> $currentSchema
 * @param array<string,array<string,array<string,string>>> $cleanRows
 * @param array<string,array<string,array<string,string>>> $currentRows
 * @param array<string,list<string>> $matchKeys table => extra match columns (besides id)
 * @return array{decisions:list<array<string,mixed>>,summary:array<string,int>,by_table:array<string,array<string,int>>}
 */
function buildThaiRepairPlan(
    array $cleanSchema,
    array $currentSchema,
    array $cleanRows,
    array $currentRows,
    array $matchKeys = []
): array {
    $decisions = [];
    $byTable = [];

    foreach ($currentRows as $table => $rowsById) {
        $cleanColumns = $cleanSchema[$table] ?? null;
        $currentColumns = $currentSchema[$table] ?? null;
        if ($cleanColumns === null || $currentColumns === null) {
            continue;
        }
        $cleanNames = array_column($cleanColumns, 'name');
        $textColumns = [];
        foreach ($currentColumns as $column) {
            if (in_array(thaiRepairBaseType($column['type']), THAI_REPAIR_TEXT_TYPES, true)) {
                $textColumns[] = $column['name'];
            }
        }
        $nonTextColumns = array_values(array_diff($cleanNames, $textColumns));
        // Only columns present in both schemas can be compared safely.
        // `id` is the match itself, never drift evidence.
        $sharedNonText = array_values(array_diff(array_values(array_intersect(
            $nonTextColumns,
            array_column($currentColumns, 'name')
        )), ['id']));
        $keys = array_values(array_unique(array_merge(['id'], $matchKeys[$table] ?? [])));

        foreach ($rowsById as $id => $currentRow) {
            $cleanRow = $cleanRows[$table][$id] ?? null;
            foreach ($textColumns as $column) {
                $corrupt = (string) ($currentRow[$column] ?? '');
                if (!thaiTextIsCorrupted($corrupt)) {
                    continue;
                }
                $decision = thaiRepairDecideCell(
                    $table,
                    (string) $id,
                    $column,
                    $corrupt,
                    $cleanRow,
                    $currentRow,
                    $keys,
                    $sharedNonText
                );
                $decisions[] = $decision;
                $byTable[$table][$decision['action']] =
                    ($byTable[$table][$decision['action']] ?? 0) + 1;
            }
        }
        if (isset($byTable[$table])) {
            ksort($byTable[$table]);
        }
    }
    ksort($byTable);

    $summary = ['repair' => 0, 'skip' => 0, 'ambiguous' => 0, 'conflict' => 0, 'truncated' => 0];
    foreach ($decisions as $decision) {
        $summary[$decision['action']] = ($summary[$decision['action']] ?? 0) + 1;
    }

    return ['decisions' => $decisions, 'summary' => $summary, 'by_table' => $byTable];
}

/**
 * @param array<string,string>|null $cleanRow
 * @param array<string,string> $currentRow
 * @param list<string> $keys
 * @param list<string> $sharedNonText
 * @return array<string,mixed>
 */
function thaiRepairDecideCell(
    string $table,
    string $id,
    string $column,
    string $corrupt,
    ?array $cleanRow,
    array $currentRow,
    array $keys,
    array $sharedNonText
): array {
    $base = ['table' => $table, 'id' => $id, 'column' => $column, 'corrupt' => $corrupt];

    if ($cleanRow === null) {
        return $base + ['action' => 'skip', 'reason' => 'no_clean_row'];
    }
    // Match-key check: every configured key must agree between the two
    // rows, else this clean row is a different record (id alone can repeat
    // across dumps after a reseed).
    foreach ($keys as $key) {
        if ($key === 'id') {
            continue;
        }
        if (!isset($cleanRow[$key]) || !isset($currentRow[$key])
            || $cleanRow[$key] !== $currentRow[$key]) {
            return $base + ['action' => 'ambiguous', 'reason' => 'key_mismatch'];
        }
    }
    // Drift check: any shared non-text column that differs means the row
    // moved on since the clean snapshot; never repair a drifted row.
    foreach ($sharedNonText as $name) {
        if (($currentRow[$name] ?? null) !== ($cleanRow[$name] ?? null)) {
            return $base + ['action' => 'conflict', 'reason' => 'drifted_row'];
        }
    }
    $clean = (string) ($cleanRow[$column] ?? '');
    if ($clean === $corrupt) {
        return $base + ['action' => 'skip', 'reason' => 'already_clean'];
    }
    if (thaiTextIsCorrupted($clean)) {
        return $base + ['action' => 'ambiguous', 'reason' => 'clean_value_tainted'];
    }
    if (strlen($clean) > strlen($corrupt)) {
        return $base + ['action' => 'truncated', 'reason' => 'clean_longer_than_stored', 'clean' => $clean];
    }
    if (!thaiRepairCompatible($corrupt, $clean)) {
        return $base + ['action' => 'ambiguous', 'reason' => 'incompatible_bytes'];
    }
    // Anchorless (pure-'?') cells carry no positional proof: any clean
    // value of the same byte length fits. Drift columns that merely
    // stayed equal (timestamps, amounts) are weak identity evidence, so
    // only configured match keys (`code` and friends) unlock a repair.
    // ponytail: add a stable key per table via --keys in owner review.
    if (thaiRepairIsAnchorless($corrupt)
        && count(array_diff($keys, ['id'])) === 0) {
        return $base + ['action' => 'ambiguous', 'reason' => 'anchorless_id_only', 'clean' => $clean];
    }
    return $base + ['action' => 'repair', 'clean' => $clean];
}
