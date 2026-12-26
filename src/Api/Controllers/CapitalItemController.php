<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\SaveCapitalItemsDto;
use App\Services\AccessScopeResolver;
use App\Services\CapitalItemService;

/** Settings per fiscal year: the budget items that count as capital spending. */
final class CapitalItemController
{
    public function __construct(
        private readonly CapitalItemService $service = new CapitalItemService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function show(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'masterdata.manage')) {
            ApiResponse::forbidden('เฉพาะผู้ดูแลระบบเท่านั้นที่ตั้งค่ารายการรายจ่ายลงทุนได้');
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
            error_log("[CapitalItemController::show] {$e->getMessage()}");
            ApiResponse::error('โหลดรายการรายจ่ายลงทุนไม่สำเร็จ', 500);
        }
    }

    public function update(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'masterdata.manage')) {
            ApiResponse::forbidden('เฉพาะผู้ดูแลระบบเท่านั้นที่ตั้งค่ารายการรายจ่ายลงทุนได้');
            return;
        }

        try {
            $dto = SaveCapitalItemsDto::fromRequest();
            $errors = $dto->validate();
            if ($errors === []) {
                $errors = $this->service->save($dto, (int) ($user['id'] ?? 0));
            }
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }
            ApiResponse::ok($this->service->settings($dto->fiscalYear));
        } catch (\Throwable $e) {
            error_log("[CapitalItemController::update] {$e->getMessage()}");
            ApiResponse::error('บันทึกรายการรายจ่ายลงทุนไม่สำเร็จ', 500);
        }
    }
}
