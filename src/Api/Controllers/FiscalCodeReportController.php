<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Models\FiscalYear;
use App\Services\AccessScopeResolver;
use App\Services\FiscalCodeReportService;

final class FiscalCodeReportController
{
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงานรหัสงบประมาณ';

    public function __construct(
        private readonly FiscalCodeReportService $service = new FiscalCodeReportService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /** Read-only year options for the report page; requires report.view. */
    public function years(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            ApiResponse::ok($this->buildYearOptions(), [], $exit);
        } catch (\Throwable $e) {
            error_log("[FiscalCodeReportController::years] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    /** @return list<array{year:int,is_current:bool}> */
    private function buildYearOptions(): array
    {
        $rows = FiscalYear::all();
        if ($rows === []) {
            return [['year' => $this->resolveFiscalYear(), 'is_current' => true]];
        }

        $options = [];
        foreach ($rows as $row) {
            $options[] = [
                'year' => (int) $row['year'],
                'is_current' => (bool) $row['is_current'],
            ];
        }

        return $options;
    }

    public function byExpenseCategory(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        $this->report($user, fn (array $user): array => $this->service->byExpenseCategory($user, $this->resolveFiscalYear()), $exit);
    }

    public function byActivity(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        $this->report($user, fn (): array => $this->service->byActivity($this->resolveFiscalYear()), $exit);
    }

    public function byParentRollup(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        $this->report($user, fn (): array => $this->service->byParentRollup(), $exit);
    }

    public function byAgency(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        $this->report($user, fn (): array => $this->service->byAgency(), $exit);
    }

    /**
     * @param array<string,mixed> $user
     * @param callable(array): list<array<string,mixed>> $rows
     */
    private function report(array $user, callable $rows, bool $exit = true): void
    {
        if (!$this->isRequestedYearValid()) {
            ApiResponse::validationFailed(['year' => 'ปีงบประมาณไม่ถูกต้อง'], 'Validation failed', $exit);
            return;
        }

        try {
            ApiResponse::ok($rows($user), [], $exit);
        } catch (\Throwable $e) {
            error_log("[FiscalCodeReportController] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    private function isRequestedYearValid(): bool
    {
        $param = $_GET['year'] ?? null;
        if ($param === null) {
            return true;
        }
        if (!is_string($param) || !ctype_digit($param)) {
            return false;
        }
        $available = array_map('intval', array_column(FiscalYear::all(), 'year'));

        return $available === [] || in_array((int) $param, $available, true);
    }

    private function resolveFiscalYear(): int
    {
        $param = $_GET['year'] ?? null;
        if (is_string($param) && ctype_digit($param)) {
            return (int) $param;
        }

        $current = FiscalYear::current();
        if ($current !== null) {
            return (int) $current['year'];
        }

        $config = require __DIR__ . '/../../../config/app.php';
        return (int) ($config['fiscal_year']['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
    }
}
