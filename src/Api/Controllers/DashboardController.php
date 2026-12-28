<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\OrgIdsParser;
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

    public function summary(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($this->service->summary($fiscalYear, $resolved['orgIds'], $this->resolveSource()), [], $exit);
        } catch (\Throwable $e) {
            error_log("[DashboardController::summary] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function chartData(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($this->service->monthlyExpenditure($fiscalYear, $resolved['orgIds'], $this->resolveSource()), [], $exit);
        } catch (\Throwable $e) {
            error_log("[DashboardController::chartData] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    /** The year's budget split by expense type. */
    public function expenseTypes(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($this->expenseTypes->breakdown($fiscalYear, $resolved['orgIds'], $this->resolveSource()), [], $exit);
        } catch (\Throwable $e) {
            error_log("[DashboardController::expenseTypes] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function disbursementKpi(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $fiscalYear = $this->resolveFiscalYear();
            $resolved = $this->resolveOrgFilter($user);
            if ($resolved['status'] === 'invalid') {
                ApiResponse::validationFailed([$resolved['field'] => $resolved['error']], 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            if ($resolved['status'] === 'forbidden') {
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึงหน่วยงานนี้', $exit);
                return;
            }
            ApiResponse::ok($this->disbursementKpi->result($fiscalYear, $resolved['orgIds'], $this->resolveSource()), [], $exit);
        } catch (\Throwable $e) {
            error_log("[DashboardController::disbursementKpi] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    /**
     * H11: optional ?org_ids=19,8,49 or legacy ?org_id=19 narrows every
     * dashboard series to the requested orgs and their descendants inside the
     * caller's read reach.
     *
     * @param array<string,mixed> $user
     * @return array{status:'ok'|'invalid'|'forbidden', orgIds:list<int>|null, field?:string, error?:string}
     */
    private function resolveOrgFilter(array $user): array
    {
        $orgIdsRaw = isset($_GET['org_ids']) && is_string($_GET['org_ids']) ? $_GET['org_ids'] : null;
        $orgIdRaw = isset($_GET['org_id']) && is_string($_GET['org_id']) ? $_GET['org_id'] : null;
        $exactOrgs = ($_GET['exact_orgs'] ?? null) === '1';
        $parsed = OrgIdsParser::parse($orgIdsRaw, $orgIdRaw);
        if (!$parsed['ok']) {
            return [
                'status' => 'invalid',
                'orgIds' => null,
                'field' => $parsed['field'] ?? 'org_ids',
                'error' => $parsed['error'] ?? 'รหัสหน่วยงานไม่ถูกต้อง',
            ];
        }

        $reach = $this->resolver->readOrgIds($user);
        if ($parsed['ids'] === null) {
            return ['status' => 'ok', 'orgIds' => $reach];
        }

        if ($reach !== null) {
            foreach ($parsed['ids'] as $id) {
                if (!in_array($id, $reach, true)) {
                    return ['status' => 'forbidden', 'orgIds' => null];
                }
            }
        }

        if ($exactOrgs) {
            return ['status' => 'ok', 'orgIds' => $parsed['ids']];
        }

        $expanded = $this->resolver->expandDescendants($parsed['ids']);
        if ($reach !== null) {
            $expanded = array_values(array_intersect($expanded, $reach));
        }

        return ['status' => 'ok', 'orgIds' => $expanded];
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
