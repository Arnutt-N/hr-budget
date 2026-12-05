<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;

final class VaultEndpointAuthorizationTest extends TestCase
{
    /** @dataProvider accessCases */
    public function test_vault_endpoint_requires_the_matching_global_grant(string $role, string $scope, string $permission, string $action, int $status): void
    {
        $script = dirname(__DIR__, 2) . '/Fixtures/vault_endpoint_probe.php';
        $parts = [PHP_BINARY, $script, $role, $scope, $permission, $action];
        $command = implode(' ', array_map('escapeshellarg', $parts));
        exec($command, $lines, $exit);
        self::assertSame(0, $exit);
        self::assertStringContainsString('STATUS=' . $status, implode("\n", $lines));
    }

    public static function accessCases(): array
    {
        return [
            ['custom', 'all', 'vault.view', 'years', 200],
            ['custom', 'organization', 'vault.view', 'years', 403],
            ['custom', 'all', 'vault.view', 'delete', 403],
            ['custom', 'organization', 'vault.manage', 'delete', 403],
            ['custom', 'all', 'vault.manage', 'delete', 404],
            ['admin', 'organization', 'vault.view', 'delete', 404],
        ];
    }
}
