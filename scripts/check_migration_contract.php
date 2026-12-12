<?php

declare(strict_types=1);

/**
 * Local migration contract check (M8).
 *
 * Exercises the real runner against a disposable schema: snapshot import →
 * forward run → rollback 101 → forward again → ledger/perm checks. A
 * migration-only diff must pass this before release.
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

// Drop the disposable schema on every exit path, failures included, so a
// failed contract run never leaves it behind (F8).
register_shutdown_function(static function () use ($mysql, $connect, $schema, $pass): void {
    mysqlRun($mysql, [...$connect, '-e', "DROP DATABASE IF EXISTS {$schema}"], $pass);
});

// 1. Create the disposable schema and import the shipped snapshot.
[$code] = mysqlRun($mysql, [...$connect, '-e', "CREATE DATABASE {$schema} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"], $pass);
if ($code !== 0) {
    fail('cannot create the disposable schema');
}
// The dump embeds CREATE DATABASE/USE; strip them so the import lands in the
// disposable schema instead of hr_budget.
$snapshot = (string) file_get_contents($root . '/database/hr_budget_only.sql');
$snapshot = (string) preg_replace('/^CREATE DATABASE.*$\n?/mi', '', $snapshot);
$snapshot = (string) preg_replace('/^USE .*$\n?/mi', '', $snapshot);
[$code, , $err] = mysqlRun($mysql, $db, $pass, $snapshot);
if ($code !== 0) {
    fail('snapshot import failed: ' . trim($err));
}
ok('snapshot imported');

// The shipped snapshot already carries disbursement_records.revision, so the
// forward 102 would take its no-op branch and hide a broken ALTER, default, or
// rollback. Drop the column first so the contract exercises the real change,
// and seed one pre-102 record with a known activity (F8).
mysqlRun($mysql, $db, $pass, 'ALTER TABLE disbursement_records DROP COLUMN revision;');
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'disbursement_records' AND COLUMN_NAME = 'revision'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('could not drop disbursement_records.revision for the pre-102 fixture');
}
[$code, , $err] = mysqlRun($mysql, [...$db, '-e',
    "INSERT INTO disbursement_records (session_id, activity_id, status) "
    . "SELECT s.id, (SELECT MIN(id) FROM activities), 'draft' FROM disbursement_sessions s "
    . "WHERE EXISTS (SELECT 1 FROM activities) "
    . "AND NOT EXISTS (SELECT 1 FROM disbursement_records r WHERE r.session_id = s.id "
    . "AND r.activity_id = (SELECT MIN(id) FROM activities)) "
    . "ORDER BY s.id DESC LIMIT 1"], $pass);
if ($code !== 0) {
    fail('could not seed a pre-102 record: ' . trim($err));
}
ok('pre-102 record seeded without a revision column');

// 115 gets the same treatment: the pre-115 schema has no revision,
// idempotency_key or content_hash, and one known request row must exist before
// the forward run so the revision backfill is observable.
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME IN ('revision', 'idempotency_key', 'content_hash')"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('the snapshot already carries a 115 column; the pre-115 fixture is invalid');
}
[$code, , $err] = mysqlRun($mysql, [...$db, '-e',
    "INSERT INTO budget_requests (fiscal_year, request_title, created_by) "
    . "SELECT 2569, 'contract-pre-115', MIN(id) FROM users"], $pass);
if ($code !== 0) {
    fail('could not seed a pre-115 request: ' . trim($err));
}
ok('pre-115 request seeded without revision, idempotency_key or content_hash');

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
// Pass ENV_FILE through when the caller set it, so a run pointed at a missing
// file keeps the app .env out of the runner.
$envFileOverride = getenv('ENV_FILE');
if ($envFileOverride !== false && $envFileOverride !== '') {
    $runEnv['ENV_FILE'] = $envFileOverride;
}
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

// 3. Re-run is a no-op, and every manifest entry reports SKIP.
[$code, $out] = $run();
$manifestEntries = array_values(array_filter(array_map(
    'trim',
    explode("\n", (string) file_get_contents($root . '/database/migrations/migrations.manifest'))
), static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#')));
if ($code !== 0 || !str_contains($out, 'SKIP 102_add_disbursement_record_revision.sql')) {
    fail('second forward run is not a no-op');
}
foreach ($manifestEntries as $entry) {
    if (!str_contains($out, "SKIP {$entry}")) {
        fail("repeat forward run did not skip {$entry}");
    }
}
ok('repeat forward run is a no-op');

// 3b. The 102 forward really added the column: existing records default to 0,
// a correct revision saves, and a stale revision changes nothing (F8).
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COLUMN_NAME, COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS "
    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'disbursement_records' AND COLUMN_NAME = 'revision'"], $pass);
if ($code !== 0 || !str_contains($out, 'revision') || !str_contains($out, '0')) {
    fail('102 did not add disbursement_records.revision with default 0');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM disbursement_records WHERE revision <> 0"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('the pre-102 record did not default to revision 0');
}
ok('102 adds revision defaulting to 0 for the existing row');

$recordId = trim((string) mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT id FROM disbursement_records ORDER BY id LIMIT 1"], $pass)[1]);
// A correct save at revision 0 bumps it to 1 and completes the row.
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "UPDATE disbursement_records SET status = 'completed', revision = 1 "
    . "WHERE id = {$recordId} AND revision = 0; SELECT ROW_COUNT();"], $pass);
if ($code !== 0 || trim($out) !== '1') {
    fail('a save at the current revision did not match the pre-102 row');
}
// A stale save at revision 0 must match nothing.
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "UPDATE disbursement_records SET status = 'completed', revision = 1 "
    . "WHERE id = {$recordId} AND revision = 0; SELECT ROW_COUNT();"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('a stale revision save changed the row');
}
ok('stale revision save changes nothing');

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

// 6. Rollback 102 and reapply: the column goes, the ledger row is reconciled,
// and a forward run restores the column with default 0 (F8).
$rollback102 = (string) file_get_contents($root . '/database/migrations/102_rollback_disbursement_record_revision.sql');
[$code, , $err] = mysqlRun($mysql, $db, $pass, $rollback102);
if ($code !== 0) {
    fail('102 rollback failed: ' . trim($err));
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'disbursement_records' AND COLUMN_NAME = 'revision'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('102 rollback did not drop the revision column');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM schema_migrations WHERE filename = '102_add_disbursement_record_revision.sql'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('102 rollback did not reconcile its ledger row');
}
[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'Applying 102_add_disbursement_record_revision.sql... SUCCESS')) {
    fail('forward-after-rollback did not re-apply 102');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COLUMN_NAME, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'disbursement_records' AND COLUMN_NAME = 'revision'"], $pass);
if ($code !== 0 || trim($out) !== "revision\t0") {
    fail('re-applied 102 did not restore the revision column with default 0');
}
ok('102 rollback reconciles and a forward run restores the column');

// 7. Rollback 113 and reapply: active_pay_no is dropped, ledger row reconciled,
// and forward run restores the active-only unique column.
$rollback113 = (string) file_get_contents($root . '/database/migrations/113_rollback_soft_delete_active_uniques.sql');
[$code, , $err] = mysqlRun($mysql, $db, $pass, $rollback113);
if ($code !== 0) {
    fail('113 rollback failed: ' . trim($err));
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'active_pay_no'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('113 rollback did not drop positions.active_pay_no');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM schema_migrations WHERE filename = '113_soft_delete_active_uniques.sql'"], $pass);
if ($code !== 0 || trim($out) !== '0') {
    fail('113 rollback did not reconcile its ledger row');
}
[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'Applying 113_soft_delete_active_uniques.sql... SUCCESS')) {
    fail('forward-after-rollback did not re-apply 113');
}
[$code, $out] = mysqlRun($mysql, [...$db, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'active_pay_no'"], $pass);
if ($code !== 0 || trim($out) !== '1') {
    fail('re-applied 113 did not restore positions.active_pay_no');
}
ok('113 rollback reconciles and a forward run restores active-only uniques');

// 8. 115 budget_requests revision, idempotency_key, content_hash. The first
// forward run applied 115 on top of the pre-115 request seeded before it.
$scalar = static function (string $sql) use ($mysql, $db, $pass): string {
    [$code, $out, $err] = mysqlRun($mysql, [...$db, '-N', '-B', '-e', $sql], $pass);
    if ($code !== 0) {
        fail('query failed: ' . trim($err) . ' :: ' . $sql);
    }

    return trim($out);
};
$columns115 = "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME IN ('revision', 'idempotency_key', 'content_hash')";
$index115 = "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'budget_requests' AND INDEX_NAME = 'uq_budget_requests_creator_idem'";
$ledger115 = "SELECT COUNT(*) FROM schema_migrations "
    . "WHERE filename = '115_add_budget_request_revision_idempotency.sql'";
$preRow115 = "SELECT revision FROM budget_requests WHERE request_title = 'contract-pre-115'";

if ($scalar($columns115) !== '3' || $scalar($index115) === '0') {
    fail('115 did not add the three columns and the creator/idempotency unique index');
}
if ($scalar($preRow115) !== '1' || $scalar('SELECT COUNT(*) FROM budget_requests WHERE revision <> 1') !== '0') {
    fail('rows that existed before 115 did not default to revision 1');
}
if ($scalar("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'revision'") !== '1') {
    fail('115 revision column default is not 1');
}
ok('115 adds revision defaulting to 1 for the existing requests');

[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'SKIP 115_add_budget_request_revision_idempotency.sql')
    || str_contains($out, 'Applying ')) {
    fail('repeat forward run is not a no-op for 115');
}
ok('115 repeat forward run is a no-op');

// Rollback drops the index before the columns (dropping idempotency_key alone
// would shrink the unique index to created_by), reconciles the ledger, and a
// forward run restores everything with the existing row back at revision 1.
$rollback115 = (string) file_get_contents($root . '/database/migrations/115_rollback_add_budget_request_revision_idempotency.sql');
[$code, , $err] = mysqlRun($mysql, $db, $pass, $rollback115);
if ($code !== 0) {
    fail('115 rollback failed: ' . trim($err));
}
if ($scalar($columns115) !== '0' || $scalar($index115) !== '0') {
    fail('115 rollback did not remove the columns and the unique index');
}
if ($scalar("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'budget_requests' AND NON_UNIQUE = 0 AND COLUMN_NAME = 'created_by'") !== '0') {
    fail('115 rollback left a unique index on created_by');
}
if ($scalar($ledger115) !== '0') {
    fail('115 rollback did not reconcile its ledger row');
}
[$code, $out] = $run();
if ($code !== 0 || !str_contains($out, 'Applying 115_add_budget_request_revision_idempotency.sql... SUCCESS')) {
    fail('forward-after-rollback did not re-apply 115');
}
if ($scalar($columns115) !== '3' || $scalar($index115) === '0' || $scalar($preRow115) !== '1') {
    fail('re-applied 115 did not restore the columns, the index, and revision 1');
}
ok('115 rollback removes columns and ledger row, and a forward run restores them');

// The unique index: one (created_by, idempotency_key) per creator, NULL keys repeat.
$insert115 = static fn (string $title, string $key): string => "INSERT INTO budget_requests "
    . "(fiscal_year, request_title, created_by, idempotency_key, content_hash) "
    . "SELECT 2569, '{$title}', MIN(id), {$key}, NULL FROM users";
[$code, , $err] = mysqlRun($mysql, [...$db, '-e', $insert115('contract-idem-a', "'contract-key'")], $pass);
if ($code !== 0) {
    fail('first request with an idempotency key was rejected: ' . trim($err));
}
[$code, , $err] = mysqlRun($mysql, [...$db, '-e', $insert115('contract-idem-b', "'contract-key'")], $pass);
if ($code === 0 || !str_contains($err, '1062')) {
    fail('a duplicate (created_by, idempotency_key) was not rejected with 1062: ' . trim($err));
}
ok('unique index rejects a duplicate (created_by, idempotency_key)');
foreach (['contract-null-a', 'contract-null-b'] as $title) {
    [$code, , $err] = mysqlRun($mysql, [...$db, '-e', $insert115($title, 'NULL')], $pass);
    if ($code !== 0) {
        fail('a request without an idempotency key was rejected: ' . trim($err));
    }
}
if ($scalar("SELECT COUNT(*) FROM budget_requests WHERE request_title LIKE 'contract-null-%' "
    . "AND idempotency_key IS NULL") !== '2') {
    fail('two requests with NULL idempotency keys did not both persist');
}
ok('unique index allows two NULL idempotency keys');

fwrite(STDOUT, "Migration contract holds.\n");
