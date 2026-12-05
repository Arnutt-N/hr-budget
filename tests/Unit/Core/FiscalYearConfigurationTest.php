<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Dtos\AnalyticsQueryDto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FiscalYearConfigurationTest extends TestCase
{
    public function testAnalyticsUsesConfiguredYearIfQueryOmitsIt(): void
    {
        $previousQuery = $_GET;
        $_GET = [];

        try {
            self::assertSame(2571, AnalyticsQueryDto::fromQueryString(['current' => 2571])->fiscalYear);
        } finally {
            $_GET = $previousQuery;
        }
    }

    public function testAnalyticsFailsIfCurrentYearIsMissing(): void
    {
        $previousQuery = $_GET;
        $_GET = [];

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Missing fiscal year configuration');
            AnalyticsQueryDto::fromQueryString([]);
        } finally {
            $_GET = $previousQuery;
        }
    }

    public function testExplicitAnalyticsYearDoesNotRequireCurrentYearSetting(): void
    {
        $previousQuery = $_GET;
        $_GET = ['fiscal_year' => '2569'];

        try {
            self::assertSame(2569, AnalyticsQueryDto::fromQueryString([])->fiscalYear);
        } finally {
            $_GET = $previousQuery;
        }
    }
}
