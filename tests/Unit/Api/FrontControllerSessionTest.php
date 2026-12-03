<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;

/**
 * Verifies front-controller session lifecycle in public/index.php:
 *  - ThaID endpoints keep the PHP session active so controller mutations persist.
 *  - Regular stateless /api/* endpoints do not start a PHP session.
 */
final class FrontControllerSessionTest extends TestCase
{
    private string $savePath;

    protected function setUp(): void
    {
        $this->savePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hr_budget_sess_' . bin2hex(random_bytes(6));
        mkdir($this->savePath, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->savePath)) {
            $files = glob($this->savePath . DIRECTORY_SEPARATOR . '*') ?: [];
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($this->savePath);
        }
    }

    public function test_thaid_flash_keeps_session_active_and_persists_unset(): void
    {
        $sessionId = $this->runPhpSnippet(
            'ini_set("session.use_strict_mode", "1"); session_start(); $_SESSION["flash_error"] = "stale_error"; $id = session_id(); session_write_close(); echo $id;'
        );
        $this->assertNotSame('', $sessionId);

        $indexPath = dirname(__DIR__, 3) . '/public/index.php';
        $dispatch = $this->runPhpSnippet(sprintf(
            '$_SERVER["REQUEST_URI"] = "/api/v1/auth/thaid/flash";
            $_SERVER["REQUEST_METHOD"] = "GET";
            $_COOKIE[session_name()] = %s;
            ob_start();
            require %s;
            $body = ob_get_clean();
            echo json_encode(["status" => session_status(), "body" => json_decode((string) $body, true)]);',
            var_export($sessionId, true),
            var_export($indexPath, true)
        ));

        $result = json_decode($dispatch, true);
        $this->assertIsArray($result, 'Front controller output: ' . $dispatch);
        $this->assertSame(PHP_SESSION_ACTIVE, $result['status']);
        $this->assertSame('stale_error', $result['body']['data']['message'] ?? null);

        $after = $this->runPhpSnippet(sprintf(
            'ini_set("session.use_strict_mode", "1"); $_COOKIE[session_name()] = %s; session_start(); echo json_encode(["has_flash" => array_key_exists("flash_error", $_SESSION)]); session_write_close();',
            var_export($sessionId, true)
        ));
        $afterData = json_decode($after, true);
        $this->assertIsArray($afterData, 'Post-request session check: ' . $after);
        $this->assertFalse($afterData['has_flash']);
    }

    public function test_non_thaid_api_route_skips_session_init(): void
    {
        $indexPath = dirname(__DIR__, 3) . '/public/index.php';
        $dispatch = $this->runPhpSnippet(sprintf(
            '$_SERVER["REQUEST_URI"] = "/api/v1/health";
            $_SERVER["REQUEST_METHOD"] = "GET";
            ob_start();
            register_shutdown_function(function () {
                $body = ob_get_clean();
                echo json_encode(["status" => session_status(), "body" => json_decode((string) $body, true)]);
            });
            require %s;',
            var_export($indexPath, true)
        ));

        $result = json_decode($dispatch, true);
        $this->assertIsArray($result, 'Front controller output: ' . $dispatch);
        $this->assertSame(PHP_SESSION_NONE, $result['status']);
        $this->assertTrue($result['body']['success'] ?? false);
    }

    public function test_thaid_status_skips_session_init(): void
    {
        $indexPath = dirname(__DIR__, 3) . '/public/index.php';
        $dispatch = $this->runPhpSnippet(sprintf(
            '$_SERVER["REQUEST_URI"] = "/api/v1/auth/thaid/status";
            $_SERVER["REQUEST_METHOD"] = "GET";
            ob_start();
            register_shutdown_function(function () {
                $body = ob_get_clean();
                echo json_encode(["status" => session_status(), "body" => json_decode((string) $body, true)]);
            });
            require %s;',
            var_export($indexPath, true)
        ));

        $result = json_decode($dispatch, true);
        $this->assertIsArray($result, 'Front controller output: ' . $dispatch);
        $this->assertSame(PHP_SESSION_NONE, $result['status']);
        $this->assertTrue($result['body']['success'] ?? false);
    }

    public function test_thaid_callback_error_persists_flash_error_across_requests(): void
    {
        $sessionId = $this->runPhpSnippet(
            'ini_set("session.use_strict_mode", "1"); session_start(); $id = session_id(); session_write_close(); echo $id;'
        );
        $this->assertNotSame('', $sessionId);

        $indexPath = dirname(__DIR__, 3) . '/public/index.php';
        $dispatch = $this->runPhpSnippet(sprintf(
            '$_SERVER["REQUEST_URI"] = "/api/v1/auth/thaid/callback?error=access_denied";
            $_SERVER["REQUEST_METHOD"] = "GET";
            $_COOKIE[session_name()] = %s;
            ob_start();
            register_shutdown_function(function () {
                ob_end_clean();
                echo json_encode(["status" => session_status(), "flash" => $_SESSION["flash_error"] ?? null]);
            });
            require %s;',
            var_export($sessionId, true),
            var_export($indexPath, true)
        ));

        $result = json_decode($dispatch, true);
        $this->assertIsArray($result);
        $this->assertSame(PHP_SESSION_ACTIVE, $result['status']);
        $this->assertNotEmpty($result['flash']);

        $after = $this->runPhpSnippet(sprintf(
            'ini_set("session.use_strict_mode", "1"); $_COOKIE[session_name()] = %s; session_start(); echo json_encode(["flash" => $_SESSION["flash_error"] ?? null]); session_write_close();',
            var_export($sessionId, true)
        ));
        $afterData = json_decode($after, true);
        $this->assertSame($result['flash'], $afterData['flash'] ?? null);
    }

    private function runPhpSnippet(string $code): string
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $cmd = [
            PHP_BINARY,
            '-d',
            'session.save_path=' . $this->savePath,
            '-d',
            'display_errors=1',
        ];
        $process = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__, 3));
        $this->assertIsResource($process);

        fwrite($pipes[0], "<?php\n" . $code);
        fclose($pipes[0]);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exit = proc_close($process);
        $this->assertSame(0, $exit, "Subprocess exited with {$exit}. stderr: {$stderr}\nstdout: {$stdout}");

        return trim($stdout);
    }
}
