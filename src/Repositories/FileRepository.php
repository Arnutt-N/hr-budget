<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class FileRepository
{
    public function findByRequestId(int $requestId): array
    {
        return Database::query(
            "SELECT f.*, u.name as uploaded_by_name
             FROM files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.request_id = ?
             ORDER BY f.created_at DESC",
            [$requestId]
        );
    }

    public function findByFolderId(int $folderId): array
    {
        return Database::query(
            "SELECT f.*, u.name as uploaded_by_name
             FROM files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.folder_id = ?
             ORDER BY f.created_at DESC",
            [$folderId]
        );
    }

    /**
     * @param array<int,int> $folderIds
     * @return array<int,array<string,mixed>>
     */
    /** @param array<int,int> $folderIds */
    public function deleteByFolderIds(array $folderIds): array
    {
        $folderIds = array_values(array_unique(array_map('intval', $folderIds)));
        if ($folderIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($folderIds), '?'));
        $paths = array_map(
            static fn (array $row): string => (string) $row['file_path'],
            Database::query("SELECT file_path FROM files WHERE folder_id IN ({$placeholders})", $folderIds)
        );
        Database::delete('files', "folder_id IN ({$placeholders})", $folderIds);
        return $paths;
    }

    /** @return list<string> */
    public function findOrphanedPaths(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['file_path'],
            Database::query('SELECT file_path FROM files WHERE folder_id IS NOT NULL AND folder_id NOT IN (SELECT id FROM folders)')
        );
    }

    public function findById(int $id): ?array
    {
        return Database::queryOne("SELECT * FROM files WHERE id = ?", [$id]);
    }

    public function insert(array $data): int
    {
        return Database::insert('files', $data);
    }

    public function delete(int $id): bool
    {
        return Database::delete('files', 'id = ?', [$id]) > 0;
    }
}
