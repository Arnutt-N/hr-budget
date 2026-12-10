<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Dtos\CreateFileDto;
use App\Dtos\CreateFolderDto;
use App\Repositories\FileRepository;
use App\Repositories\FolderRepository;

/**
 * Document-vault orchestration: per-fiscal-year folder tree + file storage.
 *
 * Vault contents are shared; controllers require a global permission because
 * existing rows do not consistently identify their owning organization.
 *
 * Files are stored under public/uploads/vault/<folderId>/ — the path is derived
 * from the integer folder id only, so no user-controlled string ever reaches
 * the filesystem (traversal-proof). Direct web access to that tree is blocked
 * by public/uploads/.htaccess; files are served only via the authenticated
 * download endpoint. Internal storage columns (file_path/stored_name/folder_path)
 * are stripped from API responses.
 */
final class VaultService
{
    private const UPLOAD_BASE = 'uploads/vault';

    public function __construct(
        private readonly FolderRepository $folders = new FolderRepository(),
        private readonly FileRepository $files = new FileRepository(),
    ) {}

    public function listFolders(int $fiscalYear, ?int $parentId): array
    {
        $rows = $parentId !== null
            ? $this->folders->findChildren($parentId)
            : $this->folders->findRoots($fiscalYear);

        return array_map([$this, 'publicFolder'], $rows);
    }

    public function tree(int $fiscalYear): array
    {
        return $this->publicTree($this->folders->findTree($fiscalYear));
    }

    public function years(): array
    {
        return $this->folders->availableYears();
    }

