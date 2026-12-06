<?php

declare(strict_types=1);

/**
 * Local migration contract check (M8).
 *
 * Exercises the real runner against a disposable schema: snapshot import →
 * forward run → rollback 101 → forward again → ledger/perm checks. A
 * migration-only diff must pass this before release; GitHub Actions ignores
 * database/migrations/** so it never sees one.
 *
 * Requires a reachable MySQL and the mysql CLI (MYSQL_BIN). Usage:
 *   MYSQL_BIN=/path/to/mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
 *   DB_USERNAME=root DB_PASSWORD= php scripts/check_migration_contract.php
 */

$root = dirname(__DIR__);
$mysql = getenv('MYSQL_BIN') ?: 'mysql';
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$user = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root');
$pass = getenv('DB_PASSWORD');
if ($pass === false) {
    $pass = getenv('DB_PASS');
}
if ($pass === false) {
    $pass = '';
}
$schema = 'hr_budget_migration_contract_' . bin2hex(random_bytes(3));

/** @param list<string> $args @return array{int,string,string} */
function mysqlRun(string $mysql, array $args, ?string $password, ?string $stdin = null): array
{
    $env = getenv();
    if ($password !== null && $password !== '') {
        $env['MYSQL_PWD'] = $password;
    } else {
        unset($env['MYSQL_PWD']);
    }
    $p = proc_open([$mysql, ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($p)) {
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

    return [proc_close($p), $out, $err];
}

function fail(string $message): never
{
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function ok(string $message): void
{
    fwrite(STDOUT, "PASS: {$message}\n");
}

$connect = ['-h' . $host, '-P' . $port, '-u' . $user];
$db = [...$connect, $schema];

// 1. Create the disposable schema and import the shipped snapshot.
[$code] = mysqlRun($mysql, [...$connect, '-e', "CREATE DATABASE {$schema} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"], $pass);
if ($code !== 0) {
    fail('cannot create the disposable schema');
}
// Stripped like CI does: the dump embeds CREATE DATABASE/USE, which would
// land the import in hr_budget instead of the disposable schema.
$snapshot = (string) file_get_contents($root . '/database/hr_budget_only.sql');
$snapshot = (string) preg_replace('/^CREATE DATABASE.*$\n?/mi', '', $snapshot);
$snapshot = (string) preg_replace('/^USE .*$\n?/mi', '', $snapshot);
[$code, , $err] = mysqlRun($mysql, $db, $pass, $snapshot);
if ($code !== 0) {
    fail('snapshot import failed: ' . trim($err));
}
ok('snapshot imported');

// 2. Forward run through the real runner.
$runEnv = [
    'PATH' => getenv('PATH'),
    'TEMP' => sys_get_temp_dir(),
    'TMP' => sys_get_temp_dir(),
    'MYSQL_BIN' => $mysql,
    'MIGRATIONS_DIR' => $root . '/database/migrations',
    'DB_HOST' => $host,
    'DB_PORT' => $port,
    'DB_DATABASE' => $schema,
    'DB_USERNAME' => $user,
    'DB_PASSWORD' => $pass,
    'CONFIRM' => 'yes',
];
// Windows: a slim child env needs SystemRoot, or Winsock cannot open a socket
// (10106) and the mysql client fails to connect.
if (PHP_OS_FAMILY === 'Windows') {
    $runEnv['SystemRoot'] = getenv('SystemRoot') ?: 'C:\\Windows';
    $runEnv['windir'] = getenv('windir') ?: 'C:\\Windows';
}
$run = static function () use ($root, $runEnv): array {
    $p = proc_open(
        [PHP_BINARY, $root . '/scripts/apply_migrations.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        $runEnv
    );
    if (!is_resource($p)) {
        return [1, '', 'cannot start runner'];
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($p), $out, $err];
};
[$code, , $err] = $run();
if ($code !== 0) {
    fail('forward run failed: ' . trim($err));
}
ok('forward migration run');

// 3. Re-run is a no-op.
[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'SKIP 102_add_disbursement_record_revision.sql')) {
    fail('second forward run is not a no-op');
}
ok('repeat forward run is a no-op');

// 4. Rollback 101, then confirm the ledger no longer claims 101 applied.
$rollback = (string) file_get_contents($root . '/database/migrations/101_rollback_vault_permissions.sql');
[$code, , $err] = mysqlRun($mysql, $db, $pass, $rollback);
if ($code !== 0) {
    fail('101 rollback failed: ' . trim($err));
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e', "SELECT COUNT(*) FROM schema_migrations WHERE filename = '101_vault_permissions.sql'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('rollback did not reconcile the ledger entry');
}
ok('rollback reconciles the ledger');

// 5. Forward again restores 101 (the runner re-applies it).
[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'Applying 101_vault_permissions.sql... SUCCESS')) {
    fail('forward-after-rollback did not re-apply 101');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e', "SELECT COUNT(*) FROM roles WHERE code = 'vault_reader'"], $pass);
if ($code !== 0 || trim($out) !== '1') {
    fail('vault_reader role missing after re-applying 101');
}
ok('forward after rollback restores 101');

mysqlRun($mysql, [...$connect, '-e', "DROP DATABASE IF EXISTS {$schema}"], $pass);
fwrite(STDOUT, "Migration contract holds.\n");
