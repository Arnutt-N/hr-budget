<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\CreateFileDto;
use App\Repositories\FileRepository;

final class FileService
{
    private const UPLOAD_BASE = 'uploads/requests';
    private const EDITABLE_STATUSES = ['draft', 'saved'];

    public function __construct(
        private readonly FileRepository $repo = new FileRepository(),
        private readonly AccessScopeResolver $scopeResolver = new AccessScopeResolver(),
    ) {}

    /**
     * Additive READ visibility for a request's attachments, mirroring the
     * budget-request scoping from Phase 9 (BudgetRequestService::canViewRequest):
     * admin, the request owner, an org-wide 'all' grant, or a viewer whose
     * granted org subtree contains the request's org. Keeps file listing/download
     * consistent with which requests the viewer can already see.
     *
     * @param array<string,mixed> $request a budget_requests row with created_by + org_id
     */
    private function canReadRequest(int $userId, string $role, array $request): bool
    {
        if ($role === 'admin') {
            return true;
        }
        if ((int) $request['created_by'] === $userId) {
            return true;
        }
        $user = ['id' => $userId, 'role' => $role];
        if (!$this->scopeResolver->can($user, 'request.view')) {
            return false;
        }
        $allowedOrgs = $this->scopeResolver->orgIdsForPermission($user, 'request.view');
        if ($allowedOrgs === null) {
            return true;
        }
        $orgId = isset($request['org_id']) && $request['org_id'] !== null ? (int) $request['org_id'] : null;
        return $orgId !== null && in_array($orgId, $allowedOrgs, true);
    }

