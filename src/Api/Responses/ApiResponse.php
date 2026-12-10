<?php
/**
 * API Response Envelope
 *
 * Consistent JSON response shape for all /api/v1/* endpoints:
 *   success -> { success: true,  data: <payload>, meta?: {...} }
 *   error   -> { success: false, error: <message>, details?: {...} }
 *
 * Every method sets HTTP status + Content-Type + prints JSON + optionally exits.
 *
 * Testability: pass $exit=false so PHPUnit can capture output without
 * killing the test runner. Default true keeps production code safe.
 */

namespace App\Api\Responses;

final class ApiResponse
{
    /** Last sent body — exposed for tests */
    public static ?array $lastBody = null;
    public static ?int $lastStatus = null;

    public static function ok(mixed $data = null, array $meta = [], bool $exit = true): void
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta !== []) {
            $body['meta'] = $meta;
        }
        self::send(200, $body, $exit);
    }

    public static function created(mixed $data = null, bool $exit = true): void
    {
        self::send(201, ['success' => true, 'data' => $data], $exit);
    }

    public static function noContent(bool $exit = true): void
    {
        self::$lastStatus = 204;
        self::$lastBody = null;
        if (!headers_sent()) {
            http_response_code(204);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        if ($exit) {
            exit;
        }
    }

    public static function error(string $message, int $status = 400, ?array $details = null, bool $exit = true): void
    {
        $body = ['success' => false, 'error' => $message];
        if ($details !== null) {
            $body['details'] = $details;
        }
        self::send($status, $body, $exit);
    }

    public static function unauthorized(string $message = 'Unauthorized', bool $exit = true): void
    {
        self::error($message, 401, null, $exit);
    }

    public static function forbidden(string $message = 'Forbidden', bool $exit = true): void
    {
        self::error($message, 403, null, $exit);
    }

    public static function notFound(string $message = 'Not found', bool $exit = true): void
    {
        self::error($message, 404, null, $exit);
    }

    public static function validationFailed(array $details, string $message = 'Validation failed', bool $exit = true): void
    {
        self::error($message, 422, $details, $exit);
    }

    /** @param array<string,mixed> $body */
    private static function send(int $status, array $body, bool $exit): void
    {
        self::$lastStatus = $status;
        self::$lastBody = $body;

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
            // L3: JSON payloads carry HR/financial records — block MIME
            // sniffing and shared-cache storage on every API response.
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        // Guard: a non-UTF-8 byte from the DB makes json_encode return false,
        // which used to send a 200 with an empty body and break res.json() in
        // the SPA. SUBSTITUTE keeps the payload valid instead.
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            $json = json_encode(['success' => false, 'error' => 'Encoding failure'], JSON_UNESCAPED_UNICODE);
        }
        echo $json;

        if ($exit) {
            exit;
        }
    }
}
