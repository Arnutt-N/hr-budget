<?php

declare(strict_types=1);

/**
 * Read-only audit of Thai text corruption (Phase 1 / R01).
 *
 * Usage:
 *   php scripts/audit_thai_text.php [--database=NAME] [--json] [--tables=a,b,c]
 *
 * Read-only by construction: only SELECT queries. No writes, ever.
 * Connects via config/database.php (DB_* env). Use --database to override
 * the target database name explicitly (e.g. hr_budget_test).
 *
 * Output: per-table and per-column counts of corrupted cells.
 * Corruption = '?' left where Thai was lost, double-encoded text, U+FFFD, or
 * invalid UTF-8. Rules and their limits: lib/thai_text_audit_lib.php. --json
 * names the kind of each finding.
 * Exit code 0 always on successful scan (findings are data, not failure).
 */

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
require_once __DIR__ . '/lib/thai_text_audit_lib.php';

$databaseOption = null;
$jsonOutput = false;
$tablesOption = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--database=')) {
        $databaseOption = substr($arg, strlen('--database='));
    } elseif ($arg === '--json') {
        $jsonOutput = true;
    } elseif (str_starts_with($arg, '--tables=')) {
        $tablesOption = substr($arg, strlen('--tables='));
    }
}

$config = require dirname(__DIR__) . '/config/database.php';
if ($databaseOption !== null && $databaseOption !== '') {
    $config['database'] = $databaseOption;
}

try {
    $dsn = sprintf(
        '%s:host=%s;port=%s;dbname=%s;charset=%s',
        $config['driver'],
        $config['host'],
        $config['port'],
        $config['database'],
        $config['charset']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
} catch (Throwable $e) {
    fwrite(STDERR, "Error: cannot connect to database '{$config['database']}': " . $e->getMessage() . "\n");
    exit(1);
}

$tables = $tablesOption !== null && $tablesOption !== ''
    ? array_values(array_filter(array_map('trim', explode(',', $tablesOption))))
    : listDatabaseTables($pdo);

$summary = scanThaiTextCorruption($pdo, $tables);

if ($jsonOutput) {
    echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

echo "Thai text audit (read-only)\n";
echo "Database: {$config['database']}\n";
echo "Tables scanned: " . count($summary['tables_scanned']) . "\n";
echo "Text cells scanned: {$summary['total_cells']}\n";
echo "Corrupted cells: {$summary['corrupted_cells']}\n";
if ($summary['missing_tables'] !== []) {
    echo "WARNING: requested tables not found or without text columns: "
        . implode(', ', $summary['missing_tables']) . "\n";
}
if ($summary['by_table'] !== []) {
    echo "\nBy table:\n";
    foreach ($summary['by_table'] as $table => $count) {
        echo "  {$table}: {$count}\n";
        foreach ($summary['by_table_column'][$table] ?? [] as $column => $colCount) {
            echo "    {$column}: {$colCount}\n";
        }
    }
}
echo "\nDone. Read-only scan, nothing written.\n";
