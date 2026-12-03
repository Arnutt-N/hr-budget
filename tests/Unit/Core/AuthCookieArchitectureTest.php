<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use PHPUnit\Framework\TestCase;

/**
 * Encodes two external constraints the comments used to carry:
 *  - the ThaID OAuth callback needs the session cookie to be SameSite=Lax;
 *  - AuthCookie is the only owner of setcookie() flags.
 */
final class AuthCookieArchitectureTest extends TestCase
{
    public function test_session_cookie_stays_same_site_lax(): void
    {
        $config = require __DIR__ . '/../../../config/app.php';

        $this->assertSame('Lax', $config['session']['same_site']);
    }

    public function test_setcookie_is_only_called_from_auth_cookie(): void
    {
        $src = dirname(__DIR__, 3) . '/src';
        $allowed = realpath($src . '/Core/AuthCookie.php');
        $offenders = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            if (realpath($file->getPathname()) === $allowed) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), 'setcookie(')) {
                $offenders[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offenders, 'setcookie() flags must live only in src/Core/AuthCookie.php');
    }
}
