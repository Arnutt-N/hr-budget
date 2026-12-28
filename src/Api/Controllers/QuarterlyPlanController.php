<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreateQuarterlyPlanDto;
use App\Dtos\FiscalOrgQueryDto;
use App\Services\AccessScopeResolver;
use App\Services\QuarterlyPlanService;

/**
 * Quarterly spending plan API (migration 110).
 *
 * Reads require report.view, the permission the SPA route already gates on,
 * and are org-scoped by QuarterlyPlanService (a foreign ?org_id= is a 403).
 * Writes carry the literal resolver guard on budget.edit that
 * ControllerRbacCoverageTest detects, and the service re-checks the row's
 * organization scope (BOLA).
 *
 * Actions take `bool $exit = true` so unit tests can assert without exiting,
 * the same convention as PlanVsActualController.
 */
final class QuarterlyPlanController
{
    private const WRITE_DENIED = 'ไม่มีสิทธิ์จัดการแผนการใช้จ่ายรายไตรมาส';
    private const READ_DENIED = 'ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้';
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงาน';

    public function __construct(
        private readonly QuarterlyPlanService $service = new QuarterlyPlanService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function list(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = FiscalOrgQueryDto::fromQueryString();
            $errors = $dto->validate();
            [$planId, $planError] = self::positiveQueryInt('plan_id');
            if ($planError !== null) {
                $errors['plan_id'] = 'รหัสแผนงานไม่ถูกต้อง';
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }

            $result = $this->service->list($user, $dto->fiscalYear, $dto->orgIds(), $planId, $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[QuarterlyPlanController::list] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function create(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'budget.edit')) {
            ApiResponse::forbidden(self::WRITE_DENIED, $exit);
            return;
        }
        try {
            $dto = CreateQuarterlyPlanDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->create($user, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::created(['id' => $result['id']], $exit);
        } catch (\Throwable $e) {
            error_log("[QuarterlyPlanController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function update(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'budget.edit')) {
            ApiResponse::forbidden(self::WRITE_DENIED, $exit);
            return;
        }
        try {
            $dto = CreateQuarterlyPlanDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->update($user, (int) $id, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::ok(['id' => (int) $id], [], $exit);
        } catch (\Throwable $e) {
            error_log("[QuarterlyPlanController::update] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function delete(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'budget.edit')) {
            ApiResponse::forbidden(self::WRITE_DENIED, $exit);
            return;
        }
        try {
            $result = $this->service->delete($user, (int) $id);
        } catch (\Throwable $e) {
            error_log("[QuarterlyPlanController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
            return;
        }
        if (!$result['ok']) {
            $this->mapError($result['error'] ?? '', $exit);
            return;
        }
        ApiResponse::noContent($exit);
    }

    public function vsActual(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $dto = FiscalOrgQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->vsActual($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[QuarterlyPlanController::vsActual] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    private function mapError(string $code, bool $exit): void
    {
        switch ($code) {
            case 'not_found':
                ApiResponse::notFound('ไม่พบแผนการใช้จ่ายรายไตรมาส', $exit);
                return;
            case 'forbidden':
                ApiResponse::forbidden('ไม่มีสิทธิ์จัดการแผนของหน่วยงานนี้', $exit);
                return;
            case 'reference_not_found':
                ApiResponse::validationFailed(
                    ['references' => 'ไม่พบรายการอ้างอิงที่ระบุในระบบ'],
                    'ข้อมูลไม่ถูกต้อง',
                    $exit
                );
                return;
            case 'organization_not_found':
                ApiResponse::validationFailed(
                    ['organization_id' => 'ไม่พบหน่วยงานนี้ในระบบ'],
                    'ข้อมูลไม่ถูกต้อง',
                    $exit
                );
                return;
            default:
                ApiResponse::error('ดำเนินการไม่สำเร็จ', 500, null, $exit);
        }
    }

    /** @return array{0:?int,1:?string} value, error message */
    private static function positiveQueryInt(string $key): array
    {
        $raw = $_GET[$key] ?? null;
        if (!is_string($raw) || $raw === '') {
            return [null, null];
        }
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            return [null, 'invalid'];
        }

        return [(int) $raw, null];
    }
}
