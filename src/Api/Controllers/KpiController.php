<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreateKpiDefinitionDto;
use App\Dtos\KpiDashboardQueryDto;
use App\Dtos\RecordKpiActualDto;
use App\Dtos\UpsertKpiTargetDto;
use App\Dtos\VerifyKpiActualDto;
use App\Services\AccessScopeResolver;
use App\Services\KpiService;

/**
 * KPI module API.
 *
 * Every action starts with the literal resolver guard (kpi.view /
 * kpi.manage / kpi.record_actual, seeded by migration 105) that
 * ControllerRbacCoverageTest detects. Multi-owner organization scope is
 * enforced in KpiService.
 *
 * Actions take `bool $exit = true` so unit tests can assert without exiting,
 * the same convention as PlanVsActualController.
 */
final class KpiController
{
    private const VIEW_DENIED = 'ไม่มีสิทธิ์เข้าถึงข้อมูล KPI';
    private const MANAGE_DENIED = 'ไม่มีสิทธิ์จัดการ KPI';
    private const RECORD_DENIED = 'ไม่มีสิทธิ์บันทึกผลการดำเนินงาน KPI';

    private const QUERY_MESSAGES = [
        'fiscal_year' => 'ปีงบประมาณไม่ถูกต้อง',
        'kpi_source_id' => 'รหัสแหล่งข้อมูล KPI ไม่ถูกต้อง',
        'kpi_definition_id' => 'รหัสนิยาม KPI ไม่ถูกต้อง',
        'kpi_target_id' => 'รหัสเป้าหมาย KPI ไม่ถูกต้อง',
        'org_id' => 'รหัสหน่วยงานไม่ถูกต้อง',
    ];

