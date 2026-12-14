<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The budget request tables in SQLite, shaped like MySQL after migration 115:
 * revision starts at 1, one idempotency key per creator under the same index
 * name, and the ceiling amounts carry numeric affinity like DECIMAL. Money that
 * tests read back stays TEXT, the way PDO returns a MySQL DECIMAL ('100.00').
 */
final class BudgetRequestSchema
{
    public static function create(\PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE budget_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, request_title TEXT,
                request_status TEXT DEFAULT 'draft', current_level INTEGER,
                total_amount TEXT DEFAULT '0.00', created_by INTEGER, org_id INTEGER,
                revision INTEGER NOT NULL DEFAULT 1, idempotency_key TEXT, content_hash TEXT,
                submitted_at TEXT, approved_at TEXT, rejected_at TEXT, rejected_reason TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
             );
             CREATE UNIQUE INDEX uq_budget_requests_creator_idem
                ON budget_requests (created_by, idempotency_key) WHERE idempotency_key IS NOT NULL;
             CREATE TABLE budget_request_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, budget_request_id INTEGER,
                category_item_id INTEGER, item_name TEXT,
                quantity TEXT, unit_price TEXT, amount TEXT, remark TEXT
             );
             CREATE TABLE budget_allocations (
                id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, organization_id INTEGER,
                plan_id INTEGER, category_id INTEGER, item_id INTEGER, activity_id INTEGER,
                allocated_pba NUMERIC DEFAULT 0, allocated_received NUMERIC DEFAULT 0,
                transfer_in NUMERIC DEFAULT 0, transfer_out NUMERIC DEFAULT 0,
                net_budget NUMERIC DEFAULT 0, disbursed NUMERIC DEFAULT 0,
                po_commitment NUMERIC DEFAULT 0, remaining NUMERIC DEFAULT 0,
                status TEXT DEFAULT 'active', deleted_at TEXT
             );
             CREATE TABLE budget_request_approvals (
                id INTEGER PRIMARY KEY AUTOINCREMENT, budget_request_id INTEGER, action TEXT,
                level INTEGER, user_id INTEGER, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP
             );"
        );
    }
}
