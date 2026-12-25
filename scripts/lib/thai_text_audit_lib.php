<?php

declare(strict_types=1);

/**
 * ThaiText audit: pure detection of corrupted Thai text.
 *
 * Two kinds of damage have been seen:
 *  - every non-ASCII byte replaced by '?'. One Thai character is three bytes,
 *    so abbreviations read as "???.???." and never reach a run of four.
 *  - UTF-8 bytes read as cp874 or Latin-1 and saved again (double encoding).
 * Also catches invalid UTF-8 and the U+FFFD replacement character.
 */

// C1 controls and "à¸" / "à¹" (the Latin-1 reading) never occur in real text.
// Thai in UTF-8 starts E0 B8 or E0 B9, which cp874 reads as "เธ" or "เน". That
// reading is flagged only as two three-character groups in a row, each ending
// in a character that decodes back to Thai, so "เธอ" or "อเนกเนตร" do not match.
const THAI_DOUBLE_ENCODED = '/[\x{0080}-\x{009F}]|à[¸¹]'
    . '|(?:เธ[\x{00A0}ก-บ]|เน€'
    . '|เ[ธน][\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2026}]){2}/u';

function thaiTextCorruptionKind(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    // Invalid UTF-8 first: a value holding both U+FFFD and invalid bytes
    // must report invalid_utf8, not replacement_char (review finding 3).
    if (!mb_check_encoding($value, 'UTF-8')) {
        return 'invalid_utf8';
    }
    // A run of 4+ '?' flags any value. A run of 3 flags it only when no Latin
    // letter and no non-ASCII byte (so no Thai) survived: "อะไร???" and
    // "Really???" stay clean. Known limits: "???" beside readable text slips
    // through, and emphatic natural text with 4+ '?' is flagged.
    if (str_contains($value, '????')
        || (str_contains($value, '???') && preg_match('/[A-Za-z\x80-\xFF]/', $value) !== 1)) {
        return 'question_run';
    }
    if (str_contains($value, "\u{FFFD}")) {
        return 'replacement_char';
    }
    if (preg_match(THAI_DOUBLE_ENCODED, $value) === 1) {
        return 'double_encoded';
    }
    return null;
}

function thaiTextIsCorrupted(?string $value): bool
{
    return thaiTextCorruptionKind($value) !== null;
}

/**
 * @param list<array{table:string,column:string,value:?string}> $cells
 * @return array{total_cells:int,corrupted_cells:int,by_table:array<string,int>,by_table_column:array<string,array<string,int>>,findings:list<array{table:string,column:string,kind:string}>}
 */
function auditThaiTextCells(array $cells): array
{
    $findings = [];
    $byTable = [];
    $byTableColumn = [];
    foreach ($cells as $cell) {
        $kind = thaiTextCorruptionKind($cell['value']);
        if ($kind === null) {
            continue;
        }
        $findings[] = [
            'table' => $cell['table'],
            'column' => $cell['column'],
            'kind' => $kind,
        ];
        $byTable[$cell['table']] = ($byTable[$cell['table']] ?? 0) + 1;
        $byTableColumn[$cell['table']][$cell['column']] =
            ($byTableColumn[$cell['table']][$cell['column']] ?? 0) + 1;
    }
    ksort($byTable);
    foreach ($byTableColumn as &$cols) {
        ksort($cols);
    }
    unset($cols);

    return [
        'total_cells' => count($cells),
        'corrupted_cells' => count($findings),
        'by_table' => $byTable,
        'by_table_column' => $byTableColumn,
        'findings' => $findings,
    ];
}

/**
 * Discover text columns (char/varchar/text family) for a table list.
 * Falls back to INFORMATION_SCHEMA which works on MySQL/MariaDB.
 *
 * @param list<string> $tables
 * @return array<string,list<string>> table => column list
 */