    /** @return array{success: bool, file?: array, error?: string} */
    public function upload(int $requestId, CreateFileDto $dto, int $userId, string $role): array
    {
        $request = Database::queryOne("SELECT * FROM budget_requests WHERE id = ?", [$requestId]);
        if ($request === null) {
            return ['success' => false, 'error' => 'ไม่พบคำขอ'];
        }

        if ($role !== 'admin') {
            if ((int) $request['created_by'] !== $userId) {
                return ['success' => false, 'error' => 'ไม่มีสิทธิ์แนบไฟล์'];
            }
            $user = ['id' => $userId, 'role' => $role];
            if (!$this->scopeResolver->can($user, 'request.create')) {
                return ['success' => false, 'error' => 'ไม่มีสิทธิ์แนบไฟล์'];
            }
            $allowedOrgs = $this->scopeResolver->orgIdsForPermission($user, 'request.create');
            $orgId = isset($request['org_id']) && $request['org_id'] !== null ? (int) $request['org_id'] : null;
            if ($allowedOrgs !== null && ($orgId === null ? $allowedOrgs === [] : !in_array($orgId, $allowedOrgs, true))) {
                return ['success' => false, 'error' => 'ไม่มีสิทธิ์แนบไฟล์'];
            }
        }

        // Attachments may only change while the request is still editable;
        // otherwise a document could be added or swapped after approval.
        if (!in_array((string) ($request['request_status'] ?? ''), self::EDITABLE_STATUSES, true)) {
            return ['success' => false, 'error' => 'แนบไฟล์ได้เฉพาะคำขอที่ยังไม่ส่งอนุมัติ'];
        }

        $relativePath = self::UPLOAD_BASE . '/' . $requestId;
        $fullPath = dirname(__DIR__, 2) . '/public/' . $relativePath;

        if (!is_dir($fullPath) && !@mkdir($fullPath, 0755, true) && !is_dir($fullPath)) {
            return ['success' => false, 'error' => 'สร้างโฟลเดอร์ไม่สำเร็จ'];
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $dto->extension;
        $destination = $fullPath . '/' . $storedName;

        // Detect the MIME type before move_uploaded_file() — the tmp file is
        // gone once moved, and finfo_file() on the stale path throws.
        $mimeType = self::detectMimeType($dto->tmpPath, $dto->extension);

        if (!move_uploaded_file($dto->tmpPath, $destination)) {
            return ['success' => false, 'error' => 'บันทึกไฟล์ไม่สำเร็จ'];
        }

        try {
            $id = $this->repo->insert([
                'folder_id' => null,
                'request_id' => $requestId,
                'original_name' => $dto->originalName,
                'stored_name' => $storedName,
                'file_path' => $relativePath . '/' . $storedName,
                'file_type' => $dto->extension,
                'file_size' => $dto->size,
                'mime_type' => $mimeType,
                'uploaded_by' => $userId,
            ]);
        } catch (\Throwable $e) {
            // Do not orphan the blob when the row insert fails.
            if (is_file($destination)) {
                unlink($destination);
            }
            throw $e;
        }

        $file = $this->repo->findById($id);
        return ['success' => true, 'file' => $file !== null ? $this->sanitizeFile($file) : null];
    }

    public function listByRequest(int $requestId, int $userId, string $role): array
    {
        $request = Database::queryOne("SELECT created_by, org_id FROM budget_requests WHERE id = ?", [$requestId]);
        if ($request === null) {
            return [];
        }

        if (!$this->canReadRequest($userId, $role, $request)) {
            return [];
        }

        return array_map([$this, 'sanitizeFile'], $this->repo->findByRequestId($requestId));
    }

    /** @param array<string,mixed> $file @return array<string,mixed> */
    private function sanitizeFile(array $file): array
    {
        unset($file['file_path'], $file['stored_name']);
        return $file;
    }

    /** @return array{path: string, name: string, mime: string}|null */
    public function getDownloadInfo(int $id, int $userId, string $role): ?array
    {
        $file = $this->repo->findById($id);
        if ($file === null) {
            return null;
        }

        $requestId = (int) $file['request_id'];
        if ($requestId <= 0) {
            return null;
        }
        $request = Database::queryOne("SELECT created_by, org_id FROM budget_requests WHERE id = ?", [$requestId]);
        if ($request === null) {
            // Stale attachment whose parent request is gone: only admins may read it.
            if ($role !== 'admin') {
                return null;
            }
        } elseif (!$this->canReadRequest($userId, $role, $request)) {
            return null;
        }

        $full = self::containedPath((string) $file['file_path']);
        if ($full === null || !is_file($full)) {
            return null;
        }

        return [
            'path' => $full,
            'name' => $file['original_name'],
            'mime' => $file['mime_type'],
        ];
    }

    public function delete(int $id, int $userId, string $role): bool
    {
        $file = $this->repo->findById($id);
        if ($file === null) {
            return false;
        }

        $requestId = (int) $file['request_id'];
        if ($requestId <= 0) {
            return false;
        }
        $request = Database::queryOne("SELECT created_by, org_id, request_status FROM budget_requests WHERE id = ?", [$requestId]);
        if ($request === null) {
            // Stale attachment: parent request gone → admin only.
            if ($role !== 'admin') {
                return false;
            }
        } elseif ($role !== 'admin') {
            if ((int) $request['created_by'] !== $userId) {
                return false;
            }
            $user = ['id' => $userId, 'role' => $role];
            if (!$this->scopeResolver->can($user, 'request.create')) {
                return false;
            }
            $allowedOrgs = $this->scopeResolver->orgIdsForPermission($user, 'request.create');
            $orgId = isset($request['org_id']) && $request['org_id'] !== null ? (int) $request['org_id'] : null;
            if ($allowedOrgs !== null && ($orgId === null ? $allowedOrgs === [] : !in_array($orgId, $allowedOrgs, true))) {
                return false;
            }
        }
        // Mirror upload(): attachments are immutable once the request
        // leaves the editable state, so approved evidence cannot vanish.
        // Admins keep override authority (evidence correction after a
        // mistaken approval).
        if ($role !== 'admin'
            && $request !== null
            && !in_array((string) ($request['request_status'] ?? ''), self::EDITABLE_STATUSES, true)
        ) {
            return false;
        }

        $full = self::containedPath((string) $file['file_path']);
        $deleted = $this->repo->delete($id);
        if ($deleted && $full !== null && is_file($full)) {
            unlink($full);
        }

        return $deleted;
    }

    /** Resolve a stored web path and keep it under public/. */
    public static function containedPath(string $webPath): ?string
    {
        $osPath = str_replace('/', DIRECTORY_SEPARATOR, $webPath);
        $real = realpath(dirname(__DIR__, 2) . '/public/' . $osPath);
        $root = realpath(dirname(__DIR__, 2) . '/public');

        if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    public static function detectMimeType(string $path, string $extension): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detected = $finfo !== false ? finfo_file($finfo, $path) : false;
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if ($detected !== false && $detected !== 'application/octet-stream') {
            return $detected;
        }

        $mimeMap = [
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'csv' => 'text/csv',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
        ];

        return $mimeMap[$extension] ?? 'application/octet-stream';
    }
}
