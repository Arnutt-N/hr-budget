<?php
/**
 * JWT Helper
 *
 * Thin wrapper around firebase/php-jwt v6+ so application code
 * doesn't need to know about Key objects or exception hierarchy.
 */

namespace App\Core;

use Firebase\JWT\JWT as FirebaseJwt;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;

final class Jwt
{
    private static ?array $config = null;

    /**
     * Issue a signed JWT containing subject + optional claims.
     *
     * @param int                  $userId  sub claim (stored as string per RFC 7519)
     * @param array<string,mixed>  $claims  extra claims to merge into payload
     */
    public static function issue(int $userId, array $claims = []): string
    {
        $cfg = self::config();
        $nowMs = (int) floor(microtime(true) * 1000);
        $now = intdiv($nowMs, 1000);
        $payload = array_merge([
            'iss' => $_ENV['APP_URL'] ?? 'hr_budget',
            'iat' => $now,
            'iat_ms' => $nowMs,
            'exp' => $now + $cfg['jwt_ttl'],
            'sub' => (string) $userId,
            'jti' => bin2hex(random_bytes(16)),
        ], $claims);

        if (random_int(1, 100) === 1) {
            self::gcRevoked();
        }

        return FirebaseJwt::encode($payload, $cfg['jwt_secret'], $cfg['jwt_algo']);
    }

