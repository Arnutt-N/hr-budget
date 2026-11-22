<?php

declare(strict_types=1);

/**
 * Apply forward migrations from database/migrations/migrations.manifest in order.
 * Applied files are recorded in schema_migrations; the first failure stops the run.
 * Environment: DB_HOST, DB_NAME, DB_USER, DB_PASS, MYSQL_BIN, MIGRATIONS_DIR, CONFIRM.
 */

$root = dirname(__DIR__);
$dir = getenv('MIGRATIONS_DIR') ?: $root . '/database/migrations';
$manifest = $dir . '/migrations.manifest';
$mysql = getenv('MYSQL_BIN') ?: 'mysql';
$dbName = getenv('DB_NAME') ?: 'hr_budget';
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbUser = getenv('DB_USER') ?: 'your_production_user';
$dbPass = getenv('DB_PASS') ?: 'your_production_pass';

if (getenv('CONFIRM') !== 'yes') {
    if (!stream_isatty(STDIN)) {
        fwrite(STDERR, "Error: set CONFIRM=yes when running non-interactively\n");
        exit(1);
    }
    fwrite(STDOUT, "Target: {$dbName}\nContinue? (yes/no): ");
    $confirm = trim((string) fgets(STDIN));
    if ($confirm !== 'yes') {
        fwrite(STDOUT, "Migration cancelled.\n");
        exit(0);
    }
}

if (!is_file($manifest)) {
    fwrite(STDERR, "Error: migration manifest not found: {$manifest}\n");
    exit(1);
}

/** @param list<string> $args @return array{int,string,string} */
function runMysql(string $mysql, array $args, ?string $stdin = null): array
{
    $cmd = escapeshellarg($mysql);
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($process)) {
        return [1, '', 'cannot start mysql'];
    }
    if ($stdin !== null) {
        fwrite($pipes[0], $stdin);
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out, $err];
}

$connect = ['-h' . $dbHost, '-u' . $dbUser, '-p' . $dbPass, $dbName];
$bootstrap = 'CREATE TABLE IF NOT EXISTS schema_migrations ('
    . 'filename VARCHAR(255) NOT NULL PRIMARY KEY, '
    . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) '
    . 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;';
[$code] = runMysql($mysql, [...$connect, '-e', $bootstrap]);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot create schema_migrations\n");
    exit(1);
}

$lines = file($manifest, FILE_IGNORE_NEW_LINES) ?: [];
$entries = [];
foreach ($lines as $line) {
    $migration = trim($line);
    if ($migration === '' || str_starts_with($migration, '#')) {
        continue;
    }
    if (!preg_match('/^[A-Za-z0-9_.-]+\.sql\z/', $migration)) {
        fwrite(STDERR, "Error: invalid manifest entry: {$migration}\n");
        exit(1);
    }
    $entries[] = $migration;
}

// A database created before fiscal P2 has no history table. Mark pre-P2
// migrations as applied so only the fiscal migrations (094+) run on it.
[$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM schema_migrations"]);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot read migration history\n");
    exit(1);
}
if (trim($out) === '0') {
    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_categories'"]);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot inspect existing schema\n");
        exit(1);
    }
    if (trim($out) !== '0') {
        foreach ($entries as $migration) {
            if (str_starts_with($migration, '094_')) {
                break;
            }
            [$code] = runMysql($mysql, [...$connect, '-e',
                "INSERT IGNORE INTO schema_migrations (filename) VALUES ('" . $migration . "');"]);
            if ($code !== 0) {
                fwrite(STDERR, "Error: cannot baseline {$migration}\n");
                exit(1);
            }
            fwrite(STDOUT, "BASELINE {$migration}\n");
        }
    }
}

foreach ($entries as $migration) {
    $file = $dir . '/' . $migration;
    if (!is_file($file)) {
        fwrite(STDERR, "Error: migration file not found: {$file}\n");
        exit(1);
    }

    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT COUNT(*) FROM schema_migrations WHERE filename = '" . $migration . "'"]);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot read migration history\n");
        exit(1);
    }
    if (trim($out) !== '0') {
        fwrite(STDOUT, "SKIP {$migration} (already applied)\n");
        continue;
    }

    fwrite(STDOUT, "Applying {$migration}... ");
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "FAILED\n");
        exit(1);
    }
    [$code, , $err] = runMysql($mysql, $connect, $sql);
    if ($code !== 0) {
        fwrite(STDERR, "FAILED\n" . trim($err) . "\n");
        fwrite(STDERR, "Migration stopped at {$migration}; earlier migrations remain applied.\n");
        exit(1);
    }
    [$code] = runMysql($mysql, [...$connect, '-e',
        "INSERT INTO schema_migrations (filename) VALUES ('" . $migration . "');"]);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot record {$migration} in schema_migrations\n");
        exit(1);
    }
    fwrite(STDOUT, "SUCCESS\n");
}

fwrite(STDOUT, "All migrations completed successfully.\n");
