<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for migrations 104/105 and their rollback pairs. The SQL
 * is never executed here; these tests pin the objects each rollback may drop
 * and the runner-ledger reconciliation that lets a forward run re-apply it.
 */
final class KpiMigrationRollbackTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';

    public function test104AddsGuardedColumnsTableBackfillAndIndex(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '104_extend_kpi_for_action_plan.sql');

        $this->assertStringContainsString("ENUM(''ministry_goal'',''agency_goal'',''output_project'',''activity'')", $sql);
        $this->assertStringContainsString("ENUM(''quantity'',''quality'')", $sql);
        $this->assertStringContainsString('service_goal_text VARCHAR(500) NULL', $sql);
        $this->assertStringContainsString("COLUMN_NAME = 'kpi_level'", $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS kpi_target_organizations', $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_kto_target_org (kpi_target_id, organization_id)', $sql);
        $this->assertStringContainsString('FOREIGN KEY (kpi_target_id) REFERENCES kpi_targets (id) ON DELETE CASCADE', $sql);
        $this->assertStringContainsString('FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE', $sql);
        $this->assertStringContainsString('INSERT IGNORE INTO kpi_target_organizations', $sql);
        $this->assertStringContainsString("SELECT id, organization_id, 'lead'", $sql);
        $this->assertStringContainsString('idx_kpi_targets_plan_grain', $sql);
        $this->assertStringContainsString('information_schema.STATISTICS', $sql);
    }

    public function test104RollbackDropsOnlyItsOwnObjectsAndReconcilesTheLedger(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '104_rollback_extend_kpi_for_action_plan.sql');

        $this->assertStringContainsString('DROP INDEX idx_kpi_targets_plan_grain', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS kpi_target_organizations;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS kpi_targets;', $sql);
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS kpi_definitions;', $sql);
        $this->assertStringContainsString('DROP COLUMN kpi_level', $sql);
        $this->assertStringContainsString('DROP COLUMN indicator_category', $sql);
        $this->assertStringContainsString('DROP COLUMN service_goal_text', $sql);
        $this->assertStringNotContainsString('DELETE FROM kpi_targets', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''104_extend_kpi_for_action_plan.sql''",
            $sql
        );
    }

    public function test105SeedsPermissionsWithAnOwnershipLedgerAndIndex(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '105_kpi_permissions_and_silo_bridge_indexes.sql');

        foreach (['kpi.view', 'kpi.manage', 'kpi.record_actual'] as $code) {
            $this->assertStringContainsString("'{$code}'", $sql);
        }
        $this->assertStringContainsString("'ดูข้อมูลและรายงาน KPI'", $sql);
        $this->assertStringContainsString("'จัดการนิยามและเป้าหมาย KPI'", $sql);
        $this->assertStringContainsString("'บันทึกผลการดำเนินงาน KPI'", $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_105_kpi_seed', $sql);
        $this->assertStringContainsString('INSERT INTO migration_105_kpi_seed', $sql);
        $this->assertStringContainsString('INSERT IGNORE INTO role_permissions', $sql);
        $this->assertStringContainsString('idx_bli_plan_vs_actual', $sql);
        $this->assertStringContainsString('information_schema.STATISTICS', $sql);
        $this->assertStringNotContainsString('user_access_grants', $sql);
    }

    public function test105RollbackRemovesOnlyLedgeredGrantsAndPermissions(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '105_rollback_kpi_permissions_and_silo_bridge_indexes.sql'));

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_105_kpi_seed', $sql);
        $this->assertStringContainsString('DELETE rp FROM role_permissions rp' . "\n" . 'JOIN migration_105_kpi_seed seed', $sql);
        $this->assertStringContainsString('LEFT JOIN role_permissions rp ON rp.permission_id = p.id', $sql);
        $this->assertStringContainsString("p.code IN ('kpi.view', 'kpi.manage', 'kpi.record_actual')", $sql);
        $this->assertStringContainsString('DELETE FROM migration_105_kpi_seed;', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS migration_105_kpi_seed;', $sql);
        $this->assertStringContainsString('DROP INDEX idx_bli_plan_vs_actual', $sql);
        $this->assertStringNotContainsString('DELETE FROM roles', $sql);
        $this->assertStringNotContainsString('DELETE FROM user_access_grants', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''105_kpi_permissions_and_silo_bridge_indexes.sql''",
            $sql
        );
        $this->assertGreaterThan(
            strpos($sql, 'DROP TABLE IF EXISTS migration_105_kpi_seed;'),
            strpos($sql, "DELETE FROM schema_migrations WHERE filename = ''105_kpi_permissions_and_silo_bridge_indexes.sql''"),
            'ledger reconciliation must come after the seed table drop'
        );
    }

    public function test105RollbackKeepsDdlOutsideTheTransaction(): void
    {
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '105_rollback_kpi_permissions_and_silo_bridge_indexes.sql'));

        $createPos = strpos($sql, 'CREATE TABLE IF NOT EXISTS migration_105_kpi_seed');
        $beginPos = strpos($sql, 'START TRANSACTION;');
        $commitPos = strpos($sql, 'COMMIT;');
        self::assertNotFalse($createPos);
        self::assertNotFalse($beginPos);
        self::assertNotFalse($commitPos);
        self::assertLessThan($beginPos, $createPos, 'the converge DDL must run before START TRANSACTION (implicit commit)');

        $insideTx = substr($sql, $beginPos, $commitPos - $beginPos);
        self::assertStringNotContainsString('CREATE TABLE', $insideTx);
        self::assertStringNotContainsString('DROP TABLE', $insideTx);
        self::assertStringNotContainsString('ALTER TABLE', $insideTx);
        self::assertStringContainsString('DELETE rp FROM role_permissions rp', $insideTx);
        self::assertStringContainsString('DELETE FROM migration_105_kpi_seed;', $insideTx);
    }

    public function testManifestApplies104And105InOrder(): void
    {
        $manifest = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . 'migrations.manifest'));
        $pos104 = strpos($manifest, "104_extend_kpi_for_action_plan.sql\n");
        $pos105 = strpos($manifest, "105_kpi_permissions_and_silo_bridge_indexes.sql\n");

        self::assertNotFalse($pos104);
        self::assertNotFalse($pos105);
        self::assertLessThan($pos105, $pos104);
    }
}
