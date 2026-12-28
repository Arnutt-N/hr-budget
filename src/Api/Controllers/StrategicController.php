<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\FiscalOrgQueryDto;
use App\Services\StrategicService;

/**
 * Read-only strategic linkage and expenditure-nature API (migrations 106/107).
 * Any authenticated user may read; StrategicService scopes the result to the
 * caller's RBAC org subtree and turns an explicit foreign org into a 403.
 *
 * Actions take `bool $exit = true` so unit tests can assert without exiting.
 */
final class StrategicController
{
    private const READ_DENIED = 'ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้';

    public function __construct(
        private readonly StrategicService $service = new StrategicService(),
    ) {}

    public function strategicLinks(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = FiscalOrgQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->strategicLinks($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[StrategicController::strategicLinks] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function expenditureNature(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = FiscalOrgQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->expenditureNature($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[StrategicController::expenditureNature] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }
}