function discoverThaiTextColumns(PDO $pdo, array $tables): array
{
    if ($tables === []) {
        return [];
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver !== 'mysql') {
        // SQLite fallback (tests): PRAGMA table_info, keep TEXT-affinity cols.
        $out = [];
        foreach ($tables as $table) {
            $quoted = '"' . str_replace('"', '""', $table) . '"';
            $cols = [];
            foreach ($pdo->query("PRAGMA table_info({$quoted})")->fetchAll(PDO::FETCH_ASSOC) as $info) {
                $type = strtoupper((string) ($info['type'] ?? ''));
                // Typeless columns have BLOB affinity in SQLite; the MySQL
                // path never scans binary columns, so exclude them here too
                // (review finding 5).
                if (str_contains($type, 'CHAR') || str_contains($type, 'TEXT') || str_contains($type, 'CLOB')) {
                    $cols[] = (string) $info['name'];
                }
            }
            // ponytail: keep requested tables even with no text columns so a
            // mistyped --tables name surfaces as an empty entry, not silence.
            $out[$table] = $cols;
        }
        return $out;
    }
    $marks = implode(',', array_fill(0, count($tables), '?'));
    $stmt = $pdo->prepare(
        "SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$marks})
         AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext')
         ORDER BY TABLE_NAME, ORDINAL_POSITION"
    );
    $stmt->execute($tables);
    $out = [];
    foreach ($tables as $table) {
        $out[$table] = [];
    }
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $out[(string) $row['TABLE_NAME']][] = (string) $row['COLUMN_NAME'];
    }
    return $out;
}

/**
 * Scan given tables read-only. Never writes.
 *
 * @param list<string> $tables
 * @return array{total_cells:int,corrupted_cells:int,by_table:array<string,int>,by_table_column:array<string,array<string,int>>,findings:list<array{table:string,column:string,kind:string}>,tables_scanned:list<string>,columns_by_table:array<string,list<string>>}
 */
function scanThaiTextCorruption(PDO $pdo, array $tables): array
{
    $columnsByTable = discoverThaiTextColumns($pdo, $tables);
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $totalCells = 0;
    $byTable = [];
    $byTableColumn = [];
    $findings = [];
    $missingTables = [];
    foreach ($tables as $table) {
        $columns = $columnsByTable[$table] ?? [];
        if ($columns === []) {
            // Requested but unknown (or no text columns): name it instead of
            // dropping it silently (review finding 1).
            $missingTables[] = $table;
            continue;
        }
        if ($driver === 'mysql') {
            $colsSql = implode(', ', array_map(
                static fn (string $c): string => '`' . str_replace('`', '``', $c) . '`',
                $columns
            ));
            $tableSql = '`' . str_replace('`', '``', $table) . '`';
        } else {
            $colsSql = implode(', ', array_map(
                static fn (string $c): string => '"' . str_replace('"', '""', $c) . '"',
                $columns
            ));
            $tableSql = '"' . str_replace('"', '""', $table) . '"';
        }
        // Stream rows one by one; never hold the whole table in memory
        // (review finding 7).
        $stmt = $pdo->query("SELECT {$colsSql} FROM {$tableSql}");
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            foreach ($columns as $column) {
                $totalCells++;
                $value = $row[$column] ?? null;
                $kind = thaiTextCorruptionKind($value === null ? null : (string) $value);
                if ($kind === null) {
                    continue;
                }
                $findings[] = ['table' => $table, 'column' => $column, 'kind' => $kind];
                $byTable[$table] = ($byTable[$table] ?? 0) + 1;
                $byTableColumn[$table][$column] = ($byTableColumn[$table][$column] ?? 0) + 1;
            }
        }
    }
    ksort($byTable);
    foreach ($byTableColumn as &$cols) {
        ksort($cols);
    }
    unset($cols);

    return [
        'total_cells' => $totalCells,
        'corrupted_cells' => count($findings),
        'by_table' => $byTable,
        'by_table_column' => $byTableColumn,
        'findings' => $findings,
        'tables_scanned' => array_values(array_diff($tables, $missingTables)),
        'columns_by_table' => $columnsByTable,
        'missing_tables' => $missingTables,
    ];
}

/**
 * List all base tables in the current database (MySQL INFORMATION_SCHEMA).
 *
 * @return list<string>
 */
function listDatabaseTables(PDO $pdo): array
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver !== 'mysql') {
        $rows = $pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"
        )->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $rows);
    }
    $stmt = $pdo->query(
        "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
    );
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}
