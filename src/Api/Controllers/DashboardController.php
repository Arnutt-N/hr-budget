<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Services\AccessScopeResolver;
use App\Services\BudgetExpenseTypeService;
use App\Services\DashboardService;
use App\Services\DisbursementKpiService;

/**
 * Read-only dashboard API. Any authenticated user may read (no admin gate) —
 * mirrors the legacy web dashboard which only required a logged-in session.
 */
final class DashboardController
{
    public function __construct(
        private readonly DashboardService $service = new DashboardService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
        private readonly BudgetExpenseTypeService $expenseTypes = new BudgetExpenseTypeService(),
        private readonly DisbursementKpiService $disbursementKpi = new DisbursementKpiService(),
    ) {}

    public function summary(): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $orgIds = $this->resolveOrgIds($user);
            if ($orgIds === false) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้');
                return;
            }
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
            $orgIds = $this->resolveOrgIds($user);
            if ($orgIds === false) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้');
                return;
            }
            ApiResponse::ok($this->service->monthlyExpenditure($fiscalYear, $orgIds, $this->resolveSource()));
        } catch (\Throwable $e) {
            error_log("[DashboardController::chartData] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    /** The year's budget split by expense type. */
    public function expenseTypes(): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $orgIds = $this->resolveOrgIds($user);
            if ($orgIds === false) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้');
                return;
            }
            ApiResponse::ok($this->expenseTypes->breakdown($fiscalYear, $orgIds, $this->resolveSource()));
        } catch (\Throwable $e) {
            error_log("[DashboardController::expenseTypes] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function disbursementKpi(): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $orgIds = $this->resolveOrgIds($user);
            if ($orgIds === false) {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้');
                return;
            }
            ApiResponse::ok($this->disbursementKpi->result($fiscalYear, $orgIds, $this->resolveSource()));
        } catch (\Throwable $e) {
            error_log("[DashboardController::disbursementKpi] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    /**
     * H11: optional ?org_id= narrows every dashboard series to one org
     * inside the caller's read reach. Returns false when the requested
     * org sits outside the reach (403), null for unrestricted.
     *
     * @return list<int>|null|false
     */
    private function resolveOrgIds(array $user): array|null|false
    {
        $reach = $this->resolver->readOrgIds($user);
        $raw = $_GET['org_id'] ?? null;
        if ($raw === null || !ctype_digit((string) $raw)) {
            return $reach;
        }
        $orgId = (int) $raw;
        if ($orgId <= 0) {
            return $reach;
        }
        if ($reach !== null && !in_array($orgId, $reach, true)) {
            return false;
        }

        return [$orgId];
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
