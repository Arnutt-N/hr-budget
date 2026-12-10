<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migrations 106-110 and their rollback pairs (PR 3A).
 * The SQL is never executed here; these tests pin the objects each forward
 * migration creates, the objects each rollback may drop, and the runner-ledger
 * reconciliation that lets a forward run re-apply it. Mirrors
 * KpiMigrationRollbackTest.
 */
final class BudgetDocumentMigrationRollbackTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    public function test106CreatesStrategicLinkageTables(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '106_create_strategic_linkage_tables.sql');

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS strategic_nodes', $sql);
        $this->assertStringContainsString("ENUM('national_strategy', 'master_plan', 'allocation_strategy')", $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_strategic_node_type_code (node_type, code)', $sql);
        $this->assertStringContainsString('KEY idx_strategic_parent (parent_id)', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS plan_strategic_links', $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_psl_grain (fiscal_year, organization_id, plan_id, allocation_strategy_id)', $sql);
        $this->assertStringContainsString('KEY idx_psl_org_fy (organization_id, fiscal_year)', $sql);
        $this->assertStringContainsString('REFERENCES organizations (id) ON DELETE CASCADE', $sql);
        $this->assertStringContainsString('REFERENCES plans (id) ON DELETE CASCADE', $sql);
        $this->assertStringContainsString('REFERENCES strategic_nodes (id) ON DELETE SET NULL', $sql);
    }

    public function test106RollbackDropsOnlyItsOwnTablesAndReconcilesTheLedger(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '106_rollback_create_strategic_linkage_tables.sql');

        $this->assertStringContainsString('DROP TABLE IF EXISTS plan_strategic_links;', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS strategic_nodes;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS organizations;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS plans;', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''106_create_strategic_linkage_tables.sql''",
            $sql
        );
    }

    public function test107AddsGuardedColumnsBackfillsCapitalAndCreatesFundPlans(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '107_add_budget_source_and_expenditure_nature.sql');

        $this->assertStringContainsString("ADD COLUMN expenditure_nature ENUM(''recurring'',''capital'') NOT NULL DEFAULT ''recurring''", $sql);
        $this->assertStringContainsString("ADD COLUMN budget_source ENUM(''budgetary'',''non_budgetary'') NOT NULL DEFAULT ''budgetary''", $sql);
        $this->assertStringContainsString("fiscal_code IN ('031', '032')", $sql);
        $this->assertStringContainsString("name_th LIKE '%ลงทุน%'", $sql);
        $this->assertStringContainsString("expenditure_nature <> 'capital'", $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS non_budgetary_fund_plans', $sql);
        $this->assertStringContainsString("ENUM('opening_balance', 'revenue', 'expenditure', 'closing_balance', 'co_funding')", $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_nbfp_grain (base_fiscal_year, target_fiscal_year, organization_id, fund_name, metric_category)', $sql);
        $this->assertStringContainsString('information_schema.COLUMNS', $sql);
    }

    public function test107RollbackDropsItsObjectsAndKeepsTheNatureBackfill(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '107_rollback_add_budget_source_and_expenditure_nature.sql');

        $this->assertStringContainsString('DROP COLUMN expenditure_nature', $sql);
        $this->assertStringContainsString('DROP COLUMN budget_source', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS non_budgetary_fund_plans;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS expense_types;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS budget_line_items;', $sql);
        // The capital backfill is data, not schema: the rollback must not try
        // to recompute it from the repaired Thai names.
        $this->assertStringNotContainsString("SET expenditure_nature = 'capital'", $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''107_add_budget_source_and_expenditure_nature.sql''",
            $sql
        );
    }

    public function test108CreatesMtefWithThe103GrainPattern(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '108_create_mtef_projections.sql');

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS mtef_projections', $sql);
        $this->assertStringContainsString('grain_key VARCHAR(191) NULL', $sql);
        $this->assertStringContainsString("CONCAT_WS('|',", $sql);
        $this->assertStringContainsString('COALESCE(plan_id, -1)', $sql);
        $this->assertStringContainsString('MODIFY grain_key VARCHAR(191) NOT NULL', $sql);
        $this->assertStringContainsString("IS_NULLABLE", $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_mtef_grain (grain_key)', $sql);
        $this->assertStringContainsString('information_schema.STATISTICS', $sql);
        $this->assertStringContainsString("ENUM('actual_prior', 'approved_act', 'forward_estimate')", $sql);
        $this->assertStringContainsString('KEY idx_mtef_base_org (base_fiscal_year, organization_id, target_fiscal_year)', $sql);
    }

    public function test108RollbackDropsOnlyItsTableAndReconcilesTheLedger(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '108_rollback_create_mtef_projections.sql');

        $this->assertStringContainsString('DROP TABLE IF EXISTS mtef_projections;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS organizations;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS expense_types;', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''108_create_mtef_projections.sql''",
            $sql
        );
    }

    public function test109CreatesCommitmentsAndSchedules(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '109_create_multi_year_commitments.sql');

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS multi_year_commitments', $sql);
        $this->assertStringContainsString("ENUM('ongoing', 'new', 'waitlist')", $sql);
        $this->assertStringContainsString('deleted_at TIMESTAMP NULL DEFAULT NULL', $sql);
        $this->assertStringContainsString('REFERENCES provinces (id) ON DELETE SET NULL', $sql);
        $this->assertStringContainsString('REFERENCES districts (id) ON DELETE SET NULL', $sql);
        $this->assertStringContainsString('KEY idx_myc_org_fy (organization_id, fiscal_year)', $sql);
        $this->assertStringContainsString('KEY idx_myc_status (commitment_status)', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS multi_year_commitment_schedules', $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_mycs_commit_fy (commitment_id, schedule_fiscal_year)', $sql);
        $this->assertStringContainsString("ENUM('prior_allocated', 'current_fy', 'future_committed')", $sql);
        $this->assertStringContainsString('REFERENCES multi_year_commitments (id) ON DELETE CASCADE', $sql);
    }

    public function test109RollbackDropsTheChildBeforeTheParentAndReconcilesTheLedger(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '109_rollback_create_multi_year_commitments.sql');

        $schedules = strpos($sql, 'DROP TABLE IF EXISTS multi_year_commitment_schedules;');
        $commitments = strpos($sql, 'DROP TABLE IF EXISTS multi_year_commitments;');
        self::assertNotFalse($schedules);
        self::assertNotFalse($commitments);
        self::assertLessThan($commitments, $schedules, 'the child table must drop before the parent');
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS provinces;', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''109_create_multi_year_commitments.sql''",
            $sql
        );
    }

    public function test110CreatesQuarterlyPlansAndRollbackDropsOnlyIt(): void
    {
        $forward = (string) file_get_contents(self::MIGRATIONS . '110_create_budget_quarterly_plans.sql');

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS budget_quarterly_plans', $forward);
        foreach (['q1_amount', 'q2_amount', 'q3_amount', 'q4_amount', 'total_amount'] as $column) {
            $this->assertStringContainsString($column . ' DECIMAL(15,2) NOT NULL DEFAULT 0.00', $forward);
        }
        $this->assertStringContainsString('KEY idx_bqp_fy_org_plan (fiscal_year, organization_id, plan_id, project_id, activity_id)', $forward);
        $this->assertStringContainsString('REFERENCES plans (id) ON DELETE CASCADE', $forward);

        $rollback = (string) file_get_contents(self::MIGRATIONS . '110_rollback_create_budget_quarterly_plans.sql');
        $this->assertStringContainsString('DROP TABLE IF EXISTS budget_quarterly_plans;', $rollback);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS plans;', $rollback);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''110_create_budget_quarterly_plans.sql''",
            $rollback
        );
    }

    public function testManifestApplies106Through110InOrder(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));
        $previous = strpos($manifest, "105_kpi_permissions_and_silo_bridge_indexes.sql\n");
        self::assertNotFalse($previous);

        foreach ([
            '106_create_strategic_linkage_tables.sql',
            '107_add_budget_source_and_expenditure_nature.sql',
            '108_create_mtef_projections.sql',
            '109_create_multi_year_commitments.sql',
            '110_create_budget_quarterly_plans.sql',
        ] as $filename) {
            $position = strpos($manifest, $filename . "\n");
            self::assertNotFalse($position, $filename);
            self::assertGreaterThan($previous, $position, $filename);
            $previous = $position;
        }
    }
}