    /**
     * Scaffold a fiscal year's vault with one system (is_system=1) root folder
     * per top-level budget category. Idempotent: categories already scaffolded
     * for the year are skipped, so re-running only fills gaps. Ports the legacy
     * App\Models\Folder::initializeForYear() bootstrap (the `/files/init` route).
     *
     * @return array{success: bool, created?: int, error?: string, status?: int}
     */
    public function initializeYear(int $fiscalYear, int $userId, bool $canMutate): array
    {
        if (!$canMutate) {
            return ['success' => false, 'error' => 'ไม่มีสิทธิ์ดำเนินการ', 'status' => 403];
        }
        if ($fiscalYear <= 0) {
            return ['success' => false, 'error' => 'ปีงบประมาณไม่ถูกต้อง', 'status' => 422];
        }

        $created = 0;
        Database::beginTransaction();
        try {
            foreach ($this->folders->topLevelCategories() as $cat) {
                $categoryId = (int) $cat['id'];
                if ($this->folders->findRootByCategory($fiscalYear, $categoryId) !== null) {
                    continue;
                }

                try {
                    $this->folders->create([
                        'name' => $cat['name_th'],
                        'fiscal_year' => $fiscalYear,
                        'budget_category_id' => $categoryId,
                        'is_system' => 1,
                        'created_by' => $userId,
                    ]);
                    $created++;
                } catch (\PDOException $e) {
                    if (!$this->isUniqueConflict($e)) {
                        throw $e;
                    }
                    // Duplicate-key race: another run inserted first. The plain
                    // read would still see the old REPEATABLE READ snapshot, so
                    // recover with a current (locking) read; if the winner's
                    // row is still not visible, rethrow the real error (M5).
                    if ($this->folders->findRootByCategoryForUpdate($fiscalYear, $categoryId) === null) {
                        throw $e;
                    }
                }
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        return ['success' => true, 'created' => $created];
    }

    private function isUniqueConflict(\PDOException $e): bool
    {
        if (($e->errorInfo[0] ?? '') !== '23000') {
            return false;
        }

        return in_array((int) ($e->errorInfo[1] ?? 0), [1062, 19], true);
    }

    private const MAX_FOLDER_DEPTH = 50;

    private function isWithinDepthLimit(int $parentId): bool
    {
        return count($this->folders->breadcrumb($parentId)) + 1 <= self::MAX_FOLDER_DEPTH;
    }

    /**
     * Remove vault blobs after the database commit. The delete already
     * committed, so a failed reference check or unlink must never fail the
     * request: the blob is preserved and logged for a later cleanup pass, and
     * the remaining blobs in this pass still get processed (F5).
     *
     * @param list<string> $blobPaths web paths of deleted file rows
     * @param list<int> $folderIds folder ids whose on-disk dirs may be empty
     */
    private function cleanupBlobs(array $blobPaths, array $folderIds): void
    {
        // P4: resolve every existence check up front with two batched
        // queries instead of one point lookup per blob/folder.
        try {
            $livePaths = $this->files->existingPaths($blobPaths);
        } catch (\Throwable $e) {
            error_log("[VaultService] blob cleanup batch check failed, blobs preserved (retry later): {$e->getMessage()}");
            $livePaths = null;
        }
        foreach ($blobPaths as $webPath) {
            try {
                if ($livePaths === null || isset($livePaths[$webPath])) {
                    continue;
                }
                $full = FileService::containedPath($webPath);
                if ($full !== null && is_file($full)) {
                    $this->unlinkQuietly($full);
                }
            } catch (\Throwable $e) {
                error_log("[VaultService] blob cleanup check failed, blob preserved (retry later): {$webPath}: {$e->getMessage()}");
            }
        }
        try {
            $liveFolders = $this->files->existingFolderIds($folderIds);
        } catch (\Throwable $e) {
            error_log("[VaultService] folder cleanup batch check failed, blobs preserved (retry later): {$e->getMessage()}");
            $liveFolders = null;
        }
        foreach ($folderIds as $folderId) {
            try {
                $dir = FileService::containedPath(self::UPLOAD_BASE . '/' . $folderId);
                if ($dir === null || !is_dir($dir) || $liveFolders === null || isset($liveFolders[$folderId])) {
                    continue;
                }
                $orphans = [];
                foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                    if (!is_file($file)) {
                        continue;
                    }
                    $orphans[] = self::UPLOAD_BASE . '/' . $folderId . '/' . basename($file);
                }
                $referenced = $this->files->existingPaths($orphans);
                foreach ($orphans as $webPath) {
                    if (isset($referenced[$webPath])) {
                        continue;
                    }
                    $full = FileService::containedPath($webPath);
                    if ($full !== null && is_file($full)) {
                        $this->unlinkQuietly($full);
                    }
                }
            } catch (\Throwable $e) {
                error_log("[VaultService] folder cleanup check failed, blobs preserved in folder {$folderId} (retry later): {$e->getMessage()}");
            }
        }
    }

    private function unlinkQuietly(string $path): void
    {
        if (!@unlink($path)) {
            error_log("[VaultService] could not remove blob after commit: {$path}");
        }
    }

    public function breadcrumb(?int $folderId): array
    {
        return $folderId !== null ? $this->folders->breadcrumb($folderId) : [];
    }

    public function listFiles(int $folderId): array
    {
        return array_map([$this, 'publicFile'], $this->files->findByFolderId($folderId));
    }

    /** @return array{success: bool, folder?: array|null, error?: string, status?: int} */
    public function createFolder(CreateFolderDto $dto, int $userId, bool $canMutate): array
    {
        if (!$canMutate) {
            return ['success' => false, 'error' => 'ไม่มีสิทธิ์ดำเนินการ', 'status' => 403];
        }

        $fiscalYear = $dto->fiscalYear;
        if ($dto->parentId !== null) {
            $parent = $this->folders->findById($dto->parentId);
            if ($parent === null) {
                return ['success' => false, 'error' => 'ไม่พบโฟลเดอร์แม่', 'status' => 404];
            }
            $fiscalYear = $parent['fiscal_year'] !== null ? (int) $parent['fiscal_year'] : null;
            // Same depth policy as the traversal queries: a deeper folder would
            // be invisible to breadcrumb and delete (M6).
            if (!$this->isWithinDepthLimit($dto->parentId)) {
                return ['success' => false, 'error' => 'ไม่สามารถสร้างโฟลเดอร์ลึกเกินกว่าที่ระบบรองรับ', 'status' => 422];
            }
        }

        $id = $this->folders->create([
            'name' => $dto->name,
            'parent_id' => $dto->parentId,
            'fiscal_year' => $fiscalYear,
            'description' => $dto->description,
            'is_system' => 0,
            'created_by' => $userId,
        ]);

        $folder = $this->folders->findById($id);

        return ['success' => true, 'folder' => $folder !== null ? $this->publicFolder($folder) : null];
    }

    /** @return array{success: bool, error?: string, status?: int} */
    public function deleteFolder(int $id, bool $canMutate): array
    {
        if (!$canMutate) {
            return ['success' => false, 'error' => 'ไม่มีสิทธิ์ดำเนินการ', 'status' => 403];
        }

        $folder = $this->folders->findById($id);
        if ($folder === null) {
            return ['success' => false, 'error' => 'ไม่พบโฟลเดอร์', 'status' => 404];
        }

        $folderIds = [];
        Database::beginTransaction();
        try {
            $nodes = $this->folders->findSubtreeNodes($id);

            foreach ($nodes as $node) {
                if ($node['is_system'] !== 0) {
                    Database::rollback();
                    return ['success' => false, 'error' => 'ไม่สามารถลบโฟลเดอร์ระบบได้', 'status' => 422];
                }
                $folderIds[] = $node['id'];
            }

            // Depth cap: a folder whose parent is in the collected set but
            // which is itself missing means the traversal stopped early.
            // Deleting with an incomplete set would orphan rows and blobs (M6).
            if ($this->folders->hasChildrenOutside($folderIds)) {
                Database::rollback();
                return ['success' => false, 'error' => 'โฟลเดอร์ลึกเกินกว่าที่ระบบรองรับ ไม่สามารถลบได้อย่างปลอดภัย', 'status' => 422];
            }

            $blobPaths = $this->files->deleteByFolderIds($folderIds);
            $deleted = $this->folders->delete($id);
            if ($deleted === 0) {
                Database::rollback();
                return ['success' => false, 'error' => 'ไม่พบโฟลเดอร์', 'status' => 404];
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }

        $this->cleanupBlobs($blobPaths, $folderIds);

        return ['success' => true];
    }

    /** @return array{success: bool, file?: array|null, error?: string, status?: int} */
    public function upload(int $folderId, CreateFileDto $dto, int $userId, bool $canMutate): array
    {
        if (!$canMutate) {
            return ['success' => false, 'error' => 'ไม่มีสิทธิ์ดำเนินการ', 'status' => 403];
        }
        if ($dto->tmpPath === null || $dto->extension === null) {
            return ['success' => false, 'error' => 'ไฟล์ไม่ถูกต้อง', 'status' => 422];
        }

        $folder = $this->folders->findById($folderId);
        if ($folder === null) {
            return ['success' => false, 'error' => 'ไม่พบโฟลเดอร์', 'status' => 404];
        }

        // Storage path derived from the integer folder id only (traversal-proof).
        $relativePath = self::UPLOAD_BASE . '/' . $folderId;
        $fullDir = dirname(__DIR__, 2) . '/public/' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (!is_dir($fullDir) && !@mkdir($fullDir, 0755, true) && !is_dir($fullDir)) {
            return ['success' => false, 'error' => 'สร้างโฟลเดอร์จัดเก็บไม่สำเร็จ', 'status' => 500];
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $dto->extension;
        $destination = $fullDir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($dto->tmpPath, $destination)) {
            return ['success' => false, 'error' => 'บันทึกไฟล์ไม่สำเร็จ', 'status' => 500];
        }

        try {
            $id = $this->files->insert([
                'folder_id' => $folderId,
                'original_name' => $dto->originalName,
                'stored_name' => $storedName,
                'file_path' => $relativePath . '/' . $storedName,
                'file_type' => $dto->extension,
                'file_size' => $dto->size,
                // Detect from the MOVED file (the tmp file no longer exists post-move).
                'mime_type' => FileService::detectMimeType($destination, $dto->extension),
                'description' => $dto->description ?? null,
                'uploaded_by' => $userId,
            ]);
        } catch (\Throwable $e) {
            // Do not orphan the blob when the row insert fails.
            if (is_file($destination)) {
                unlink($destination);
            }
            throw $e;
        }

        $file = $this->files->findById($id);

        return ['success' => true, 'file' => $file !== null ? $this->publicFile($file) : null];
    }

    /** @return array{success: bool, error?: string, status?: int} */
    public function deleteFile(int $id, bool $canMutate): array
    {
        if (!$canMutate) {
            return ['success' => false, 'error' => 'ไม่มีสิทธิ์ดำเนินการ', 'status' => 403];
        }

        $file = $this->vaultFileById($id);
        if ($file === null) {
            return ['success' => false, 'error' => 'ไม่พบไฟล์', 'status' => 404];
        }

        // Row first, blob second: a failed delete must not destroy the file
        // while the row still points at it.
        $deleted = $this->files->delete($id);
        if (!$deleted) {
            return ['success' => false, 'error' => 'ลบไฟล์ไม่สำเร็จ', 'status' => 500];
        }

        $full = FileService::containedPath((string) $file['file_path']);
        if ($full !== null && is_file($full)) {
            // Row is already gone; a filesystem refusal must not turn into a
            // 500 after the delete (M6).
            $this->unlinkQuietly($full);
        }

        return ['success' => true];
    }

    /** @return array{path: string, name: string, mime: string}|null */
    public function getDownloadInfo(int $id): ?array
    {
        $file = $this->vaultFileById($id);
        if ($file === null) {
            return null;
        }

        $full = FileService::containedPath((string) $file['file_path']);
        if ($full === null || !is_file($full)) {
            return null;
        }


        return [
            'path' => $full,
            'name' => (string) $file['original_name'],
            'mime' => (string) ($file['mime_type'] ?? 'application/octet-stream'),
        ];
    }

    /** @return array<string,mixed>|null vault rows only; request attachments use FileService. */
    private function vaultFileById(int $id): ?array
    {
        $file = Database::queryOne(
            "SELECT * FROM files WHERE id = ? AND folder_id IS NOT NULL AND folder_id > 0
             AND (request_id IS NULL OR request_id = 0)",
            [$id]
        );

        return $file ?: null;
    }

    /** Strip internal storage column before returning a folder to the client. */
    private function publicFolder(array $folder): array
    {
        unset($folder['folder_path']);

        return $folder;
    }

    /** Strip internal storage columns before returning a file to the client. */
    private function publicFile(array $file): array
    {
        unset($file['file_path'], $file['stored_name']);

        return $file;
    }

    private function publicTree(array $nodes): array
    {
        return array_map(function (array $node): array {
            $node = $this->publicFolder($node);
            if (isset($node['children']) && is_array($node['children'])) {
                $node['children'] = $this->publicTree($node['children']);
            }

            return $node;
        }, $nodes);
    }

}
