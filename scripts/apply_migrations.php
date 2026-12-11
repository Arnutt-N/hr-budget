<?php

declare(strict_types=1);

/**
 * Apply forward migrations from database/migrations/migrations.manifest in order.
 * Applied files are recorded in schema_migrations; the first failure stops the run.
 * Environment: DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD,
 * MYSQL_BIN, MIGRATIONS_DIR, ENV_FILE, CONFIRM, BASELINE_SNAPSHOT.
 *
 * One target-resolution contract with the app: exported variables win, and the
 * app's `.env` file fills the rest, so a shell that has the file but no
 * exported vars resolves the same database the app uses. Host, port, schema,
 * and user must resolve from one of the two; there are no silent defaults.
 * The resolved target is printed before any database write (F1).
 */

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
}

// The snapshot lineage the shipped dump declares. Bump it when
// database/hr_budget_only.sql is regenerated, so a stale dump fails the
// baseline instead of being trusted (F3).
const BASELINE_LINEAGE = 'hr_budget_only.sql@fiscal-p2';

// Immutable load: an exported variable always beats the file.
$envFile = getenv('ENV_FILE') ?: $root . '/.env';
if (is_file($envFile)) {
    if (class_exists('Dotenv\\Dotenv')) {
        Dotenv\Dotenv::createImmutable(dirname($envFile), basename($envFile))->safeLoad();
    } else {
        // ponytail: vendor/ absent (before composer install) means no Dotenv.
        // Fallback parses plain KEY=value lines only (no interpolation,
        // multiline, or inline comments); run composer install for full .env.
        foreach (file($envFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim(trim($value), "\"'");
            if ($key !== '' && getenv($key) === false && !isset($_ENV[$key])) {
                $_ENV[$key] = $value;
            }
        }
    }
}
/** Exported value first, then the loaded .env (F1). */
function envValue(string $name): ?string
{
    $exported = getenv($name);

    return $exported !== false ? $exported : ($_ENV[$name] ?? ($_SERVER[$name] ?? null));
}

$dir = envValue('MIGRATIONS_DIR') ?: $root . '/database/migrations';
$manifest = $dir . '/migrations.manifest';
$mysql = envValue('MYSQL_BIN') ?: 'mysql';
// The app's config/database.php names, so one .env drives both (M9).
$dbName = envValue('DB_DATABASE');
$dbHost = envValue('DB_HOST');
$dbPort = envValue('DB_PORT');
$dbUser = envValue('DB_USERNAME');
// Empty string is a legitimate password (passwordless local account); only an
// unset variable falls back. Using ?: here would send the placeholder as a
// real password and fail with 1045 (M9).
$dbPass = envValue('DB_PASSWORD') ?? '';
if ($dbPass === 'your_production_pass') {
    $dbPass = '';
}

// An unattended release must never fall back to a guess: resolve every part of
// the target explicitly, then print it (credentials omitted) before any write.
$missing = [];
foreach ([
    'DB_HOST' => $dbHost,
    'DB_PORT' => $dbPort,
    'DB_DATABASE' => $dbName,
    'DB_USERNAME' => $dbUser,
] as $name => $value) {
    if ($value === null || $value === '') {
        $missing[] = $name;
    }
}
if ($missing !== []) {
    fwrite(STDERR, 'Error: no migration target: set ' . implode(', ', $missing)
        . ' in the environment or in the app .env (' . $envFile . ")\n");
    exit(1);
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

// Show the whole target before ANY write, attended or not (F1). A second
// instance on another port is visible here.
fwrite(STDOUT, "Target: {$dbHost}:{$dbPort} user={$dbUser} schema={$dbName}\n");

if (envValue('CONFIRM') !== 'yes') {
    if (!stream_isatty(STDIN)) {
        fwrite(STDERR, "Error: set CONFIRM=yes when running non-interactively\n");
        exit(1);
    }
    fwrite(STDOUT, 'Continue? (yes/no): ');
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

// ---------------------------------------------------------------------------
// Pre-flight. Nothing below writes to the target: a package missing a manifest
// file or a schema without the declared snapshot lineage fails here, leaving
// schema and ledger untouched (F3).
// ---------------------------------------------------------------------------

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

// Validate the whole manifest/package BEFORE opening the target for writes.
// The old loop stopped at 094_, so a package missing a later file only failed
// after the baseline and earlier forwards had already been applied (F3).
foreach ($entries as $migration) {
    if (!is_file($dir . '/' . $migration)) {
        fwrite(STDERR, "Error: migration file not found: {$dir}/{$migration}\n");
        exit(1);
    }
}


// Read target state without creating anything yet.
[$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
    . "AND TABLE_NAME = 'schema_migrations'"], $dbPass);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot inspect migration history\n");
    exit(1);
}
$ledgerExists = trim($out) !== '0';

$historyCount = 0;
if ($ledgerExists) {
    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT COUNT(*) FROM schema_migrations"], $dbPass);
    if ($code !== 0) {
        fwrite(STDERR, "Error: cannot read migration history\n");
        exit(1);
    }
    $historyCount = (int) trim($out);
}

// A database created before fiscal P2 has no history table. Mark pre-P2
// migrations as applied so only the fiscal migrations (094+) run on it. The
// baseline claims the pre-094 sequence is already in the schema, so every
// invariant it relies on must be proven first: representative tables, the 093
// column, and the snapshot's declared lineage (F3). Table names alone do not
// prove lineage, because another schema can carry those names and still lack
// earlier changes.
$needsBaseline = !$ledgerExists || $historyCount === 0;
if ($needsBaseline) {    // 001-093 never create users/budgets; they only alter an imported snapshot.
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

    // Declared snapshot lineage. The shipped dump records the snapshot that
    // produced this schema; a target imported from an older, unlisted dump
    // fails here instead of being silently marked as carrying 001-093 (F3).
    $expectedLineage = envValue('BASELINE_SNAPSHOT') ?: BASELINE_LINEAGE;
    [$code, $out] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
        "SELECT snapshot FROM schema_snapshot_lineage WHERE id = 1"], $dbPass);
    if ($code !== 0 || trim($out) !== $expectedLineage) {
        $found = trim($out) === '' ? 'no lineage declared' : 'lineage "' . trim($out) . '"';
        fwrite(STDERR, "Error: baseline requires the snapshot lineage \"{$expectedLineage}\"; found {$found}.\n"
            . "Import the current database/hr_budget_only.sql, or set BASELINE_SNAPSHOT to the declared lineage.\n");
        exit(1);
    }
}

