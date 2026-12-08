<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Services\AccessScopeResolver;
use App\Services\DashboardService;

/**
 * Read-only dashboard API. Any authenticated user may read (no admin gate) —
 * mirrors the legacy web dashboard which only required a logged-in session.
 */
final class DashboardController
{
    public function __construct(
        private readonly DashboardService $service = new DashboardService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function summary(): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];
            ApiResponse::ok($this->service->summary($fiscalYear, $orgIds, $this->resolveSource()));
        } catch (\Throwable $e) {
            error_log("[DashboardController::summary] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function chartData(): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];
            ApiResponse::ok($this->service->monthlyExpenditure($fiscalYear, $orgIds, $this->resolveSource()));
        } catch (\Throwable $e) {
            error_log("[DashboardController::chartData] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    /** Optional ?source=; only the literal 'tracking' changes the read path. */
    private function resolveSource(): ?string
    {
        return is_string($_GET['source'] ?? null) ? $_GET['source'] : null;
    }

    /**
     * Fiscal year (Buddhist era) from ?year= query param, else config default.
     */
    private function resolveFiscalYear(): int
    {
        $param = $_GET['year'] ?? null;
        if ($param !== null && ctype_digit((string) $param)) {
            return (int) $param;
        }

        $config = require __DIR__ . '/../../../config/app.php';
        return (int) ($config['fiscal_year']['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
    }
}
