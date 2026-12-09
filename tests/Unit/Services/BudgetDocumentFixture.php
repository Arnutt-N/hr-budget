<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

/**
 * Reference tables and insert helpers for the PR 3A services (migrations
 * 106-110). Only the columns the repositories touch are declared; constraints
 * are omitted because the SQLite harness does not enforce them and the
 * migrations are guarded by BudgetDocumentMigrationRollbackTest instead.
 *
 * Used on top of RbacSqliteTestCase (organizations/users/roles/permissions).
 */
trait BudgetDocumentFixture
{
    private function createBudgetDocumentSchema(\PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT, name_th TEXT, fiscal_year INTEGER, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE projects (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                plan_id INTEGER, code TEXT, name_th TEXT, fiscal_code TEXT
             );
             CREATE TABLE activities (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER, code TEXT, name_th TEXT
             );
             CREATE TABLE expense_types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT, name_th TEXT, fiscal_code TEXT,
                expenditure_nature TEXT DEFAULT 'recurring', is_active INTEGER DEFAULT 1
             );
             CREATE TABLE budget_line_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER,
                ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER,
                allocated_pba REAL DEFAULT 0, source TEXT DEFAULT 'manual',
                expenditure_nature TEXT, budget_source TEXT DEFAULT 'budgetary',
                deleted_at TEXT
             );
             CREATE TABLE budget_quarterly_plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL, organization_id INTEGER NOT NULL,
                plan_id INTEGER NOT NULL, project_id INTEGER, activity_id INTEGER,
                expense_type_id INTEGER,
                q1_amount REAL DEFAULT 0, q2_amount REAL DEFAULT 0,
                q3_amount REAL DEFAULT 0, q4_amount REAL DEFAULT 0,
                total_amount REAL DEFAULT 0, source_doc_ref TEXT,
                created_by INTEGER, updated_by INTEGER,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
             );
             CREATE TABLE multi_year_commitments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL, organization_id INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
                item_name TEXT NOT NULL, commitment_status TEXT DEFAULT 'ongoing',
                budget_source TEXT DEFAULT 'budgetary',
                total_ceiling REAL DEFAULT 0, quantity REAL, unit TEXT, unit_price REAL,
                province_id INTEGER, district_id INTEGER, location_detail TEXT,
                start_fiscal_year INTEGER, end_fiscal_year INTEGER,
                source_doc_ref TEXT, remarks TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                deleted_at TEXT
             );
             CREATE TABLE multi_year_commitment_schedules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                commitment_id INTEGER NOT NULL, schedule_fiscal_year INTEGER NOT NULL,
                schedule_type TEXT NOT NULL, amount REAL DEFAULT 0
             );
             CREATE TABLE mtef_projections (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                base_fiscal_year INTEGER NOT NULL, target_fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, expense_type_id INTEGER,
                budget_source TEXT DEFAULT 'budgetary', projection_type TEXT NOT NULL,
                amount REAL DEFAULT 0, grain_key TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
             );
             CREATE TABLE non_budgetary_fund_plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                base_fiscal_year INTEGER NOT NULL, target_fiscal_year INTEGER NOT NULL,
                organization_id INTEGER NOT NULL, fund_name TEXT NOT NULL,
                metric_category TEXT NOT NULL, amount REAL DEFAULT 0, notes TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
             );
             CREATE TABLE strategic_nodes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parent_id INTEGER, node_type TEXT NOT NULL, code TEXT NOT NULL,
                name_th TEXT NOT NULL, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE plan_strategic_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL, organization_id INTEGER NOT NULL,
                plan_id INTEGER NOT NULL, allocation_strategy_id INTEGER NOT NULL,
                master_plan_id INTEGER, national_strategy_id INTEGER,
                allocated_amount REAL DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
             );"
        );
    }

    /** @param array<string,mixed> $row */
    private function insertRow(string $table, array $row): int
    {
        $columns = implode(', ', array_keys($row));
        $placeholders = implode(', ', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})")
            ->execute(array_values($row));

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array{id:int,role:string} */
    private function editorFor(int $organizationId): array
    {
        $user = $this->makeUser('budget_editor');
        $this->grant($user['id'], 'budget_editor', 'organization', $organizationId);

        return $user;
    }

    /** @return array{id:int,role:string} */
    private function viewerFor(int $organizationId): array
    {
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $organizationId);

        return $user;
    }

    /** @param array<string,mixed> $overrides */
    private function makePlan(array $overrides = []): int
    {
        return $this->insertRow('plans', array_merge([
            'code' => 'P-' . bin2hex(random_bytes(3)),
            'name_th' => 'แผนทดสอบ',
            'fiscal_year' => 2568,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function makeExpenseType(string $nature = 'recurring', array $overrides = []): int
    {
        return $this->insertRow('expense_types', array_merge([
            'code' => 'ET-' . bin2hex(random_bytes(3)),
            'name_th' => 'หมวดทดสอบ',
            'fiscal_code' => null,
            'expenditure_nature' => $nature,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertQuarterlyPlan(array $overrides = []): int
    {
        return $this->insertRow('budget_quarterly_plans', array_merge([
            'fiscal_year' => 2568,
            'organization_id' => 1,
            'plan_id' => 1,
            'q1_amount' => 0,
            'q2_amount' => 0,
            'q3_amount' => 0,
            'q4_amount' => 0,
            'total_amount' => 0,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertCommitment(array $overrides = []): int
    {
        return $this->insertRow('multi_year_commitments', array_merge([
            'fiscal_year' => 2568,
            'organization_id' => 1,
            'item_name' => 'รายการผูกพันทดสอบ',
            'commitment_status' => 'ongoing',
            'budget_source' => 'budgetary',
            'total_ceiling' => 1000,
        ], $overrides));
    }

    private function insertSchedule(int $commitmentId, int $year, string $type, float $amount): int
    {
        return $this->insertRow('multi_year_commitment_schedules', [
            'commitment_id' => $commitmentId,
            'schedule_fiscal_year' => $year,
            'schedule_type' => $type,
            'amount' => $amount,
        ]);
    }

    /** @param array<string,mixed> $overrides */
    private function insertMtef(array $overrides = []): int
    {
        return $this->insertRow('mtef_projections', array_merge([
            'base_fiscal_year' => 2569,
            'target_fiscal_year' => 2569,
            'organization_id' => 1,
            'budget_source' => 'budgetary',
            'projection_type' => 'approved_act',
            'amount' => 0,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertFundPlan(array $overrides = []): int
    {
        return $this->insertRow('non_budgetary_fund_plans', array_merge([
            'base_fiscal_year' => 2569,
            'target_fiscal_year' => 2569,
            'organization_id' => 1,
            'fund_name' => 'กองทุนทดสอบ',
            'metric_category' => 'revenue',
            'amount' => 0,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertStrategicNode(array $overrides = []): int
    {
        return $this->insertRow('strategic_nodes', array_merge([
            'node_type' => 'allocation_strategy',
            'code' => 'S-' . bin2hex(random_bytes(3)),
            'name_th' => 'ยุทธศาสตร์ทดสอบ',
            'sort_order' => 0,
            'is_active' => 1,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertStrategicLink(array $overrides = []): int
    {
        return $this->insertRow('plan_strategic_links', array_merge([
            'fiscal_year' => 2568,
            'organization_id' => 1,
            'plan_id' => 1,
            'allocation_strategy_id' => 1,
            'allocated_amount' => 0,
        ], $overrides));
    }

    /** @param array<string,mixed> $overrides */
    private function insertBudgetLineItem(array $overrides = []): int
    {
        return $this->insertRow('budget_line_items', array_merge([
            'fiscal_year' => 2568,
            'allocated_pba' => 0,
            'source' => 'manual',
        ], $overrides));
    }
}
