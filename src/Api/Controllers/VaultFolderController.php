<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreateFileDto;
use App\Dtos\CreateFolderDto;
use App\Services\VaultService;
use App\Services\VaultAccessPolicy;

final class VaultFolderController
{
    public function __construct(
        private readonly VaultService $service = new VaultService(),
        private readonly VaultAccessPolicy $policy = new VaultAccessPolicy(),
    ) {}

    public function capabilities(): void
    {
        $user = AuthMiddleware::require();
        ApiResponse::ok([
            'read' => $this->policy->allows($user, 'vault.view'),
            'write' => $this->policy->allows($user, 'vault.manage'),
        ]);
    }

    private function authorize(array $user, string $permission): void
    {
        if (!$this->policy->allows($user, $permission)) {
            ApiResponse::forbidden('ไม่มีสิทธิ์ดำเนินการ');
        }
    }

    public function listFolders(): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.view');
            $year = (int) ($_GET['year'] ?? 0);
            $parent = isset($_GET['parent']) && $_GET['parent'] !== '' ? (int) $_GET['parent'] : null;

            // A root listing needs a fiscal year; a child listing is keyed by parent.
            if ($parent === null && $year <= 0) {
                ApiResponse::error('กรุณาระบุปีงบประมาณ', 400);
            }

            ApiResponse::ok([
                'folders' => $this->service->listFolders($year, $parent),
                'breadcrumb' => $this->service->breadcrumb($parent),
            ]);
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::listFolders] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function tree(): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.view');
            $year = (int) ($_GET['year'] ?? 0);
            if ($year <= 0) {
                ApiResponse::error('กรุณาระบุปีงบประมาณ', 400);
            }

            ApiResponse::ok($this->service->tree($year));
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::tree] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function years(): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.view');
            ApiResponse::ok($this->service->years());
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::years] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    /**
     * Scaffold a fiscal year's standard (system) folders. POSTs a JSON body
     * `{ "fiscal_year": <int> }` (mirrors CreateFolderDto::fromRequest's
     * php://input parsing). Mutation → admin|editor only (enforced in service).
     */
    public function initialize(): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.manage');
            $year = $this->readYearFromBody();
            if ($year <= 0) {
                ApiResponse::error('กรุณาระบุปีงบประมาณ', 400);
            }

            $result = $this->service->initializeYear($year, (int) $user['id'], true);
            if (!$result['success']) {
                ApiResponse::error($result['error'], $result['status'] ?? 422);
            }

            ApiResponse::created(['fiscal_year' => $year, 'created' => $result['created']]);
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::initialize] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    private function readYearFromBody(): int
    {
        $raw = file_get_contents('php://input');
        if ($raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['fiscal_year']) && $decoded['fiscal_year'] !== '') {
                return (int) $decoded['fiscal_year'];
            }
        }

        // Form-encoded fallback.
        return (int) ($_POST['fiscal_year'] ?? 0);
    }

    public function create(): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.manage');
            $dto = CreateFolderDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->createFolder($dto, (int) $user['id'], true);
            if (!$result['success']) {
                ApiResponse::error($result['error'], $result['status'] ?? 422);
            }

            ApiResponse::created($result['folder']);
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.manage');
            $result = $this->service->deleteFolder((int) $id, true);
            if (!$result['success']) {
                ApiResponse::error($result['error'], $result['status'] ?? 422);
            }

            ApiResponse::noContent();
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function listFiles(string $folderId): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.view');
            ApiResponse::ok($this->service->listFiles((int) $folderId));
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::listFiles] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function upload(string $folderId): void
    {
        $user = AuthMiddleware::require();

        try {
            $this->authorize($user, 'vault.manage');
            $dto = CreateFileDto::fromUpload();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->upload((int) $folderId, $dto, (int) $user['id'], true);
            if (!$result['success']) {
                ApiResponse::error($result['error'], $result['status'] ?? 422);
            }

            ApiResponse::created($result['file']);
        } catch (\Throwable $e) {
            error_log("[VaultFolderController::upload] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }
}
