<?php

declare(strict_types=1);

/**
 * Apply forward migrations from database/migrations/migrations.manifest in order.
 * Applied files are recorded in schema_migrations; the first failure stops the run.
 * Environment: DB_HOST, DB_PORT, DB_DATABASE (or DB_NAME), DB_USERNAME (or DB_USER),
 * DB_PASSWORD (or DB_PASS), MYSQL_BIN, MIGRATIONS_DIR, CONFIRM.
 *
 * DB_DATABASE/DB_USERNAME/DB_PASSWORD are the app's config/database.php names, so
 * one .env drives both the app and the runner (M9). The short aliases stay for
 * existing invocations.
 */

$root = dirname(__DIR__);
$dir = getenv('MIGRATIONS_DIR') ?: $root . '/database/migrations';
$manifest = $dir . '/migrations.manifest';
$mysql = getenv('MYSQL_BIN') ?: 'mysql';
$dbName = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: 'hr_budget');
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbUser = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'your_production_user');
// Empty string is a legitimate password (passwordless local account); only an
// unset variable falls back. Using ?: here would send the placeholder as a
// real password and fail with 1045 (M9).
$dbPass = getenv('DB_PASSWORD');
if ($dbPass === false) {
    $dbPass = getenv('DB_PASS');
}
if ($dbPass === false || $dbPass === 'your_production_pass') {
    // Placeholder (or absent) means "no password configured". An empty
    // password is the passwordless local account; it must not become the
    // placeholder string (M9). Windows proc_open also drops empty env
    // values, so callers pass either the real password or nothing.
    $dbPass = '';
}

// Only one runner may mutate the ledger at a time on this host.
$lock = fopen(sys_get_temp_dir() . '/hr_budget_migrations_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $dbName) . '.lock', 'c');
if ($lock === false) {
    fwrite(STDERR, "Error: cannot open migration lock file\n");
    exit(1);
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Error: another migration run holds the lock\n");
    exit(1);
}

// The password travels in the child environment only (see runMysql), never
// in argv and never as an empty MYSQL_PWD (an empty value makes the client
// authenticate with a password, which fails a passwordless account).

if (getenv('CONFIRM') !== 'yes') {
    if (!stream_isatty(STDIN)) {
        fwrite(STDERR, "Error: set CONFIRM=yes when running non-interactively\n");
        exit(1);
    }
    // Show the whole target so a second instance on another port is visible (M9).
    fwrite(STDOUT, "Target: {$dbHost}:{$dbPort} user={$dbUser} schema={$dbName}\nContinue? (yes/no): ");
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

/**
 * Run the mysql client. The command is passed as an argument vector (PHP 7.4
 * proc_open form), not a shell string: escapeshellarg single-quoting breaks the
 * client on cmd.exe/Windows and paths with spaces (M9).
 *
 * @param list<string> $args
 * @return array{int,string,string}
 */
function runMysql(string $mysql, array $args, ?string $password = null, ?string $stdin = null): array
{
    $cmd = [$mysql, ...$args];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    // Build the child env explicitly: MYSQL_PWD='' still makes the client
    // authenticate with a password, so an empty password must be absent.
    $env = getenv();
    if ($password !== null && $password !== '') {
        $env['MYSQL_PWD'] = $password;
    } else {
        unset($env['MYSQL_PWD']);
    }
    $process = proc_open($cmd, $descriptors, $pipes, null, $env);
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

$connect = ['-h' . $dbHost, '-P' . $dbPort, '-u' . $dbUser, $dbName];
$bootstrap = 'CREATE TABLE IF NOT EXISTS schema_migrations ('
    . 'filename VARCHAR(255) NOT NULL PRIMARY KEY, '
    . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
    . 'checksum CHAR(64) NULL) '
    . 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;'
    . "SET @has_checksum = (SELECT COUNT(*) FROM information_schema.COLUMNS "
    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations' AND COLUMN_NAME = 'checksum');"
    . "SET @ddl = IF(@has_checksum = 0, 'ALTER TABLE schema_migrations ADD COLUMN checksum CHAR(64) NULL', 'DO 0');"
    . 'PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;';
[$code, , $err] = runMysql($mysql, [...$connect, '-e', $bootstrap], $dbPass);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot create schema_migrations\n" . trim($err) . "\n");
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
    "SELECT COUNT(*) FROM schema_migrations"], $dbPass);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot read migration history\n");
    exit(1);
}
if (trim($out) === '0') {
    // 001-093 never create users/budgets; they only alter an imported snapshot.
    // Three table names alone do not prove the snapshot carries the pre-094
    // schema: a target can have all three and still lack the RBAC tables (066)
    // or the nullable attachment folder column (093), and the ledger would
    // then skip those changes forever (H6). Require the representative
    // invariants and every manifest file before recording the baseline.
    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
        . "AND TABLE_NAME IN ('users','budgets','budget_categories',"
        . "'roles','permissions','role_permissions','user_access_grants','files')"], $dbPass);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot inspect existing schema\n");
        exit(1);
    }
    $tables = array_values(array_filter(array_map('trim', explode("\n", trim($out)))));
    sort($tables);
    $expected = [
        'budget_categories', 'budgets', 'files', 'permissions',
        'role_permissions', 'roles', 'user_access_grants', 'users',
    ];
    if ($tables !== $expected) {
        fwrite(STDERR, 'Error: expected an imported snapshot with ' . implode(', ', $expected)
            . '; found ' . ($tables === [] ? 'no tables' : implode(', ', $tables)) . "\n");
        exit(1);
    }

    // Representative column invariant from 093 (nullable attachment folder id).
    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
        . "AND TABLE_NAME = 'files' AND COLUMN_NAME = 'folder_id'"], $dbPass);
    if ($code !== 0 || trim($out) !== 'YES') {
        fwrite(STDERR, "Error: files.folder_id must be nullable (093); the snapshot predates the supported baseline.\n");
        exit(1);
    }

    // Every manifest file must exist before any baseline row is written.
    foreach ($entries as $migration) {
        if (str_starts_with($migration, '094_')) {
            break;
        }
        if (!is_file($dir . '/' . $migration)) {
            fwrite(STDERR, "Error: baseline manifest file not found: {$dir}/{$migration}\n");
            exit(1);
        }
    }

    $baselineSql = '';
    foreach ($entries as $migration) {
        if (str_starts_with($migration, '094_')) {
            break;
        }
        $baselineSql .= "INSERT IGNORE INTO schema_migrations (filename) VALUES ('" . $migration . "');\n";
        fwrite(STDOUT, "BASELINE {$migration}\n");
    }
    if ($baselineSql !== '') {
        [$code] = runMysql($mysql, $connect, $dbPass, $baselineSql);
        if ($code !== 0) {
            fwrite(STDERR, "Error: cannot baseline pre-094 migrations\n");
            exit(1);
        }
    }
}

