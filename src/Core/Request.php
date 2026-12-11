<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Request-scoped helpers. Currently: authoritative HTTPS detection that works
 * both for direct TLS and behind a TLS-terminating reverse proxy.
 *
 * X-Forwarded-Proto is client-controllable, so it is honored ONLY when the
 * operator explicitly opts in with TRUST_PROXY=true (i.e. they know PHP sits
 * behind a trusted proxy and is not directly reachable). Default off = a
 * spoofed header cannot flip `secure` cookies or HSTS on.
 */
final class Request
{
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        if (self::trustProxy()) {
            $trusted = self::trustedProxyCidrs();
            $remote = $_SERVER['REMOTE_ADDR'] ?? '';
            if ($trusted === [] || ($remote !== '' && self::ipInCidrs($remote, $trusted))) {
                // The header may be a comma-separated chain ("https, http") — the
                // left-most value is the original client-facing scheme.
                $raw = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
                $first = strtolower(trim(explode(',', $raw)[0]));
                if ($first === 'https') {
                    return true;
                }
            }
        }

        return false;
    }

    private static function trustProxy(): bool
    {
        return filter_var($_ENV['TRUST_PROXY'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Direct connections: REMOTE_ADDR is authoritative.
     * Behind a trusted reverse proxy (TRUST_PROXY=true): walk
     * X-Forwarded-For from right to left, skipping addresses in
     * TRUSTED_PROXY_IPS (the CIDR/IP list of proxies that append to the
     * header). The first entry outside that set is the original client.
     * When TRUSTED_PROXY_IPS is unset, only the right-most entry is trusted
     * (the nearest proxy), which is safe against client spoofing.
     */
    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (self::trustProxy()) {
            $raw = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
            $parts = array_map('trim', explode(',', $raw));
            $trusted = self::trustedProxyCidrs();

            if ($trusted !== []) {
                // Only honor XFF when the connection itself came from a
                // trusted proxy; otherwise the header is client-supplied.
                if (!self::ipInCidrs($remote, $trusted)) {
                    return $remote !== '' ? $remote : 'unknown';
                }
                // Walk right-to-left: skip proxy hops, stop at the first
                // untrusted entry — that is the original client.
                foreach (array_reverse($parts) as $part) {
                    $ip = self::normalizeIp($part);
                    if ($ip === null) {
                        continue;
                    }
                    if (self::ipInCidrs($ip, $trusted)) {
                        continue;
                    }
                    return $ip;
                }
            } else {
                // No list configured: the operator vouched for the peer. In
                // append mode the peer added its own address as the last
                // entry, so drop entries equal to REMOTE_ADDR from the
                // right; in overwrite mode the single entry is the client.
                foreach (array_reverse($parts) as $part) {
                    $ip = self::normalizeIp($part);
                    if ($ip === null || $ip === $remote) {
                        continue;
                    }
                    return $ip;
                }
            }
        }
        return $remote !== '' ? $remote : 'unknown';
    }

    /** @return list<string> */
    private static function trustedProxyCidrs(): array
    {
        $raw = (string) ($_ENV['TRUSTED_PROXY_IPS'] ?? '');
        $cidrs = array_values(array_filter(array_map('trim', explode(',', $raw))));
        return $cidrs;
    }

    private static function ipInCidrs(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (str_contains($cidr, '/')) {
                if (self::ipInCidr($ip, $cidr)) {
                    return true;
                }
            } elseif (self::normalizeIp($cidr) === $ip) {
                return true;
            }
        }
        return false;
    }

    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);
        if (!ctype_digit($bits)) {
            return false;
        }
        $bits = (int) $bits;
        $ipBin = inet_pton($ip);
        $subnetBin = inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        if ($bits < 0 || $bits > strlen($ipBin) * 8) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }
        if ($remainder === 0) {
            return true;
        }
        $mask = chr(0xFF << (8 - $remainder) & 0xFF);
        return (ord($ipBin[$bytes]) & ord($mask)) === (ord($subnetBin[$bytes]) & ord($mask));
    }

    /**
     * Accept an X-Forwarded-For entry only when it is a bare IP. Proxies
     * commonly emit "[2001:db8::1]:443" or "198.51.100.7:443"; strip the
     * brackets and port so those still identify the client instead of falling
     * back to the proxy address and collapsing everyone into one bucket.
     * Anything that is not an IP (a hostname, garbage) returns null.
     */
    private static function normalizeIp(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $candidate = $value;
        if (str_starts_with($candidate, '[')) {
            $end = strpos($candidate, ']');
            if ($end === false) {
                return null;
            }
            $candidate = substr($candidate, 1, $end - 1);
        } elseif (substr_count($candidate, ':') === 1) {
            $candidate = strstr($candidate, ':', true);
        }

        return filter_var($candidate, FILTER_VALIDATE_IP) === false ? null : $candidate;
    }
}
