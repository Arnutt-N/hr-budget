<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

/**
 * URI prefix stripping must respect path boundaries: /hr_budget_other must
 * not be treated as /hr_budget + "_other".
 */
final class RouterTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $serverBackup;
    private \ReflectionMethod $strip;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->strip = new \ReflectionMethod(Router::class, 'dispatch');
        $this->strip->setAccessible(true);
        Router::get('/ping', [RouterTestStub::class, 'ping']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        parent::tearDown();
    }

    public function test_subdirectory_prefix_is_stripped(): void
    {
        $this->assertDispatches('/hr_budget/public/ping');
    }

    public function test_repo_root_prefix_is_stripped(): void
    {
        // SCRIPT_NAME=/hr_budget/index.php → scriptDir=/hr_budget
        $_SERVER['REQUEST_URI'] = '/hr_budget/ping';
        $_SERVER['SCRIPT_NAME'] = '/hr_budget/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        Router::dispatch();
        $out = (string) ob_get_clean();

        $this->assertStringContainsString('pinged', $out);
    }

    public function test_prefix_without_boundary_does_not_match(): void
    {
        $_SERVER['REQUEST_URI'] = '/hr_budget_other/public/ping';
        $_SERVER['SCRIPT_NAME'] = '/hr_budget/public/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        Router::dispatch();
        $out = (string) ob_get_clean();

        $this->assertStringNotContainsString('pinged', $out, '/hr_budget_other must not match the /hr_budget prefix');
    }

    private function assertDispatches(string $uri): void
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['SCRIPT_NAME'] = '/hr_budget/public/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        Router::dispatch();
        $out = (string) ob_get_clean();

        $this->assertStringContainsString('pinged', $out);
    }
}

final class RouterTestStub
{
    public static function ping(): void
    {
        echo 'pinged';
    }
}