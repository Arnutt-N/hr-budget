<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use PHPUnit\Framework\TestCase;

final class ErrorViewCspTest extends TestCase
{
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
