<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

/**
 * Runs scripts/check_migration_contract.php against a mysql client that always
 * fails, so what a blocked push prints is observable without a MySQL server.
 */
final class CheckMigrationContractTest extends TestCase
{
    public function testSchemaFailureReportsWhatTheClientSaid(): void
    {
        $dir = sys_get_temp_dir() . '/hr_budget_contract_test_' . bin2hex(random_bytes(6));
        mkdir($dir);
        $client = $dir . '/fake_mysql.php';
        file_put_contents($client, '<?php fwrite(STDERR, "ERROR 2003: server is not running\n"); exit(1);');
        if (PHP_OS_FAMILY === 'Windows') {
            $wrapper = $dir . '/fake_mysql.bat';
            file_put_contents($wrapper, '@"' . PHP_BINARY . '" "' . $client . '" %*' . PHP_EOL);
        } else {
            $wrapper = $dir . '/fake_mysql.sh';
            file_put_contents($wrapper, "#!/bin/sh\nexec \"" . PHP_BINARY . "\" \"" . $client . "\" \"\$@\"\n");
            chmod($wrapper, 0755);
        }

        try {
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__, 3) . '/scripts/check_migration_contract.php'],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                ['MYSQL_BIN' => $wrapper] + getenv(),
            );
            self::assertIsResource($process);
            stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            self::assertSame(1, proc_close($process));
            self::assertStringContainsString(
                'cannot create the disposable schema: ERROR 2003: server is not running',
                $stderr
            );
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }
}