/**
 * Canonical checksum bytes: SQL compared and recorded with LF line endings.
 * A Windows checkout (autocrlf) would otherwise hash CRLF bytes and the same
 * migration would look "changed" after a checkout elsewhere (M4).
 */
function canonicalSql(string $sql): string
{
    return str_replace("\r\n", "\n", $sql);
}

function sqlChecksum(string $sql): string
{
    return hash('sha256', canonicalSql($sql));
}

foreach ($entries as $migration) {
    $file = $dir . '/' . $migration;
    if (!is_file($file)) {
        fwrite(STDERR, "Error: migration file not found: {$file}\n");
        exit(1);
    }

    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT COUNT(*), COALESCE(MAX(checksum), '') FROM schema_migrations WHERE filename = '" . $migration . "'"], $dbPass);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot read migration history\n");
        exit(1);
    }
    $history = explode("\t", trim($out));
    if ((int) ($history[0] ?? '0') !== 0) {
        $sql = (string) file_get_contents($file);
        $checksum = sqlChecksum($sql);
        $stored = $history[1] ?? '';
        if ($stored !== '' && $stored !== $checksum) {
            // Ledgers written before M4 hashed raw bytes. Accept the raw-byte
            // hash only when it is exactly this SQL's LF or CRLF form, so a
            // real SQL change is still rejected.
            $legacyLf = hash('sha256', canonicalSql($sql));
            $legacyCrlf = hash('sha256', str_replace("\n", "\r\n", canonicalSql($sql)));
            if ($stored !== $legacyLf && $stored !== $legacyCrlf) {
                fwrite(STDERR, "Error: {$migration} changed after it was applied\n");
                exit(1);
            }
            fwrite(STDOUT, "Note: {$migration} ledger checksum uses legacy raw bytes; accepting the LF/CRLF canonical pair\n");
        }
        fwrite(STDOUT, "SKIP {$migration} (already applied)\n");
        continue;
    }

    fwrite(STDOUT, "Applying {$migration}... ");
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "FAILED\n");
        exit(1);
    }
    $checksum = sqlChecksum($sql);
    $sql .= "\nINSERT INTO schema_migrations (filename, checksum) VALUES ('" . $migration
        . "', '" . $checksum . "');\n";
    [$code, , $err] = runMysql($mysql, $connect, $dbPass, $sql);
    if ($code !== 0) {
        fwrite(STDERR, "FAILED\n" . trim($err) . "\n");
        fwrite(STDERR, "Migration stopped at {$migration}; earlier migrations remain applied.\n");
        exit(1);
    }
    fwrite(STDOUT, "SUCCESS\n");
}

fwrite(STDOUT, "All migrations completed successfully.\n");
