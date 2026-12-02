<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreateUserDto;
use App\Dtos\UpdateUserDto;
use App\Services\AccessScopeResolver;
use App\Services\UserService;

final class UserController
{
    public function __construct(
        private readonly UserService $service = new UserService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function list(): void
    {
        $user = AuthMiddleware::require();

        if (!$this->resolver->can($user, 'user.manage')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 50)));
        $result = $this->service->list($user, $page, $perPage);

        ApiResponse::ok($result['data'], $result['meta']);
    }

    public function create(): void
    {
        $user = AuthMiddleware::require();

        if (!$this->resolver->can($user, 'user.manage')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์');
            return;
        }

        try {
            $dto = CreateUserDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->create($user, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '');
                return;
            }

            $item = $this->service->findById((int) $result['id']);
            ApiResponse::created($item);
        } catch (\Throwable $e) {
            error_log("[UserController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function show(string $id): void
    {
        $user = AuthMiddleware::require();

        if (!$this->resolver->can($user, 'user.manage')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์');
            return;
        }

        $item = $this->service->findByIdForActor($user, (int) $id);
        if ($item === null) {
            ApiResponse::notFound('ไม่พบผู้ใช้');
            return;
        }

        ApiResponse::ok($item);
    }

    public function update(string $id): void
    {
        $user = AuthMiddleware::require();

        if (!$this->resolver->can($user, 'user.manage')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์');
            return;
        }

        try {
            $dto = UpdateUserDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->update($user, (int) $id, $dto);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '');
                return;
            }

            $item = $this->service->findById((int) $id);
            ApiResponse::ok($item);
        } catch (\Throwable $e) {
            error_log("[UserController::update] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();

        if (!$this->resolver->can($user, 'user.manage')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์');
            return;
        }

        try {
            $result = $this->service->delete($user, (int) $id);
            if (!$result['ok']) {
                $this->mapError($result['error'] ?? '');
                return;
            }
            ApiResponse::noContent();
        } catch (\Throwable $e) {
            error_log("[UserController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    private function mapError(string $code): void
    {
        switch ($code) {
            case 'not_found':
                ApiResponse::notFound('ไม่พบผู้ใช้');
                return;
            case 'forbidden':
            case 'forbidden_admin_role':
            case 'forbidden_no_org_scope':
                ApiResponse::forbidden('ไม่มีสิทธิ์ดำเนินการกับผู้ใช้นี้');
                return;
            case 'duplicate_email':
                ApiResponse::error('ไม่สามารถบันทึกผู้ใช้ได้ อาจมีอีเมลนี้อยู่แล้ว', 422);
                return;
            case 'delete_conflict':
            case 'update_conflict':
                ApiResponse::error('ไม่สามารถบันทึกผู้ใช้ได้ เนื่องจากมีข้อมูลที่เกี่ยวข้องอยู่', 409);
                return;
            case 'cannot_self_demote':
            case 'cannot_self_change_role':
            case 'cannot_self_deactivate':
            case 'cannot_self_delete':
                ApiResponse::error('ไม่สามารถเปลี่ยนแปลงสิทธิ์หรือสถานะของตนเองได้', 422);
                return;
            case 'revoke_failed':
                ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
                return;
            default:
                ApiResponse::error('ดำเนินการไม่สำเร็จ', 422);
        }
    }
}
