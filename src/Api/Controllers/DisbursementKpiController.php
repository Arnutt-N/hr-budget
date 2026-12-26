<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\SaveDisbursementKpiDto;
use App\Services\AccessScopeResolver;
use App\Services\DisbursementKpiService;

/** Settings per fiscal year: the targets and the budget base of the disbursement KPI. */
final class DisbursementKpiController
{
    public function __construct(
        private readonly DisbursementKpiService $service = new DisbursementKpiService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function show(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'masterdata.manage')) {
            ApiResponse::forbidden('เฉพาะผู้ดูแลระบบเท่านั้นที่ตั้งเป้าหมายการเบิกจ่ายได้');
            return;
        }
        $fiscalYear = filter_var($_GET['fiscal_year'] ?? null, FILTER_VALIDATE_INT);
        if ($fiscalYear === false || $fiscalYear <= 0) {
            ApiResponse::validationFailed(['fiscal_year' => 'ปีงบประมาณไม่ถูกต้อง']);
            return;
        }

        try {
            ApiResponse::ok($this->service->settings($fiscalYear));
        } catch (\Throwable $e) {
            error_log("[DisbursementKpiController::show] {$e->getMessage()}");
            ApiResponse::error('โหลดเป้าหมายการเบิกจ่ายไม่สำเร็จ', 500);
        }
    }

    public function update(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'masterdata.manage')) {
            ApiResponse::forbidden('เฉพาะผู้ดูแลระบบเท่านั้นที่ตั้งเป้าหมายการเบิกจ่ายได้');
            return;
        }

        try {
            $dto = SaveDisbursementKpiDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }
            $this->service->save($dto, (int) ($user['id'] ?? 0));
            ApiResponse::ok($this->service->settings($dto->fiscalYear));
        } catch (\Throwable $e) {
            error_log("[DisbursementKpiController::update] {$e->getMessage()}");
            ApiResponse::error('บันทึกเป้าหมายการเบิกจ่ายไม่สำเร็จ', 500);
        }
    }
}
