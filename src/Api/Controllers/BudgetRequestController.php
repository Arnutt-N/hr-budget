<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Core\BudgetCeilingExceededException;
use App\Core\BudgetCeilingUnavailableException;
use App\Core\ConflictException;
use App\Dtos\ApprovalActionDto;
use App\Dtos\BudgetRequestListQueryDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Services\BudgetRequestService;
use App\Services\WriteDeniedException;

final class BudgetRequestController
{
    private const MSG_CEILING_EXCEEDED = 'ยอดคำขอเกินวงเงินงบประมาณที่ได้รับจัดสรร กรุณาปรับลดจำนวนเงินแล้วลองอีกครั้ง';
    private const MSG_CEILING_UNAVAILABLE = 'ไม่สามารถตรวจสอบวงเงินงบประมาณได้ในขณะนี้ กรุณาลองใหม่อีกครั้งภายหลัง';

    public function __construct(
        private readonly BudgetRequestService $service = new BudgetRequestService()
    ) {}

    public function list(): void
    {
        $user = AuthMiddleware::require();

        $query = BudgetRequestListQueryDto::fromQueryString();
        $errors = $query->validate();
        if (!empty($errors)) {
            ApiResponse::validationFailed($errors);
            return;
        }

        $result = $this->service->list($user, $query);

        ApiResponse::ok($result['data'], $result['meta']);
    }

    public function create(): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = CreateBudgetRequestDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $id = $this->service->create(
                (int) $user['id'],
                $dto,
                (string) ($user['role'] ?? 'staff'),
                $dto->idempotencyKey
            );
            if ($id === null) {
                ApiResponse::error('ไม่สามารถสร้างคำขอได้', 500);
            }

            $request = $this->service->findById(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                $id
            );

            ApiResponse::created($request);
        } catch (WriteDeniedException $e) {
            ApiResponse::forbidden('ไม่มีสิทธิ์สร้างคำขอในหน่วยงานนี้');
        } catch (ConflictException $e) {
            ApiResponse::error('รหัสป้องกันการส่งซ้ำนี้ถูกใช้กับคำขออื่นที่มีข้อมูลต่างกันแล้ว กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง', 409);
            return;
        } catch (BudgetCeilingExceededException $e) {
            ApiResponse::error(self::MSG_CEILING_EXCEEDED, 422);
            return;
        } catch (BudgetCeilingUnavailableException $e) {
            ApiResponse::error(self::MSG_CEILING_UNAVAILABLE, 503);
            return;
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function show(string $id): void
    {
        $user = AuthMiddleware::require();

        $request = $this->service->findById(
            (int) $user['id'],
            $user['role'] ?? 'staff',
            (int) $id
        );

        if ($request === null) {
            ApiResponse::notFound('ไม่พบคำของบประมาณ');
            return;
        }

        ApiResponse::ok($request);
    }

    public function update(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = UpdateBudgetRequestDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $ok = $this->service->update(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id,
                $dto,
                $dto->revision
            );

            if (!$ok) {
                ApiResponse::error('ไม่สามารถแก้ไขคำขอได้ อาจเป็นเพราะสถานะไม่อนุญาต', 422);
            }

            $request = $this->service->findById(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id
            );

            ApiResponse::ok($request);
        } catch (ConflictException $e) {
            ApiResponse::error('ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว กรุณาโหลดข้อมูลล่าสุดแล้วบันทึกอีกครั้ง', 409);
            return;
        } catch (BudgetCeilingExceededException $e) {
            ApiResponse::error(self::MSG_CEILING_EXCEEDED, 422);
            return;
        } catch (BudgetCeilingUnavailableException $e) {
            ApiResponse::error(self::MSG_CEILING_UNAVAILABLE, 503);
            return;
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::update] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $ok = $this->service->delete(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id
            );

            if (!$ok) {
                ApiResponse::error('ไม่สามารถลบคำขอได้', 422);
            }

            ApiResponse::noContent();
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function submit(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $ok = $this->service->submit((int) $user['id'], (int) $id, (string) ($user['role'] ?? 'staff'));
            if (!$ok) {
                ApiResponse::error('ไม่สามารถส่งอนุมัติได้ อาจเป็นเพราะสถานะไม่อนุญาต', 422);
            }

            $request = $this->service->findById(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id
            );

            ApiResponse::ok($request);
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::submit] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function approve(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = ApprovalActionDto::fromRequest();
            $errors = $dto->validate('approve');
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $ok = $this->service->approve((int) $user['id'], $user['role'] ?? 'staff', (int) $id, $dto);
            if (!$ok) {
                ApiResponse::error('ไม่สามารถอนุมัติได้ ตรวจสอบสิทธิ์หรือสถานะคำขอ', 422);
            }

            $request = $this->service->findById(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id
            );

            ApiResponse::ok($request);
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::approve] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function reject(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = ApprovalActionDto::fromRequest();
            $errors = $dto->validate('reject');
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $ok = $this->service->reject((int) $user['id'], $user['role'] ?? 'staff', (int) $id, $dto);
            if (!$ok) {
                ApiResponse::error('ไม่สามารถปฏิเสธได้ ตรวจสอบสิทธิ์หรือสถานะคำขอ', 422);
            }

            $request = $this->service->findById(
                (int) $user['id'],
                $user['role'] ?? 'staff',
                (int) $id
            );

            ApiResponse::ok($request);
        } catch (\Throwable $e) {
            error_log("[BudgetRequestController::reject] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }
}
