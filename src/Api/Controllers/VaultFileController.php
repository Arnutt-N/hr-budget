<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Core\Download;
use App\Services\VaultService;
use App\Services\VaultAccessPolicy;

final class VaultFileController
{
    public function __construct(
        private readonly VaultService $service = new VaultService(),
        private readonly VaultAccessPolicy $policy = new VaultAccessPolicy(),
    ) {}

    public function download(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            if (!$this->policy->allows($user, 'vault.view')) {
                ApiResponse::forbidden('ไม่มีสิทธิ์ดำเนินการ');
            }
            $info = $this->service->getDownloadInfo((int) $id);
            if ($info === null) {
                ApiResponse::notFound('ไม่พบไฟล์');
                return;
            }

            // Hardened streaming: CRLF/MIME guard, nosniff, RFC 5987 filename*.
            Download::sendFile($info['path'], $info['name'], $info['mime']);
        } catch (\Throwable $e) {
            error_log("[VaultFileController::download] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();

        try {
            if (!$this->policy->allows($user, 'vault.manage')) {
                ApiResponse::forbidden('ไม่มีสิทธิ์ดำเนินการ');
            }
            $result = $this->service->deleteFile((int) $id, true);
            if (!$result['success']) {
                ApiResponse::error($result['error'], $result['status'] ?? 422);
            }

            ApiResponse::noContent();
        } catch (\Throwable $e) {
            error_log("[VaultFileController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }
}
