<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\BudgetSnapshotQueryDto;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Services\AccessScopeResolver;
use App\Services\BudgetSnapshotService;

/**
 * Cumulative (YTD) snapshot API. Reads are org-scoped by AccessScopeResolver,
 * never by a client-supplied org id; the import needs 'disbursement.record'.
 */
final class BudgetSnapshotController
{
    public function __construct(
        private readonly BudgetSnapshotService $service = new BudgetSnapshotService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function dates(): void
    {
        $user = AuthMiddleware::require();

        try {
            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];
            $fiscalYear = $this->resolveFiscalYear();
            ApiResponse::ok($this->service->availableDates($fiscalYear, $orgIds));
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::dates] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถดึงรายการวันที่ปิดงวดได้', 500);
        }
    }

    public function latest(): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = BudgetSnapshotQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];

            $summary = $this->service->summary($dto->fiscalYear, $orgIds, $dto->asOfDate);
            $series = $this->service->monthlySeries($dto->fiscalYear, $orgIds, $dto->asOfDate);

            ApiResponse::ok([
                'summary' => $summary,
                'monthly_series' => $series,
            ]);
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::latest] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถดึงข้อมูลผลเบิกจ่ายสะสมได้', 500);
        }
    }

    public function import(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'disbursement.record')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์นำเข้าข้อมูลผลเบิกจ่ายสะสม');
            return;
        }

        try {
            $dto = ImportBudgetSnapshotDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->import($dto->rows, $dto->dryRun);
            if ($result['errors'] !== []) {
                ApiResponse::validationFailed($result['errors']);
                return;
            }

            ApiResponse::ok($result);
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::import] {$e->getMessage()}");
            ApiResponse::error('นำเข้าข้อมูลผลเบิกจ่ายสะสมไม่สำเร็จ', 500);
        }
    }

    /** Fiscal year (Buddhist era) from ?year=, else config default. */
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