// ---------------------------------------------------------------------------
// Writes start here.
// ---------------------------------------------------------------------------
$bootstrap = 'CREATE TABLE IF NOT EXISTS schema_migrations ('
    . 'filename VARCHAR(255) NOT NULL PRIMARY KEY, '
    . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
    . 'checksum CHAR(64) NULL) '
    . 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;'
    . "SET @has_checksum = (SELECT COUNT(*) FROM information_schema.COLUMNS "
    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations' AND COLUMN_NAME = 'checksum');"
    . "SET @ddl = IF(@has_checksum = 0, 'ALTER TABLE schema_migrations ADD COLUMN checksum CHAR(64) NULL', 'DO 0');"
    . 'PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;';
[$code, , $err] = runMysql($mysql, [...$connect, '-e', $bootstrap], $dbPass);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot create schema_migrations\n" . trim($err) . "\n");
    exit(1);
}

if ($needsBaseline) {
    $baselineSql = "START TRANSACTION;\n";
    $baselineNames = [];
    foreach ($entries as $migration) {
        if (str_starts_with($migration, '094_')) {
            break;
        }
        $baselineSql .= "INSERT IGNORE INTO schema_migrations (filename) VALUES ('" . $migration . "');\n";
        $baselineNames[] = $migration;
    }
    if ($baselineNames !== []) {
        $baselineSql .= "COMMIT;\n";
        [$code, , $err] = runMysql($mysql, $connect, $dbPass, $baselineSql);
        if ($code !== 0) {
            fwrite(STDERR, "Error: cannot baseline pre-094 migrations\n" . trim($err) . "\n");
            exit(1);
        }
        foreach ($baselineNames as $migration) {
            fwrite(STDOUT, "BASELINE {$migration}\n");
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

[$code, $historyOut, $err] = runMysql($mysql, [...$connect, '-N', '-B', '-e',
    'SELECT filename, COALESCE(checksum, \'\') FROM schema_migrations'], $dbPass);
if ($code !== 0) {
    fwrite(STDERR, "Error: cannot read migration history\n" . trim($err) . "\n");
    exit(1);
}
$applied = [];
foreach (explode("\n", trim($historyOut)) as $line) {
    if ($line === '') {
        continue;
    }
    $parts = explode("\t", $line, 2);
    $applied[$parts[0]] = $parts[1] ?? '';
}

foreach ($entries as $migration) {
    $file = $dir . '/' . $migration;
    if (!is_file($file)) {
        fwrite(STDERR, "Error: migration file not found: {$file}\n");
        exit(1);
    }

    if (array_key_exists($migration, $applied)) {
        $sql = (string) file_get_contents($file);
        $checksum = sqlChecksum($sql);
        $stored = $applied[$migration];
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
    [$code, , $err] = runMysql($mysql, $connect, $dbPass, $sql);
    if ($code !== 0) {
        fwrite(STDERR, "FAILED\n" . trim($err) . "\n");
        fwrite(STDERR, "Migration stopped at {$migration}; earlier migrations remain applied.\n");
        exit(1);
    }
    $ledgerSql = "INSERT INTO schema_migrations (filename, checksum) VALUES ('" . $migration . "', '" . $checksum . "');";
    [$code, , $err] = runMysql($mysql, [...$connect, '-e', $ledgerSql], $dbPass);
    if ($code !== 0) {
        fwrite(STDERR, "FAILED recording ledger\n" . trim($err) . "\n");
        exit(1);
    }
    fwrite(STDOUT, "SUCCESS\n");
}

fwrite(STDOUT, "All migrations completed successfully.\n");
