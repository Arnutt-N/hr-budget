<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreatePlanDto;
use App\Dtos\UpdatePlanDto;
use App\Services\PlanService;

final class PlanController
{
    public function __construct(
        private readonly PlanService $service = new PlanService()
    ) {}

    public function list(): void
    {
        $user = AuthMiddleware::require();

        // C3: plan master data is a shared reference list. Any authenticated
        // user may read it (Quarterly Plans / Commitments dropdowns); writes
        // stay admin-only in PlanService.
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 50)));
        $result = $this->service->list($page, $perPage);

        ApiResponse::ok($result['data'], $result['meta']);
    }

    public function create(): void
    {
        $user = AuthMiddleware::require();

        // L1 review: admin gate before validation so non-admins get 403
        // regardless of payload validity (no 422/403 oracle).
        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $dto = CreatePlanDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $id = $this->service->create($user['role'] ?? 'viewer', $dto);
            if ($id === null) {
                // Admin already verified above; null here means duplicate code.
                ApiResponse::error('ไม่สามารถสร้างแผนงาน/โครงการได้ อาจมีรหัสนี้อยู่แล้ว', 422);
            }

            $item = $this->service->findById($id);
            ApiResponse::created($item);
        } catch (\Throwable $e) {
            error_log("[PlanController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function show(string $id): void
    {
        $user = AuthMiddleware::require();

        $item = $this->service->findById((int) $id);
        if ($item === null) {
            ApiResponse::notFound('ไม่พบแผนงาน/โครงการ');
            return;
        }

        ApiResponse::ok($item);
    }

    public function update(string $id): void
    {
        $user = AuthMiddleware::require();

        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $dto = UpdatePlanDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $ok = $this->service->update($user['role'] ?? 'viewer', (int) $id, $dto);
            if (!$ok) {
                ApiResponse::forbidden('ไม่มีสิทธิ์แก้ไขแผนงาน/โครงการ');
            }

            $item = $this->service->findById((int) $id);
            ApiResponse::ok($item);
        } catch (\Throwable $e) {
            error_log("[PlanController::update] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();

        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $ok = $this->service->delete($user['role'] ?? 'viewer', (int) $id);
            if (!$ok) {
                ApiResponse::forbidden('ไม่มีสิทธิ์ลบแผนงาน/โครงการ');
            }
            ApiResponse::noContent();
        } catch (\Throwable $e) {
            error_log("[PlanController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }
}
