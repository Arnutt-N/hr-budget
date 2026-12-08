<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

/**
 * Exercises scripts/apply_migrations.php against a fake mysql CLI so the
 * baseline guard, checksum ledger, and argv handling are observable without
 * a live MySQL server.
 */
final class ApplyMigrationsTest extends TestCase
{
    /** Pre-094 snapshot tables the runner's baseline guard requires (H6). */
    private const FULL_SNAPSHOT = 'users,budgets,budget_categories,roles,permissions,role_permissions,user_access_grants,files';

    private string $workDir;
    private string $migrationsDir;
    private string $logFile;
    private string $ledgerFile;
    private string $fakeMysql;
    /** Per-test schema name, so the runner's lock file never collides with a straggler run. */
    private string $dbName;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/hr_budget_migration_test_' . bin2hex(random_bytes(6));
        $this->migrationsDir = $this->workDir . '/migrations';
        $this->logFile = $this->workDir . '/argv.log';
        $this->ledgerFile = $this->workDir . '/ledger';
        $this->dbName = 'hr_budget_test_fake_' . bin2hex(random_bytes(4));
        mkdir($this->migrationsDir, 0777, true);
        file_put_contents($this->migrationsDir . '/migrations.manifest', "093_test.sql\n");
        file_put_contents($this->migrationsDir . '/093_test.sql', "SELECT 1;\n");

        $phpClient = $this->workDir . '/fake_mysql.php';
        file_put_contents($phpClient, <<<'PHP'
<?php
$log = getenv('FAKE_MYSQL_LOG');
file_put_contents($log, json_encode($argv) . "\n", FILE_APPEND);
$stdin = stream_get_contents(STDIN);
if ($stdin !== '') {
    file_put_contents($log, "STDIN: " . $stdin . "\n", FILE_APPEND);
    if (preg_match("/INSERT INTO schema_migrations \\(filename, checksum\\) VALUES \\('([^']+)', '([^']+)'\\)/", $stdin, $m)) {
        file_put_contents(getenv('FAKE_MYSQL_LEDGER'), $m[1] . "\t" . $m[2]);
    }
    exit(0);
}
$query = $argv[count($argv) - 1] ?? '';
$response = '';
if (str_contains($query, "TABLE_NAME = 'schema_migrations'")) {
    // Ledger-table existence probe (no write).
    $response = '1';
}
if (str_contains($query, 'SELECT COUNT(*) FROM schema_migrations')) {
    $response = file_exists(getenv('FAKE_MYSQL_LEDGER')) ? "1\t" : "0\t";
}
if (str_contains($query, 'information_schema.TABLES')) {
    $response = implode("\n", array_filter(explode(',', (string) getenv('FAKE_MYSQL_TABLES'))));
}
if (str_contains($query, 'information_schema.COLUMNS')) {
    // files.folder_id nullability invariant (093); overridable per test.
    $response = (string) (getenv('FAKE_MYSQL_FOLDER_NULLABLE') ?: 'YES');
}
if (str_contains($query, 'SELECT snapshot FROM schema_snapshot_lineage')) {
    $response = (string) (getenv('FAKE_MYSQL_LINEAGE') ?: 'hr_budget_only.sql@fiscal-p2');
}
if (str_contains($query, 'COALESCE(MAX(checksum)')) {
    $ledger = file_exists(getenv('FAKE_MYSQL_LEDGER')) ? file_get_contents(getenv('FAKE_MYSQL_LEDGER')) : '';
    $response = $ledger === '' ? "0\t" : "1\t" . explode("\t", $ledger)[1];
}
file_put_contents($log, 'RESPONSE: ' . json_encode($response) . "\n", FILE_APPEND);
echo $response;
PHP);

