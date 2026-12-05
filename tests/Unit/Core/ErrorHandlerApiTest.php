<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\ErrorHandler;
use PHPUnit\Framework\TestCase;

/**
 * Uncaught exceptions on /api/* must return the same envelope as
 * ApiResponse: `error` is a string message, never boolean true.
 */
final class ErrorHandlerApiTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $serverBackup;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/api/v1/whatever';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        parent::tearDown();
    }

    public function test_api_exception_payload_has_string_error(): void
    {
        ob_start();
        try {
            ErrorHandler::handleException(new \RuntimeException('boom'));
        } finally {
            $json = (string) ob_get_clean();
        }

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($decoded['success']);
        $this->assertIsString($decoded['error']);
        $this->assertNotSame('', $decoded['error']);
    }

    public function test_debug_mode_does_not_expose_exception_details(): void
    {
        $previous = $_ENV['APP_DEBUG'] ?? null;
        $_ENV['APP_DEBUG'] = 'true';
        $exception = new \RuntimeException('sensitive exception text');
        ob_start();
        try {
            ErrorHandler::handleException($exception);
        } finally {
            $json = (string) ob_get_clean();
            if ($previous === null) {
                unset($_ENV['APP_DEBUG']);
            } else {
                $_ENV['APP_DEBUG'] = $previous;
            }
        }
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($decoded['success']);
        $this->assertStringNotContainsString($exception->getMessage(), $json);
        $this->assertStringNotContainsString($exception->getFile(), $json);
    }
}