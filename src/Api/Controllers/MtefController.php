<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\FiscalOrgQueryDto;
use App\Services\AccessScopeResolver;
use App\Services\MtefService;

/**
 * Read-only MTEF and outside-budget fund API (migrations 107/108). Reads
 * require report.view, the permission the SPA route already gates on.
 * MtefService scopes the result to the caller's RBAC org subtree and turns an
 * explicit foreign org into a 403.
 *
 * Actions take `bool $exit = true` so unit tests can assert without exiting.
 */
final class MtefController
{
    private const READ_DENIED = 'ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้';
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงาน';

    public function __construct(
        private readonly MtefService $service = new MtefService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function summary(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = FiscalOrgQueryDto::fromQueryString('base_fiscal_year');
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->summary($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[MtefController::summary] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function byAgency(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = FiscalOrgQueryDto::fromQueryString('base_fiscal_year');
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->byAgency($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[MtefController::byAgency] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function nonBudgetaryFunds(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = FiscalOrgQueryDto::fromQueryString('base_fiscal_year');
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->nonBudgetaryFunds($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[MtefController::nonBudgetaryFunds] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }
}
