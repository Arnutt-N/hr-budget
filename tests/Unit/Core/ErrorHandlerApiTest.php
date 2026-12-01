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
}