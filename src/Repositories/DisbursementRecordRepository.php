<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Disbursement records (per session + activity) and their budget_trackings rows.
 *
 * The tracking upsert is intentionally written as a portable SELECT-then-
 * update/insert keyed on (disbursement_record_id, expense_item_id) so the
 * exact same code path runs under both MySQL (prod) and SQLite (unit tests).
 * MySQL `ON DUPLICATE KEY UPDATE` is deliberately NOT used.
 */
class DisbursementRecordRepository
{
    public function findById(int $id): ?array
    {
        return Database::queryOne(
            "SELECT id, session_id, activity_id, status, revision, created_at, updated_at
             FROM disbursement_records
             WHERE id = ?",
            [$id]
        );
    }

    public function findBySessionAndActivity(int $sessionId, int $activityId): ?array
    {
        return Database::queryOne(
            "SELECT id, session_id, activity_id, status, revision, created_at, updated_at
             FROM disbursement_records
             WHERE session_id = ? AND activity_id = ?",
            [$sessionId, $activityId]
        );
    }

    /**
     * Insert a new record (status defaults to 'draft').
     */
    public function insert(int $sessionId, int $activityId): int
    {
        return Database::insert('disbursement_records', [
            'session_id' => $sessionId,
            'activity_id' => $activityId,
            'status' => 'draft',
        ]);
    }

    /**
     * Optimistic-lock save: bump revision + flip status only when the stored
     * revision still matches the caller's expected value. Returns false when
     * another save won the race (rowCount 0 = stale revision).
     */
    public function markSaved(int $id, int $expectedRevision): bool
    {
        return Database::update(
            'disbursement_records',
            ['status' => 'completed', 'revision' => $expectedRevision + 1],
            'id = ? AND revision = ?',
            [$id, $expectedRevision]
        ) > 0;
    }

    /**
     * All tracking rows for a record (raw; the service keys them by item).
     *
     * @return array<int,array<string,mixed>>
     */
    public function trackingsByRecord(int $recordId): array
    {
        return Database::query(
            "SELECT expense_item_id, expense_group_id, expense_type_id,
                    allocated, transfer, disbursed, pending, po
             FROM budget_trackings
             WHERE disbursement_record_id = ?
             ORDER BY expense_item_id",
            [$recordId]
        );
    }

    /**
     * Portable upsert keyed on (disbursement_record_id, expense_item_id).
     *
     * On insert, only the columns relevant to the tracking wizard are set;
     * budget_category_item_id / budget_type_id / plan_id / project_id stay
     * NULL (matches seed row 57 and avoids the unique_tracking
     * (fiscal_year, budget_category_item_id) collision across records).
     *
     * @param array{
     *   disbursement_record_id:int, activity_id:int,
     *   expense_type_id:?int, expense_group_id:?int, expense_item_id:int,
     *   fiscal_year:int, record_month:?int, organization_id:?int,
     *   allocated:string, transfer:string, disbursed:string, pending:string, po:string
     * } $row
     */
    public function upsertTracking(array $row): void
    {
        // Single statement keyed on uidx_record_item. The previous
        // SELECT-then-INSERT raced concurrent writers on the same record: both
        // saw no row, both inserted, and one rolled back on the unique key.
        // SQLite (unit tests) uses ON CONFLICT; production is MySQL.
        $isSqlite = Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $conflict = $isSqlite
            ? "ON CONFLICT(disbursement_record_id, expense_item_id) DO UPDATE SET
                   allocated = excluded.allocated,
                   transfer  = excluded.transfer,
                   disbursed = excluded.disbursed,
                   pending   = excluded.pending,
                   po        = excluded.po"
            : "ON DUPLICATE KEY UPDATE
                   allocated = VALUES(allocated),
                   transfer  = VALUES(transfer),
                   disbursed = VALUES(disbursed),
                   pending   = VALUES(pending),
                   po        = VALUES(po)";

        Database::query(
            "INSERT INTO budget_trackings
                 (disbursement_record_id, activity_id, expense_type_id, expense_group_id,
                  expense_item_id, fiscal_year, record_month, organization_id,
                  allocated, transfer, disbursed, pending, po)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             {$conflict}",
            [
                $row['disbursement_record_id'],
                $row['activity_id'],
                $row['expense_type_id'],
                $row['expense_group_id'],
                $row['expense_item_id'],
                $row['fiscal_year'],
                $row['record_month'],
                $row['organization_id'],
                $row['allocated'],
                $row['transfer'],
                $row['disbursed'],
                $row['pending'],
                $row['po'],
            ]
        );
    }
}
