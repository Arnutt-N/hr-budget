<?php

declare(strict_types=1);

/**
 * Seed classification CLI (PR-02 / R02, dry-run only).
 *
 * Usage:
 *   php scripts/classify_seed.php --sql=path/to/seed.sql [--out=registry.json]
 *   php scripts/classify_seed.php --manifest=path/to/migrations.manifest [--applied=file]
 *
 * Prints counts per table/class and the pending total. Writes nothing
 * unless --out is given (registry JSON with the reversible id lists).
 * Never writes to any database and never touches the frozen tables.
 */

require_once __DIR__ . '/lib/seed_classify_lib.php';

$options = [];
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m) === 1) {
        $options[$m[1]] = $m[2] ?? true;
    }
}

function optionString(array $options, string $key): ?string
{
    $value = $options[$key] ?? null;
    return is_string($value) && $value !== '' ? $value : null;
}

if (optionString($options, 'help') !== null || isset($options['help'])) {
    fwrite(STDOUT,
        "Usage: php scripts/classify_seed.php --sql=seed.sql [--out=registry.json]\n"
        . "       php scripts/classify_seed.php --manifest=migrations.manifest [--applied=applied.txt]\n"
        . "Dry-run only: prints counts; writes a file only with --out.\n");
    exit(0);
}

$mode = 'classify';
if (optionString($options, 'manifest') !== null) {
    $mode = 'ledger';
}

if ($mode === 'ledger') {
    $manifestPath = optionString($options, 'manifest');
    $manifest = file($manifestPath, FILE_IGNORE_NEW_LINES) ?: [];
    $applied = [];
    $appliedPath = optionString($options, 'applied');
    if ($appliedPath !== null) {
        $applied = file($appliedPath, FILE_IGNORE_NEW_LINES) ?: [];
    }
    $missing = seedMigrationLedgerMissing($manifest, $applied);
    fwrite(STDOUT, "migration_ledger_missing: " . count($missing) . "\n");
    foreach ($missing as $entry) {
        fwrite(STDOUT, "missing: {$entry}\n");
    }
    fwrite(STDERR, "note: report only; no ledger entry was written\n");
    exit($missing === [] ? 0 : 1);
}

$sqlPath = optionString($options, 'sql');
if ($sqlPath === null || !is_file($sqlPath)) {
    fwrite(STDERR, "Error: --sql=path/to/seed.sql is required and must exist\n");
    exit(2);
}

$registry = seedBuildRegistry(seedRowsFromSql((string) file_get_contents($sqlPath)));

foreach ($registry['tables'] as $table => $entry) {
    $c = $entry['counts'];
    fwrite(STDOUT, "{$table}: real={$c['real']} test={$c['test']} pending={$c['pending']}\n");
}
$t = $registry['total'];
fwrite(STDOUT, "total: real={$t['real']} test={$t['test']} pending={$t['pending']}\n");
if ($registry['skipped_frozen'] !== []) {
    fwrite(STDOUT, "skipped_frozen: " . implode(',', $registry['skipped_frozen']) . "\n");
}

$outPath = optionString($options, 'out');
if ($outPath !== null) {
    $json = json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($outPath, $json . "\n") === false) {
        fwrite(STDERR, "Error: cannot write registry to {$outPath}\n");
        exit(2);
    }
    fwrite(STDOUT, "registry_written: {$outPath}\n");
}

fwrite(STDERR, "note: dry-run only; no database writes\n");
exit(0);
