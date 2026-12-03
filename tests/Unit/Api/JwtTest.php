<?php

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;
use App\Core\Jwt;
use Firebase\JWT\JWT as FirebaseJwt;

class JwtTest extends TestCase
{
    /** @test */
    public function issue_and_verify_roundtrip(): void
    {
        $token = Jwt::issue(42, ['email' => 'user@example.com', 'role' => 'admin']);

        $this->assertIsString($token);
        $this->assertNotEmpty($token);
        $this->assertCount(3, explode('.', $token));

        $payload = Jwt::verify($token);

        $this->assertNotNull($payload);
        $this->assertSame('42', $payload['sub']);
        $this->assertSame('user@example.com', $payload['email']);
        $this->assertSame('admin', $payload['role']);
        $this->assertArrayHasKey('iat', $payload);
        $this->assertArrayHasKey('exp', $payload);
    }

    /** @test */
    public function verify_returns_null_for_garbage_input(): void
    {
        $this->assertNull(Jwt::verify('not-a-jwt'));
        $this->assertNull(Jwt::verify(''));
        $this->assertNull(Jwt::verify('x.y.z'));
    }

    /** @test */
    public function verify_returns_null_for_tampered_token(): void
    {
        $token = Jwt::issue(1);
        $tampered = $token . 'x';
        $this->assertNull(Jwt::verify($tampered));
    }

    /** @test */
    public function verify_returns_null_for_wrong_signature(): void
    {
        $token = Jwt::issue(1);
        $parts = explode('.', $token);
        // Replace signature with garbage of same length
        $parts[2] = str_repeat('a', strlen($parts[2]));
        $forged = implode('.', $parts);
        $this->assertNull(Jwt::verify($forged));
    }

    /** @test */
    public function verify_returns_null_for_expired_token(): void
    {
        $token = FirebaseJwt::encode(
            [
                'iss' => 'jwt-test',
                'iat' => time() - 100,
                'exp' => time() - 10,
                'sub' => '1',
            ],
            $this->currentSecret(),
            'HS256',
        );

        $this->assertNull(Jwt::verify($token));
    }

    /** @test */
    public function issue_rejects_placeholder_secret(): void
    {
        $this->assertSecretRejected('changeme');
    }

    /** @test */
    public function issue_rejects_short_secret(): void
    {
        $this->assertSecretRejected('abc');
    }

    /** @test */
    public function revoked_token_is_rejected_by_verify(): void
    {
        $token = Jwt::issue(42);
        $payload = Jwt::verify($token);
        $this->assertIsArray($payload);
        $this->assertNotEmpty($payload['jti']);

        Jwt::revoke((string) $payload['jti'], (int) $payload['exp']);
        $this->assertNull(Jwt::verify($token));
    }

    /** @test */
    public function revoke_fails_closed_when_store_is_not_writable(): void
    {
        $token = Jwt::issue(7);
        $payload = Jwt::verify($token);
        $this->assertIsArray($payload);

        $filePath = tempnam(sys_get_temp_dir(), 'jwt_not_dir_');
        $this->assertNotFalse($filePath);

        $this->expectException(\RuntimeException::class);
        Jwt::revoke((string) $payload['jti'], (int) $payload['exp'], $filePath);
    }

    /** @test */
    public function gc_removes_expired_revocation_markers_only(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jwt_gc_' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            file_put_contents($dir . '/old.exp', (string) (time() - 10));
            file_put_contents($dir . '/live.exp', (string) (time() + 600));
            file_put_contents($dir . '/stale.user', (string) (time() - 100000));

            Jwt::gcRevoked($dir);

            $this->assertFileDoesNotExist($dir . '/old.exp');
            $this->assertFileDoesNotExist($dir . '/stale.user');
            $this->assertFileExists($dir . '/live.exp');
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    /** @test */
    public function gc_normalizes_millisecond_and_legacy_second_user_markers(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jwt_gc_units_' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $expiredMs = (time() - 100000) * 1000;
            $liveMs = time() * 1000;
            file_put_contents($dir . '/expired_ms.user', (string) $expiredMs);
            file_put_contents($dir . '/live_ms.user', (string) $liveMs);
            file_put_contents($dir . '/expired_seconds.user', (string) (time() - 100000));

            Jwt::gcRevoked($dir);

            $this->assertFileDoesNotExist($dir . '/expired_ms.user');
            $this->assertFileDoesNotExist($dir . '/expired_seconds.user');
            $this->assertFileExists($dir . '/live_ms.user');
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    /** @test */
    public function restore_does_not_erase_a_newer_user_revocation(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jwt_restore_' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            Jwt::revokeUser(7, 100, $dir);
            $snapshot = Jwt::snapshotUserRevocation(7, $dir);
            $staged = Jwt::revokeUser(7, 200, $dir);
            $newer = Jwt::revokeUser(7, 300, $dir);
            Jwt::restoreUserRevocation(7, $snapshot, $staged, $dir);

            $this->assertSame($newer, Jwt::snapshotUserRevocation(7, $dir));
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    /**
     * Force the next Jwt::config() rebuild to pick up $_ENV['JWT_SECRET'],
     * expect the safety assertion to throw, then restore everything.
     */
    private function assertSecretRejected(string $badSecret): void
    {
        $original = $_ENV['JWT_SECRET'] ?? null;
        try {
            $_ENV['JWT_SECRET'] = $badSecret;
            $this->resetJwtConfig();
            $this->expectException(\RuntimeException::class);
            Jwt::issue(1);
        } finally {
            if ($original === null) {
                unset($_ENV['JWT_SECRET']);
            } else {
                $_ENV['JWT_SECRET'] = $original;
            }
            $this->resetJwtConfig();
        }
    }

    private function currentSecret(): string
    {
        return (string) ($_ENV['JWT_SECRET'] ?? '');
    }

    /** Jwt::$config is a private static cache — clear it so config/api.php re-reads env. */
    private function resetJwtConfig(): void
    {
        $prop = new \ReflectionProperty(Jwt::class, 'config');
        $prop->setValue(null, null);
    }
}
