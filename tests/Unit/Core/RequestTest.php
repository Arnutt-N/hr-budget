<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * HTTPS detection incl. X-Forwarded-Proto, which is honored ONLY when
 * TRUST_PROXY=true (otherwise a client could spoof it to flip secure/HSTS).
 */
final class RequestTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $serverBackup;
    private ?string $trustBackup;
    private ?string $trustedProxiesBackup;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->trustBackup = isset($_ENV['TRUST_PROXY']) ? (string) $_ENV['TRUST_PROXY'] : null;
        $this->trustedProxiesBackup = isset($_ENV['TRUSTED_PROXY_IPS']) ? (string) $_ENV['TRUSTED_PROXY_IPS'] : null;
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR'], $_ENV['TRUST_PROXY'], $_ENV['TRUSTED_PROXY_IPS']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        if ($this->trustBackup === null) {
            unset($_ENV['TRUST_PROXY']);
        } else {
            $_ENV['TRUST_PROXY'] = $this->trustBackup;
        }
        if ($this->trustedProxiesBackup === null) {
            unset($_ENV['TRUSTED_PROXY_IPS']);
        } else {
            $_ENV['TRUSTED_PROXY_IPS'] = $this->trustedProxiesBackup;
        }
    }

    public function test_plain_http_is_not_https(): void
    {
        $this->assertFalse(Request::isHttps());
    }

    public function test_direct_tls_is_https(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue(Request::isHttps());
    }

    public function test_https_off_is_not_https(): void
    {
        $_SERVER['HTTPS'] = 'off';
        $this->assertFalse(Request::isHttps());
    }

    public function test_forwarded_proto_ignored_without_trust_proxy(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $this->assertFalse(Request::isHttps()); // not trusted → spoof-proof
    }

    public function test_forwarded_proto_honored_with_trust_proxy(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $this->assertTrue(Request::isHttps());
    }

    public function test_forwarded_proto_http_with_trust_proxy_is_not_https(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
        $this->assertFalse(Request::isHttps());
    }

    public function test_forwarded_proto_comma_list_uses_first_value(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
        $this->assertTrue(Request::isHttps());
    }

    public function test_direct_tls_wins_even_if_forwarded_proto_is_http(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
        $this->assertTrue(Request::isHttps());
    }

    public function test_client_ip_uses_remote_addr_by_default(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        $this->assertSame('203.0.113.9', Request::clientIp());
    }

    public function test_client_ip_uses_forwarded_for_when_trusted(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7, 10.0.0.1';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_client_ip_skips_invalid_entries_and_uses_rightmost_valid(): void
    {
        // Right-to-left: garbage on the left is ignored instead of forcing a
        // fallback; the nearest hop's entry identifies the client.
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip, 10.0.0.1';
        $this->assertSame('10.0.0.1', Request::clientIp());
    }

    public function test_client_ip_falls_back_to_unknown_when_no_remote_addr(): void
    {
        $this->assertSame('unknown', Request::clientIp());
    }

    public function test_client_ip_strips_bracketed_ipv6_and_port(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '[2001:db8::1]:443';
        $this->assertSame('2001:db8::1', Request::clientIp());
    }

    public function test_client_ip_strips_ipv4_port(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7:443';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_client_ip_rejects_hostname_and_falls_back(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'client.example.com';
        $this->assertSame('203.0.113.9', Request::clientIp());
    }

    public function test_client_ip_hostname_then_valid_uses_valid(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'client.example.com, 198.51.100.7';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_client_ip_treats_unbracketed_ipv6_with_port_as_address(): void
    {
        // Unbracketed IPv6 with a port is ambiguous; read it as the address
        // rather than guessing where the port starts.
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '2001:db8::1:443';
        $this->assertSame('2001:db8::1:443', Request::clientIp());
    }

    public function test_client_ip_walks_right_to_left_skipping_trusted_proxies(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_ENV['TRUSTED_PROXY_IPS'] = '10.0.0.0/8';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        // Client-supplied spoof on the left, real client appended by the
        // trusted proxy on the right.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 198.51.100.7, 10.0.0.1';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_client_ip_ignores_client_spoofed_leftmost_entry(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_ENV['TRUSTED_PROXY_IPS'] = '10.0.0.1';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1, 198.51.100.7';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_client_ip_without_trusted_list_uses_rightmost_entry(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 198.51.100.7';
        $this->assertSame('198.51.100.7', Request::clientIp());
    }

    public function test_oversized_cidr_prefix_is_rejected_without_a_php_warning(): void
    {
        $_ENV['TRUST_PROXY'] = 'true';
        $_ENV['TRUSTED_PROXY_IPS'] = '10.0.0.0/33';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.0';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';

        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $ip = Request::clientIp();
        } finally {
            restore_error_handler();
        }

        $this->assertSame('10.0.0.0', $ip, 'an invalid CIDR must not trust the proxy, so XFF is ignored');
    }
}