        if (PHP_OS_FAMILY === 'Windows') {
            $wrapper = $this->workDir . '/fake_mysql.bat';
            file_put_contents($wrapper, '@echo off' . PHP_EOL
                . '"' . PHP_BINARY . '" "' . $phpClient . '" %*' . PHP_EOL);
        } else {
            $wrapper = $this->workDir . '/fake_mysql.sh';
            file_put_contents($wrapper, "#!/bin/sh\nexec \"" . PHP_BINARY . "\" \"" . $phpClient . "\" \"\$@\"\n");
            chmod($wrapper, 0755);
        }
        $this->fakeMysql = $wrapper;
    }

    protected function tearDown(): void
    {
        putenv('MYSQL_PWD');
        putenv('FAKE_MYSQL_LOG');
        putenv('FAKE_MYSQL_LEDGER');
        putenv('FAKE_MYSQL_TABLES');
        putenv('FAKE_MYSQL_FOLDER_NULLABLE');
        putenv('FAKE_MYSQL_LINEAGE');
        putenv('ENV_FILE');
        $this->removeTree($this->workDir);
        parent::tearDown();
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /** @return array{int,string,string} */
    private function runRunner(string $tables, ?string $ledger = null, string $folderNullable = 'YES'): array
    {
        if ($ledger !== null) {
            file_put_contents($this->ledgerFile, $ledger);
        } else {
            @unlink($this->ledgerFile);
        }
        file_put_contents($this->logFile, '');
        putenv('FAKE_MYSQL_LOG=' . $this->logFile);
        putenv('FAKE_MYSQL_LEDGER=' . $this->ledgerFile);
        putenv('FAKE_MYSQL_TABLES=' . $tables);

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 3) . '/scripts/apply_migrations.php');
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $env = [
            'PATH' => getenv('PATH'),
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'MYSQL_BIN' => $this->fakeMysql,
            'MIGRATIONS_DIR' => $this->migrationsDir,
            // The app's names, which are what exercises the one-.env contract;
            // the exported names win over the (absent) file (F1).
            'DB_DATABASE' => $this->dbName,
            'DB_USERNAME' => 'fake',
            'DB_PASSWORD' => 'fake-pass',
            'DB_HOST' => 'fake-host',
            'DB_PORT' => '3306',
            'CONFIRM' => 'yes',
            'FAKE_MYSQL_LOG' => $this->logFile,
            'FAKE_MYSQL_LEDGER' => $this->ledgerFile,
            'FAKE_MYSQL_TABLES' => $tables,
            'FAKE_MYSQL_FOLDER_NULLABLE' => $folderNullable,
            'FAKE_MYSQL_LINEAGE' => getenv('FAKE_MYSQL_LINEAGE') ?: 'hr_budget_only.sql@fiscal-p2',
        ];
        $process = proc_open($cmd, $descriptors, $pipes, null, $env);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }

    public function test_empty_database_is_rejected_without_baselining(): void
    {
        [$code, , $err] = $this->runRunner('');

        self::assertSame(1, $code);
        self::assertStringContainsString('expected an imported snapshot', $err);
        self::assertStringNotContainsString('BASELINE', (string) file_get_contents($this->logFile));
    }

    public function test_legacy_schema_is_baselined_in_one_session_without_password_in_argv(): void
    {
        [$code, $out, $err] = $this->runRunner(self::FULL_SNAPSHOT);

        self::assertSame(0, $code, 'stderr=' . $err);
        self::assertStringContainsString('BASELINE', $out, 'log=' . (string) file_get_contents($this->logFile));
        $log = (string) file_get_contents($this->logFile);
        self::assertStringNotContainsString('fake-pass', $log);
        self::assertStringContainsString('INSERT IGNORE INTO schema_migrations', $log);
        self::assertStringContainsString('INSERT INTO schema_migrations (filename, checksum)', $log);
    }

    public function test_snapshot_missing_rbac_tables_is_not_baselined(): void
    {
        // The old three-name guard accepted this and skipped 066 forever (H6).
        [$code, , $err] = $this->runRunner('users,budgets,budget_categories,files');

        self::assertSame(1, $code);
        self::assertStringContainsString('expected an imported snapshot', $err);
        self::assertStringNotContainsString('BASELINE', (string) file_get_contents($this->logFile));
    }

    public function test_snapshot_with_non_nullable_folder_id_is_not_baselined(): void
    {
        [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT, null, 'NO');

        self::assertSame(1, $code);
        self::assertStringContainsString('files.folder_id must be nullable', $err);
        self::assertStringNotContainsString('BASELINE', (string) file_get_contents($this->logFile));
    }

    public function test_app_env_names_and_port_reach_the_mysql_client(): void
    {
        // M9: the app config uses DB_DATABASE/DB_USERNAME/DB_PASSWORD and
        // DB_PORT; one .env must drive the runner too.
        @unlink($this->ledgerFile);
        file_put_contents($this->logFile, '');
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 3) . '/scripts/apply_migrations.php');
        $env = [
            'PATH' => getenv('PATH'),
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'MYSQL_BIN' => $this->fakeMysql,
            'MIGRATIONS_DIR' => $this->migrationsDir,
            'DB_DATABASE' => 'app_db',
            'DB_USERNAME' => 'app_user',
            'DB_PASSWORD' => 'app-pass',
            'DB_HOST' => 'db-host',
            'DB_PORT' => '3307',
            'CONFIRM' => 'yes',
            'FAKE_MYSQL_LOG' => $this->logFile,
            'FAKE_MYSQL_LEDGER' => $this->ledgerFile,
            'FAKE_MYSQL_TABLES' => self::FULL_SNAPSHOT,
            'FAKE_MYSQL_FOLDER_NULLABLE' => 'YES',
        ];
        $process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);

        $log = (string) file_get_contents($this->logFile);
        self::assertStringContainsString('-hdb-host', $log);
        self::assertStringContainsString('-P3307', $log);
        self::assertStringContainsString('-uapp_user', $log);
        self::assertStringContainsString('app_db', $log);
        self::assertStringNotContainsString('app-pass', $log, 'password must stay out of argv');
    }

    public function test_rollback_ledger_reconcile_makes_the_next_forward_run_apply_again(): void
    {
        // Applied once (ledger seeded by the fake from the runner's own INSERT).
        [$code] = $this->runRunner(self::FULL_SNAPSHOT);
        self::assertSame(0, $code);
        $ledger = (string) file_get_contents($this->ledgerFile);
        self::assertNotSame('', $ledger);

        // A second run still sees the ledger and skips.
        [$code, $out] = $this->runRunner(self::FULL_SNAPSHOT, $ledger);
        self::assertSame(0, $code);
        self::assertStringContainsString('SKIP 093_test.sql', $out);

        // The rollback file's guarded schema_migrations DELETE removes the row;
        // emulate that on the fake ledger, then the forward run re-applies (H5).
        [, $out] = $this->runRunner(self::FULL_SNAPSHOT, '');
        self::assertStringContainsString('Applying 093_test.sql', $out);
        self::assertStringNotContainsString('SKIP 093_test.sql', $out);
    }

    public function test_rollback_sql_reconciles_the_ledger_entry(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/migrations/101_rollback_vault_permissions.sql');

        self::assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''101_vault_permissions.sql''",
            $sql,
            'the rollback must remove its forward ledger row so a forward run re-applies it'
        );
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_101_vault_seed', $sql);
        self::assertStringContainsString('DROP TABLE IF EXISTS migration_101_vault_seed;', $sql);
    }

    public function test_changed_migration_is_rejected(): void
    {
        [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT, "093_test.sql\t" . str_repeat('0', 64));

        self::assertSame(1, $code);
        self::assertStringContainsString('changed after it was applied', $err);
    }

    public function test_crlf_checkout_still_matches_an_lf_ledger_checksum(): void
    {
        // Same SQL, checked out with CRLF line endings; the ledger holds the
        // canonical (LF) hash the runner recorded elsewhere (M4).
        file_put_contents($this->migrationsDir . '/093_test.sql', "SELECT 1;\r\n");
        $canonical = hash('sha256', "SELECT 1;\n");

        [$code, $out, $err] = $this->runRunner(self::FULL_SNAPSHOT, "093_test.sql\t{$canonical}");

        self::assertSame(0, $code, 'stderr=' . $err);
        self::assertStringContainsString('SKIP 093_test.sql', $out);
        self::assertStringNotContainsString('changed after it was applied', $err);
    }

    public function test_legacy_raw_crlf_ledger_hash_is_accepted(): void
    {
        // Ledgers written before M4 hashed raw bytes; a legacy Windows ledger
        // holds the CRLF hash of the same SQL.
        file_put_contents($this->migrationsDir . '/093_test.sql', "SELECT 1;\r\n");
        $legacyCrlf = hash('sha256', "SELECT 1;\r\n");

        [$code, $out, $err] = $this->runRunner(self::FULL_SNAPSHOT, "093_test.sql\t{$legacyCrlf}");

        self::assertSame(0, $code, 'stderr=' . $err);
        self::assertStringContainsString('SKIP 093_test.sql', $out);
        self::assertStringContainsString('legacy raw bytes', $out);
    }

    public function test_a_real_sql_change_still_fails_under_legacy_checksums(): void
    {
        file_put_contents($this->migrationsDir . '/093_test.sql', "SELECT 2;\r\n");
        $legacyCrlf = hash('sha256', "SELECT 1;\r\n");

        [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT, "093_test.sql\t{$legacyCrlf}");

        self::assertSame(1, $code);
        self::assertStringContainsString('changed after it was applied', $err);
    }

    public function test_runner_fails_fast_when_another_run_holds_the_lock(): void
    {
        $lockPath = sys_get_temp_dir() . '/hr_budget_migrations_' . $this->dbName . '.lock';
        $handle = fopen($lockPath, 'c');
        self::assertIsResource($handle);
        self::assertTrue(flock($handle, LOCK_EX));

        try {
            [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT);
            self::assertSame(1, $code);
            self::assertStringContainsString('another migration run holds the lock', $err);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * F1: with nothing exported, the runner must resolve the same target the
     * app does from its .env file, print it, and use it.
     */
    public function test_target_resolves_from_the_app_env_file(): void
    {
        @unlink($this->ledgerFile);
        file_put_contents($this->logFile, '');
        $envFile = $this->workDir . '/app.env';
        file_put_contents($envFile, "DB_HOST=env-host\nDB_PORT=3399\nDB_DATABASE=env_db\nDB_USERNAME=env_user\nDB_PASSWORD=env-pass\n");

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 3) . '/scripts/apply_migrations.php');
        $env = [
            'PATH' => getenv('PATH'),
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'MYSQL_BIN' => $this->fakeMysql,
            'MIGRATIONS_DIR' => $this->migrationsDir,
            'ENV_FILE' => $envFile,
            'CONFIRM' => 'yes',
            'FAKE_MYSQL_LOG' => $this->logFile,
            'FAKE_MYSQL_LEDGER' => $this->ledgerFile,
            'FAKE_MYSQL_TABLES' => self::FULL_SNAPSHOT,
            'FAKE_MYSQL_FOLDER_NULLABLE' => 'YES',
        ];
        $process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertStringContainsString('Target: env-host:3399 user=env_user schema=env_db', (string) $out);
        $log = (string) file_get_contents($this->logFile);
        self::assertStringContainsString('-henv-host', $log);
        self::assertStringContainsString('-P3399', $log);
        self::assertStringContainsString('env_db', $log);
        self::assertStringNotContainsString('env-pass', $log, 'password must stay out of argv');
    }

    /** F1: an exported target wins over the .env file. */
    public function test_exported_target_beats_the_env_file(): void
    {
        @unlink($this->ledgerFile);
        file_put_contents($this->logFile, '');
        $envFile = $this->workDir . '/app.env';
        file_put_contents($envFile, "DB_HOST=env-host\nDB_PORT=3399\nDB_DATABASE=env_db\nDB_USERNAME=env_user\n");

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 3) . '/scripts/apply_migrations.php');
        $env = [
            'PATH' => getenv('PATH'),
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'MYSQL_BIN' => $this->fakeMysql,
            'MIGRATIONS_DIR' => $this->migrationsDir,
            'ENV_FILE' => $envFile,
            'CONFIRM' => 'yes',
            'DB_HOST' => 'exported-host',
            'DB_PORT' => '3400',
            'DB_DATABASE' => 'exported_db',
            'DB_USERNAME' => 'exported_user',
            'DB_PASSWORD' => '',
            'FAKE_MYSQL_LOG' => $this->logFile,
            'FAKE_MYSQL_LEDGER' => $this->ledgerFile,
            'FAKE_MYSQL_TABLES' => self::FULL_SNAPSHOT,
            'FAKE_MYSQL_FOLDER_NULLABLE' => 'YES',
        ];
        $process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertStringContainsString('Target: exported-host:3400 user=exported_user schema=exported_db', (string) $out);
    }

    /** F3: a missing manifest file fails before the baseline writes anything. */
    public function test_missing_tail_migration_fails_before_any_write(): void
    {
        file_put_contents($this->migrationsDir . '/migrations.manifest', "093_test.sql\n109_missing_tail.sql\n");

        [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT);

        self::assertSame(1, $code);
        self::assertStringContainsString('migration file not found', $err);
        $log = (string) file_get_contents($this->logFile);
        self::assertStringNotContainsString('BASELINE', $log, 'a missing file must fail before the baseline');
        self::assertStringNotContainsString('INSERT IGNORE INTO schema_migrations', $log);
    }

    /** F3: a baseline requires the declared snapshot lineage. */
    public function test_baseline_requires_the_declared_snapshot_lineage(): void
    {
        putenv('FAKE_MYSQL_LINEAGE=older_snapshot.sql');
        try {
            [$code, , $err] = $this->runRunner(self::FULL_SNAPSHOT);
            self::assertSame(1, $code);
            self::assertStringContainsString('baseline requires the snapshot lineage', $err);
            self::assertStringNotContainsString('BASELINE', (string) file_get_contents($this->logFile));
        } finally {
            putenv('FAKE_MYSQL_LINEAGE');
        }
    }
}