    public function __construct(
        private readonly KpiService $service = new KpiService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function sources(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            ApiResponse::ok($this->service->sources(), [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::sources] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function listDefinitions(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $errors = self::queryErrors(['fiscal_year', 'kpi_source_id']);
            $level = self::queryStringParam('kpi_level');
            if ($level !== null && !in_array($level, KpiDashboardQueryDto::KPI_LEVELS, true)) {
                $errors['kpi_level'] = 'ระดับตัวชี้วัดไม่ถูกต้อง';
            }
            $year = self::queryInt('fiscal_year');
            if (isset($errors['fiscal_year']) || ($year !== null && ($year < 2500 || $year > 2600))) {
                $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }

            ApiResponse::ok(
                $this->service->definitions($year ?? self::currentFiscalYear(), $level, self::queryInt('kpi_source_id')),
                [],
                $exit
            );
        } catch (\Throwable $e) {
            error_log("[KpiController::listDefinitions] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function showDefinition(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $definition = $this->service->definition((int) $id);
            if ($definition === null) {
                ApiResponse::notFound('ไม่พบนิยาม KPI', $exit);
                return;
            }
            ApiResponse::ok($definition, [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::showDefinition] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function createDefinition(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $dto = CreateKpiDefinitionDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->createDefinition($user, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::created($this->service->definition((int) $result['id']), $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::createDefinition] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function updateDefinition(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $dto = CreateKpiDefinitionDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->updateDefinition($user, (int) $id, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::ok($this->service->definition((int) $id), [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::updateDefinition] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function deleteDefinition(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $result = $this->service->deleteDefinition($user, (int) $id);
        } catch (\Throwable $e) {
            error_log("[KpiController::deleteDefinition] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
            return;
        }
        if (!$result['ok']) {
            $this->mapError($result['error'] ?? '', $exit);
            return;
        }
        ApiResponse::noContent($exit);
    }

    public function listTargets(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $errors = self::queryErrors(['fiscal_year', 'kpi_definition_id', 'org_id']);
            $level = self::queryStringParam('kpi_level');
            if ($level !== null && !in_array($level, KpiDashboardQueryDto::KPI_LEVELS, true)) {
                $errors['kpi_level'] = 'ระดับตัวชี้วัดไม่ถูกต้อง';
            }
            $year = self::queryInt('fiscal_year');
            if (isset($errors['fiscal_year']) || ($year !== null && ($year < 2500 || $year > 2600))) {
                $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }

            $filters = ['fiscal_year' => $year ?? self::currentFiscalYear()];
            if ($level !== null) {
                $filters['kpi_level'] = $level;
            }
            $definitionId = self::queryInt('kpi_definition_id');
            if ($definitionId !== null) {
                $filters['kpi_definition_id'] = $definitionId;
            }
            $orgId = self::queryInt('org_id');
            if ($orgId !== null) {
                $filters['org_id'] = $orgId;
            }

            $targets = $this->service->targets($user, $filters);
            if ($targets === null) {
                ApiResponse::forbidden(self::VIEW_DENIED, $exit);
                return;
            }
            ApiResponse::ok($targets, [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::listTargets] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function showTarget(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $target = $this->service->target($user, (int) $id);
            if ($target === null) {
                ApiResponse::notFound('ไม่พบเป้าหมาย KPI', $exit);
                return;
            }
            ApiResponse::ok($target, [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::showTarget] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function createTarget(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $dto = UpsertKpiTargetDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->createTarget($user, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::created($this->service->target($user, (int) $result['id']), $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::createTarget] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function updateTarget(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $dto = UpsertKpiTargetDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->updateTarget($user, (int) $id, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::ok($this->service->target($user, (int) $id), [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::updateTarget] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function deleteTarget(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $result = $this->service->deleteTarget($user, (int) $id);
        } catch (\Throwable $e) {
            error_log("[KpiController::deleteTarget] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
            return;
        }
        if (!$result['ok']) {
            $this->mapError($result['error'] ?? '', $exit);
            return;
        }
        ApiResponse::noContent($exit);
    }

    public function listActuals(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $errors = self::queryErrors(['fiscal_year', 'kpi_target_id']);
            $year = self::queryInt('fiscal_year');
            if (isset($errors['fiscal_year']) || ($year !== null && ($year < 2500 || $year > 2600))) {
                $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }

            $result = $this->service->actuals($user, self::queryInt('kpi_target_id'), $year);
            if ($result === null) {
                ApiResponse::forbidden(self::VIEW_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::listActuals] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function createActual(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.record_actual')) {
            ApiResponse::forbidden(self::RECORD_DENIED, $exit);
            return;
        }
        try {
            $dto = RecordKpiActualDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->recordActual($user, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::created(['id' => $result['id']], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::createActual] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function verifyActual(string $id, bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.manage')) {
            ApiResponse::forbidden(self::MANAGE_DENIED, $exit);
            return;
        }
        try {
            $dto = VerifyKpiActualDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->verifyActual($user, (int) $id, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '', $exit);
                return;
            }
            ApiResponse::ok(['id' => (int) $id, 'verified' => $dto->verified], [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::verifyActual] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    public function dashboard(bool $exit = true): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'kpi.view')) {
            ApiResponse::forbidden(self::VIEW_DENIED, $exit);
            return;
        }
        try {
            $dto = KpiDashboardQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors, 'ข้อมูลไม่ถูกต้อง', $exit);
                return;
            }
            $result = $this->service->dashboard($user, $dto);
            if ($result === null) {
                ApiResponse::forbidden(self::VIEW_DENIED, $exit);
                return;
            }
            ApiResponse::ok($result, [], $exit);
        } catch (\Throwable $e) {
            error_log("[KpiController::dashboard] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500, null, $exit);
        }
    }

    private function mapError(string $code, bool $exit): void
    {
        switch ($code) {
            case 'not_found':
                ApiResponse::notFound('ไม่พบข้อมูล KPI', $exit);
                return;
            case 'forbidden':
                ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง KPI ของหน่วยงานนี้', $exit);
                return;
            case 'organization_required':
                ApiResponse::validationFailed(
                    ['organization_ids' => 'ต้องระบุหน่วยงานผู้รับผิดชอบอย่างน้อยหนึ่งหน่วยงาน'],
                    'ข้อมูลไม่ถูกต้อง',
                    $exit
                );
                return;
            case 'duplicate_code':
                ApiResponse::error('มีรหัส KPI นี้ในปีงบประมาณนี้อยู่แล้ว', 422, null, $exit);
                return;
            case 'source_not_found':
                ApiResponse::error('ไม่พบแหล่งข้อมูล KPI', 422, null, $exit);
                return;
            case 'definition_not_found':
                ApiResponse::error('ไม่พบนิยาม KPI', 422, null, $exit);
                return;
            case 'reference_not_found':
                ApiResponse::error('ไม่พบรายการอ้างอิงที่ระบุในระบบ', 422, null, $exit);
                return;
            default:
                ApiResponse::error('ดำเนินการไม่สำเร็จ', 500, null, $exit);
        }
    }

    /** @return array<string,string> */
    private static function queryErrors(array $keys): array
    {
        $errors = [];
        foreach ($keys as $key) {
            $value = $_GET[$key] ?? null;
            if ($value === null) {
                continue;
            }
            if (!is_string($value) || !ctype_digit($value) || (int) $value <= 0) {
                $errors[$key] = self::QUERY_MESSAGES[$key] ?? "ค่า {$key} ไม่ถูกต้อง";
            }
        }

        return $errors;
    }

    private static function queryInt(string $key): ?int
    {
        $value = $_GET[$key] ?? null;

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function queryStringParam(string $key): ?string
    {
        $value = $_GET[$key] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private static function currentFiscalYear(): int
    {
        $config = require __DIR__ . '/../../../config/app.php';

        return (int) ($config['fiscal_year']['current'] ?? 0);
    }
}
