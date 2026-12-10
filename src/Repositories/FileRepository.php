<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class FileRepository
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

    /** @param array<int,int> $folderIds @return list<string> */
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

    public function pathExists(string $webPath): bool
    {
        return Database::queryOne('SELECT 1 FROM files WHERE file_path = ? LIMIT 1', [$webPath]) !== null;
    }

    /**
     * P4: batched existence sets for blob cleanup (one query per cleanup
     * pass instead of 2N point lookups over an unindexed file_path).
     *
     * @param list<string> $webPaths
     * @return array<string,true>
     */
    public function existingPaths(array $webPaths): array
    {
        $webPaths = array_values(array_unique($webPaths));
        if ($webPaths === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($webPaths), '?'));
        $rows = Database::query("SELECT file_path FROM files WHERE file_path IN ({$placeholders})", $webPaths);
        $set = [];
        foreach ($rows as $row) {
            $set[(string) $row['file_path']] = true;
        }

        return $set;
    }

    public function folderExists(int $folderId): bool
    {
        return Database::queryOne('SELECT 1 FROM folders WHERE id = ? LIMIT 1', [$folderId]) !== null;
    }

    /**
     * @param list<int> $folderIds
     * @return array<int,true>
     */
    public function existingFolderIds(array $folderIds): array
    {
        $folderIds = array_values(array_unique(array_map('intval', $folderIds)));
        $folderIds = array_filter($folderIds, static fn (int $id): bool => $id > 0);
        if ($folderIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($folderIds), '?'));
        $rows = Database::query("SELECT id FROM folders WHERE id IN ({$placeholders})", array_values($folderIds));
        $set = [];
        foreach ($rows as $row) {
            $set[(int) $row['id']] = true;
        }

        return $set;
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
