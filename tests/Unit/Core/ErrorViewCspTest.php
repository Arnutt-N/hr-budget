<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use PHPUnit\Framework\TestCase;

final class ErrorViewCspTest extends TestCase
{
    public function testServerErrorViewShowsOnlyGenericMessageInDebugMode(): void
    {
        $previousDebug = $_ENV['APP_DEBUG'] ?? null;
        $_ENV['APP_DEBUG'] = 'true';
        $sentinel = 'synthetic-500-error-detail';
        $exception = new \RuntimeException($sentinel);

        ob_start();
        try {
            require dirname(__DIR__, 3) . '/resources/views/errors/500.php';
        } finally {
            $html = (string) ob_get_clean();
            if ($previousDebug === null) {
                unset($_ENV['APP_DEBUG']);
            } else {
                $_ENV['APP_DEBUG'] = $previousDebug;
            }
        }

        $this->assertTrue(str_contains($html, 'เกิดข้อผิดพลาดภายในระบบ กรุณาลองใหม่อีกครั้ง'));
        $this->assertFalse(str_contains($html, $sentinel));
        $this->assertFalse(str_contains($html, $exception::class));
        $this->assertFalse(str_contains($html, $exception->getFile()));
    }

    public function testErrorViewsLoadOnlyCspAllowedAssets(): void
    {
        $views = glob(dirname(__DIR__, 3) . '/resources/views/errors/*.php') ?: [];
        $this->assertCount(7, $views);

        foreach ($views as $view) {
            $html = (string) file_get_contents($view);
            $this->assertStringContainsString("View::url('error.css')", $html, basename($view));
            $this->assertDoesNotMatchRegularExpression('/<script\b|https?:\/\/|onclick=/i', $html, basename($view));
        }
    }
}
