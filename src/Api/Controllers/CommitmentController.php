<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\FiscalOrgQueryDto;
use App\Dtos\UpsertCommitmentDto;
use App\Services\AccessScopeResolver;
use App\Services\CommitmentService;

/**
 * Multi-year commitment API (migration 109).
 *
 * Reads require report.view, the permission the SPA route already gates on,
 * and are org-scoped by CommitmentService (a foreign ?org_id= is a 403).
 * Writes carry the literal resolver guard on budget.edit that
 * ControllerRbacCoverageTest detects, and the service re-checks the row's
 * organization scope (BOLA).
 *
 * Actions take `bool $exit = true` so unit tests can assert without exiting.
 */
final class CommitmentController
{
    private const WRITE_DENIED = 'ไม่มีสิทธิ์จัดการรายการผูกพันข้ามปี';
    private const READ_DENIED = 'ไม่มีสิทธิ์เข้าถึงข้อมูลหน่วยงานนี้';
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงรายงาน';

    public function __construct(
        private readonly CommitmentService $service = new CommitmentService(),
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
            [$status, $statusError] = self::queryEnum('status', UpsertCommitmentDto::COMMITMENT_STATUSES);
            if ($statusError !== null) {
                $errors['status'] = 'สถานะรายการไม่ถูกต้อง';
            }
            [$budgetSource, $sourceError] = self::queryEnum('budget_source', UpsertCommitmentDto::BUDGET_SOURCES);
            if ($sourceError !== null) {
                $errors['budget_source'] = 'แหล่งเงินไม่ถูกต้อง';
            }
            [$provinceId, $provinceError] = self::positiveQueryInt('province_id');
            if ($provinceError !== null) {
                $errors['province_id'] = 'รหัสจังหวัดไม่ถูกต้อง';
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }

            $result = $this->service->list($user, $dto->fiscalYear, $dto->orgIds(), $status, $budgetSource, $provinceId, $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[CommitmentController::list] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function show(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'report.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }

        try {
            $commitment = $this->service->show($user, (int) $id);
            if ($commitment === null) {
                ApiResponse::notFound('ไม่พบรายการผูกพันข้ามปี', $exit);
                return;
            }
            ApiResponse::ok($commitment, [], $exit);
        } catch (\Throwable $e) {
            error_log("[CommitmentController::show] {$e->getMessage()}");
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
            $dto = UpsertCommitmentDto::fromRequest();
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
            error_log("[CommitmentController::create] {$e->getMessage()}");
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
            $dto = UpsertCommitmentDto::fromRequest();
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
            error_log("[CommitmentController::update] {$e->getMessage()}");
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
            error_log("[CommitmentController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
            return;
        }
        if (!$result['ok']) {
            $this->mapError($result['error'] ?? '', $exit);
            return;
        }
        ApiResponse::noContent($exit);
    }

    public function summary(bool $exit = true): void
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
            $result = $this->service->summary($user, $dto->fiscalYear, $dto->orgIds(), $dto->exactOrgs);
            if ($result === null) {
                ApiResponse::forbidden(self::READ_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[CommitmentController::summary] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    private function mapError(string $code, bool $exit): void
    {
        switch ($code) {
            case 'not_found':
                ApiResponse::notFound('ไม่พบรายการผูกพันข้ามปี', $exit);
                return;
            case 'forbidden':
                ApiResponse::forbidden('ไม่มีสิทธิ์จัดการรายการผูกพันของหน่วยงานนี้', $exit);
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

    /**
     * @param list<string> $allowed
     * @return array{0:?string,1:?string} value, error marker
     */
    private static function queryEnum(string $key, array $allowed): array
    {
        $raw = $_GET[$key] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            return [null, null];
        }
        $value = trim($raw);

        return in_array($value, $allowed, true) ? [$value, null] : [null, 'invalid'];
    }

    /** @return array{0:?int,1:?string} value, error marker */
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