    /**
     * Verify a JWT string and return its payload as an array.
     * Returns null if the token is missing, malformed, expired, or signature is wrong.
     *
     * @return array<string,mixed>|null
     */
    public static function verify(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $cfg = self::config();

        try {
            $decoded = FirebaseJwt::decode($token, new Key($cfg['jwt_secret'], $cfg['jwt_algo']));
            $payload = (array) $decoded;
            if (isset($payload['jti']) && self::isRevoked((string) $payload['jti'])) {
                error_log('[jwt] token revoked');
                return null;
            }
            if (
                isset($payload['sub'], $payload['iat'])
                && self::isUserRevoked(
                    (int) $payload['sub'],
                    (int) $payload['iat'],
                    null,
                    isset($payload['iat_ms']) ? (int) $payload['iat_ms'] : null,
                )
            ) {
                error_log('[jwt] token superseded by password change or deactivation');
                return null;
            }
            return $payload;
        } catch (ExpiredException $e) {
            // Expired tokens are expected at end of TTL — log at notice, not error.
            error_log('[jwt] token expired: ' . $e->getMessage());
            return null;
        } catch (\Throwable $e) {
            // Malformed / tampered / wrong algorithm / signature mismatch.
            // Client response stays uniform (401), but surface *why* server-side
            // so debugging does not require display_errors in production.
            error_log('[jwt] verify failed: ' . $e::class . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Minimum JWT secret length (bytes). HS256 requires ≥ 32 bytes of entropy
     * to resist signature forgery. Anything shorter is unsafe.
     */
    private const MIN_SECRET_LENGTH = 32;

    /** @var list<string> Known insecure/placeholder values that must never ship. */
    private const FORBIDDEN_SECRETS = [
        '',
        'replace-with-random-64-hex-chars',
        'your-secret-here',
        'changeme',
    ];

    /** @return array<string,mixed> */
    private static function config(): array
    {
        if (self::$config === null) {
            self::$config = require __DIR__ . '/../../config/api.php';
            self::assertSecretSafe((string) (self::$config['jwt_secret'] ?? ''));
        }
        return self::$config;
    }

    /**
     * Revoke a token by its jti until its expiry timestamp.
     */
    public static function revoke(string $jti, int $exp, ?string $dir = null): void
    {
        if ($jti === '') {
            return;
        }
        $path = self::revokePath($jti, $dir);
        $ok = @file_put_contents($path, (string) $exp, LOCK_EX);
        if ($ok === false) {
            throw new \RuntimeException('JWT revocation store is not writable: ' . dirname($path));
        }
    }

    /**
     * Revoke every token minted before $before (unix seconds, default now) for a
     * user, so a password reset or deactivation cannot be outlived by an
     * already-issued cookie. The cutoff is stored in milliseconds so a token
     * issued right after the revocation is not caught by it.
     */
    public static function revokeUser(int $userId, int $before = 0, ?string $dir = null): string
    {
        $cutoffMs = $before > 0 ? $before * 1000 : (int) floor(microtime(true) * 1000);
        $path = self::userRevokePath($userId, $dir);
        $payload = (string) $cutoffMs;
        $ok = @file_put_contents($path, $payload, LOCK_EX);
        if ($ok === false) {
            throw new \RuntimeException('JWT revocation store is not writable: ' . dirname($path));
        }
        return $payload;
    }

    /** Snapshot the current user marker so a failed DB write can restore it. */
    public static function snapshotUserRevocation(int $userId, ?string $dir = null): ?string
    {
        $path = self::userRevokePath($userId, $dir);
        if (!is_file($path)) {
            return null;
        }
        $content = @file_get_contents($path);
        return $content === false ? null : $content;
    }

    /** Restore a marker snapshot after a failed write, or remove a new marker. */
    public static function restoreUserRevocation(
        int $userId,
        ?string $snapshot,
        ?string $expectedCurrent = null,
        ?string $dir = null,
    ): void {
        $path = self::userRevokePath($userId, $dir);
        if ($expectedCurrent !== null) {
            $current = @file_get_contents($path);
            if ($current !== $expectedCurrent) {
                return;
            }
        }
        if ($snapshot === null) {
            if (is_file($path) && !@unlink($path)) {
                throw new \RuntimeException('JWT revocation store is not writable: ' . dirname($path));
            }
            return;
        }
        if (@file_put_contents($path, $snapshot, LOCK_EX) === false) {
            throw new \RuntimeException('JWT revocation store is not writable: ' . dirname($path));
        }
    }

    /**
     * True when the user's tokens were invalidated at or after this token's
     * issue time. A token without iat_ms falls back to the start of its iat
     * second, which errs toward revoking. Markers are garbage-collected once
     * their own TTL elapses.
     */
    public static function isUserRevoked(int $userId, int $iat, ?string $dir = null, ?int $iatMs = null): bool
    {
        $path = self::userRevokePath($userId, $dir);
        if (!is_file($path)) {
            return false;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return true; // fail closed if the revocation marker cannot be read
        }
        $cutoffMs = self::cutoffMs((int) $raw);
        $ttl = (int) (self::config()['jwt_ttl'] ?? 86400);
        if ($cutoffMs > 0 && time() >= intdiv($cutoffMs, 1000) + $ttl + 300) {
            @unlink($path);
            return false;
        }
        return ($iatMs ?? $iat * 1000) <= $cutoffMs;
    }

    public static function isRevoked(string $jti, ?string $dir = null): bool
    {
        if ($jti === '') {
            return false;
        }
        $path = self::revokePath($jti, $dir);
        if (!is_file($path)) {
            return false;
        }
        $exp = (int) @file_get_contents($path);
        if ($exp > 0 && time() >= $exp) {
            @unlink($path);
            return false;
        }
        return true;
    }

    private static function revokePath(string $jti, ?string $dir = null): string
    {
        return self::revokeDir($dir) . DIRECTORY_SEPARATOR . hash('sha256', $jti) . '.exp';
    }

    private static function userRevokePath(int $userId, ?string $dir = null): string
    {
        return self::revokeDir($dir) . DIRECTORY_SEPARATOR . hash('sha256', 'u' . $userId) . '.user';
    }

    private static function revokeDir(?string $dir): string
    {
        $base = $dir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hr_budget_jwt_revoked');
        if (!is_dir($base)) {
            @mkdir($base, 0700, true);
        }
        return $base;
    }

    /**
     * Delete revocation markers whose token can no longer be presented:
     * per-jti files past their exp, per-user cutoffs past one token TTL.
     */
    public static function gcRevoked(?string $dir = null): void
    {
        $base = self::revokeDir($dir);
        $now = time();

        foreach (glob($base . DIRECTORY_SEPARATOR . '*.exp') ?: [] as $file) {
            $exp = (int) @file_get_contents($file);
            if ($exp > 0 && $now >= $exp) {
                @unlink($file);
            }
        }

        $ttl = (int) (self::config()['jwt_ttl'] ?? 86400);
        foreach (glob($base . DIRECTORY_SEPARATOR . '*.user') ?: [] as $file) {
            $cutoff = self::cutoffMs((int) @file_get_contents($file));
            if ($cutoff > 0 && $now >= intdiv($cutoff, 1000) + $ttl + 300) {
                @unlink($file);
            }
        }
    }

    private static function cutoffMs(int $cutoff): int
    {
        return $cutoff > 0 && $cutoff < 100_000_000_000 ? $cutoff * 1000 : $cutoff;
    }

    /**
     * Fails loudly at first JWT use if the signing secret is missing, a
     * known-placeholder value, or shorter than 32 bytes. Avoids the silent
     * forgery vector where empty secret → tokens signed with no key.
     */
    private static function assertSecretSafe(string $secret): void
    {
        if (in_array($secret, self::FORBIDDEN_SECRETS, true)) {
            throw new \RuntimeException(
                'JWT_SECRET is not set or uses a placeholder value. ' .
                "Generate one with: php -r \"echo bin2hex(random_bytes(32));\" " .
                'and put it in .env.'
            );
        }
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new \RuntimeException(
                'JWT_SECRET is too short (' . strlen($secret) . ' bytes). ' .
                'Minimum is ' . self::MIN_SECRET_LENGTH . ' bytes for HS256 safety.'
            );
        }
    }
}
