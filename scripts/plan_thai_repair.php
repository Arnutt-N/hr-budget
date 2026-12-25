<?php

declare(strict_types=1);

/**
 * Dry-run Thai repair planner (Phase 1 / R01).
 *
 * Usage:
 *   php scripts/plan_thai_repair.php --clean=PATH --current=PATH [--json] [--out=FILE] [--keys=table:column,...]
 *   php scripts/plan_thai_repair.php --clean=database/hr_budget_only.sql --current=DUMP
 *
 * The clean side must be undamaged. database/hr_budget_only.sql is undamaged
 * from commit 8754480 on; older revisions hold '?' or double-encoded text, so
 * do not give --clean-git an earlier one. --current defaults to that same file:
 * pass a dump of the database you want to repair.
 *
 * Reads two seed SQL dumps, matches rows by id plus optional --keys, and
 * prints the repair plan. Writes nothing to any database. The optional
 * --out file holds the full plan (including clean values) for owner review;
 * it stays on this machine and must not be committed with real data.
 *
 * Exit code: 0 on success. Findings (ambiguous/conflict) are data, not
 * failure, but the summary counts them so a human decides next steps.
 */

require_once __DIR__ . '/lib/thai_repair_plan_lib.php';

$cleanPath = null;
$currentPath = null;
$cleanGit = null;
$jsonOutput = false;
$outPath = null;
$keysOption = '';

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--clean=')) {
        $cleanPath = substr($arg, strlen('--clean='));
    } elseif (str_starts_with($arg, '--current=')) {
        $currentPath = substr($arg, strlen('--current='));
    } elseif (str_starts_with($arg, '--clean-git=')) {
        $cleanGit = substr($arg, strlen('--clean-git='));
    } elseif ($arg === '--json') {
        $jsonOutput = true;
    } elseif (str_starts_with($arg, '--out=')) {
        $outPath = substr($arg, strlen('--out='));
    } elseif (str_starts_with($arg, '--keys=')) {
        $keysOption = substr($arg, strlen('--keys='));
    }
}

$currentPath ??= dirname(__DIR__) . '/database/hr_budget_only.sql';
$tmpBase = null;
if ($cleanGit !== null && $cleanGit !== '') {
    $tmpBase = tempnam(sys_get_temp_dir(), 'thai_clean_');
    $tmp = $tmpBase . '.sql';
    $cmd = sprintf(
        'git -C %s show %s:database/hr_budget_only.sql > %s 2>&1',
        escapeshellarg(dirname(__DIR__)),
        escapeshellarg($cleanGit),
        escapeshellarg($tmp)
    );
    exec($cmd, $gitOut, $gitCode);
    if ($gitCode !== 0) {
        fwrite(STDERR, "Error: git show failed for ref {$cleanGit}: " . implode("\n", $gitOut) . "\n");
        exit(1);
    }
    $cleanPath = $tmp;
    register_shutdown_function(static function () use ($tmp, $tmpBase): void {
        @unlink($tmp);
        if ($tmpBase !== null) {
            @unlink($tmpBase);
        }
    });
}
if ($cleanPath === null || $cleanPath === '' || !is_file($cleanPath)) {
    fwrite(STDERR, "Error: --clean=PATH (or --clean-git=REF) required and must exist.\n");
    exit(1);
}
if (!is_file($currentPath)) {
    fwrite(STDERR, "Error: current dump not found: {$currentPath}\n");
    exit(1);
}

$cleanSql = (string) file_get_contents($cleanPath);
$currentSql = (string) file_get_contents($currentPath);
$cleanSchema = parseSeedSchema($cleanSql);
$currentSchema = parseSeedSchema($currentSql);
$cleanRows = parseSeedInserts($cleanSql, $cleanSchema);
$currentRows = parseSeedInserts($currentSql, $currentSchema);

// Match keys are explicit: id-only matching is the default and produces
// `anchorless_id_only` ambiguity flags on pure-'?' cells. A malformed or
// unknown table/column is a hard error, never a silent drop (finding 3).
$matchKeys = [];
if ($keysOption !== '') {
    foreach (explode(',', $keysOption) as $pair) {
        $pair = trim($pair);
        if ($pair === '') {
            continue;
        }
        if (!str_contains($pair, ':')) {
            fwrite(STDERR, "Error: --keys entry '{$pair}' must be table:column.\n");
            exit(1);
        }
        [$table, $column] = array_map('trim', explode(':', $pair, 2));
        $known = false;
        foreach ([$cleanSchema, $currentSchema] as $schema) {
            foreach ($schema[$table] ?? [] as $col) {
                if (($col['name'] ?? '') === $column) {
                    $known = true;
                }
            }
        }
        if (!$known) {
            fwrite(STDERR, "Error: --keys table/column not found: {$table}:{$column}.\n");
            exit(1);
        }
        $matchKeys[$table][] = $column;
    }
}

$plan = buildThaiRepairPlan($cleanSchema, $currentSchema, $cleanRows, $currentRows, $matchKeys);

if ($outPath !== null && $outPath !== '') {
    // Invalid-UTF8 corrupt values would make json_encode fail silently;
    // substitute instead and verify the write landed (finding 5).
    $encoded = json_encode(
        $plan,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
    );
    if ($encoded === false || file_put_contents($outPath, $encoded . "\n") === false) {
        fwrite(STDERR, "Error: could not write plan to {$outPath}.\n");
        exit(1);
    }
}

if ($jsonOutput) {
    echo json_encode($plan['summary'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

echo "Thai repair plan (dry-run, nothing written)\n";
echo "Clean:    {$cleanPath}\n";
echo "Current:  {$currentPath}\n";
echo "Summary:  repair={$plan['summary']['repair']} skip={$plan['summary']['skip']}"
    . " ambiguous={$plan['summary']['ambiguous']} conflict={$plan['summary']['conflict']}"
    . " truncated={$plan['summary']['truncated']}\n";
foreach ($plan['by_table'] as $table => $counts) {
    echo "  {$table}: " . json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n";
}
if ($outPath !== null && $outPath !== '') {
    echo "Full plan written to {$outPath} (keep local, review before any use)\n";
}
echo "Done. No database was touched.\n";
