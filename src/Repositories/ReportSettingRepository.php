<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Values an admin sets for the reports (migration 130). */
class ReportSettingRepository
{
    public function get(string $key): ?string
    {
        $row = Database::queryOne('SELECT setting_value FROM report_settings WHERE setting_key = ?', [$key]);

        return $row === null ? null : (string) $row['setting_value'];
    }

    public function set(string $key, string $value, int $userId): void
    {
        $isSqlite = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $conflict = $isSqlite
            ? 'ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_by = excluded.updated_by'
            : 'ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)';
        Database::query(
            "INSERT INTO report_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) {$conflict}",
            [$key, $value, $userId > 0 ? $userId : null]
        );
    }
}
