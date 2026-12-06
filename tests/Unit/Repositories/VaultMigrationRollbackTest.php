<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;

/**
 * Static invariants for 101_vault_permissions.sql and its rollback pair.
 *
 * The permission matrix itself is enforced at CI time by
 * tests/ci/vault_permissions_check.sql (check constraint on a temporary
 * table, replayed after the tracked snapshot in both DB jobs), so these
 * tests pin the SQL text the CI check and the rollback depend on.
 */
final class VaultMigrationRollbackTest extends TestCase
{
    private const MIGRATIONS = __DIR__ . '/../../../database/migrations/';
    private const CI_CHECK = __DIR__ . '/../../ci/vault_permissions_check.sql';

    public function test101SeedsDedicatedFixedSystemReaderRole(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '101_vault_permissions.sql');

        $this->assertStringContainsString("'vault_reader', 'ผู้อ่านคลังเอกสารส่วนกลาง', 'Vault Reader', 1, 1, 12", $sql);
        $this->assertStringContainsString("SET @admin_role_id = (SELECT id FROM roles WHERE code = 'super_admin');", $sql);
    }

    public function test101DoesNotAutoAssignAnyUser(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '101_vault_permissions.sql');

        $this->assertStringNotContainsString('user_access_grants', $sql);
    }

    public function test101IsIdempotentViaSeedOwnershipTable(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '101_vault_permissions.sql');

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_101_vault_seed', $sql);
        $this->assertStringContainsString('WHERE NOT EXISTS (SELECT 1 FROM migration_101_vault_seed)', $sql);
        $this->assertStringContainsString('IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL)', $sql);
    }

    public function test101KeepsExistingAdminVaultGrants(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '101_vault_permissions.sql');

        // Admin grants are only inserted when missing (new_* = NULL when present).
        $this->assertStringContainsString('@new_admin_view_id = IF(EXISTS (', $sql);
        $this->assertStringContainsString('@new_admin_manage_id = IF(EXISTS (', $sql);
        $this->assertStringContainsString("WHERE @reader_role_id IS NOT NULL AND @new_admin_view_id IS NOT NULL", $sql);
    }

    public function testRollbackDoesNotDeleteAssignmentsOrPreExistingRows(): void
    {
        $sql = (string) file_get_contents(self::MIGRATIONS . '101_rollback_vault_permissions.sql');

        $this->assertStringNotContainsString('user_access_grants', $sql);
        // Only the seeded permission rows are removable, and only when unreferenced.
        $this->assertStringContainsString('LEFT JOIN role_permissions rp ON rp.permission_id = p.id', $sql);
        $this->assertStringContainsString('WHERE rp.permission_id IS NULL AND p.code IN (\'vault.view\', \'vault.manage\')', $sql);
    }

    public function testRollbackIsGatedAndRemovesSeedBookkeeping(): void
    {
        // Normalize line endings: git's autocrlf converts these SQL files to
        // CRLF on Windows checkouts, which must not change what the assert sees.
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '101_rollback_vault_permissions.sql'));

        $this->assertStringStartsWith("-- Run in a fail-fast mysql session", $sql);
        $this->assertStringContainsString('DELETE r FROM roles r' . "\n" . 'JOIN migration_101_vault_seed seed ON seed.reader_role_id = r.id', $sql);
        $this->assertStringContainsString('DELETE FROM migration_101_vault_seed;', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS migration_101_vault_seed;', $sql);
        // The role FK is ON DELETE RESTRICT, so an active grant blocks the role
        // delete and rolls the whole transaction back; the drop only runs after
        // the commit, keeping the bookkeeping row for a retry.
        $this->assertStringContainsString("The role foreign key rejects deletion while any assignment remains.", $sql);

        // H5: an interrupted run converges. The seed table is recreated empty
        // when missing, and the runner ledger entry is removed last so the
        // forward run can re-apply 101.
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS migration_101_vault_seed', $sql);
        $this->assertStringContainsString(
            "DELETE FROM schema_migrations WHERE filename = ''101_vault_permissions.sql''",
            $sql
        );
        $this->assertGreaterThan(
            strpos($sql, 'DROP TABLE IF EXISTS migration_101_vault_seed;'),
            strpos($sql, "DELETE FROM schema_migrations WHERE filename = ''101_vault_permissions.sql''"),
            'ledger reconciliation must come after the seed table drop'
        );
    }

    public function testRollbackKeepsDdlOutsideTheTransaction(): void
    {
        // MySQL DDL implicitly commits: a CREATE TABLE between BEGIN and the
        // first DELETE would end the transaction silently, leaving the deletes
        // running one statement at a time (A5). The converge DDL must run
        // before START TRANSACTION, and every DML statement in one transaction.
        $sql = str_replace("\r\n", "\n", (string) file_get_contents(self::MIGRATIONS . '101_rollback_vault_permissions.sql'));

        $createPos = strpos($sql, 'CREATE TABLE IF NOT EXISTS migration_101_vault_seed');
        $beginPos = strpos($sql, 'START TRANSACTION;');
        $commitPos = strpos($sql, 'COMMIT;');
        self::assertNotFalse($createPos);
        self::assertNotFalse($beginPos);
        self::assertNotFalse($commitPos);
        self::assertLessThan($beginPos, $createPos, 'the converge DDL must run before START TRANSACTION (implicit commit)');

        // No DDL between START TRANSACTION and COMMIT.
        $insideTx = substr($sql, $beginPos, $commitPos - $beginPos);
        self::assertStringNotContainsString('CREATE TABLE', $insideTx);
        self::assertStringNotContainsString('DROP TABLE', $insideTx);
        self::assertStringNotContainsString('ALTER TABLE', $insideTx);

        // All schema-changing DML (DELETE from roles/role_permissions/permissions)
        // runs inside the transaction.
        self::assertStringContainsString('DELETE r FROM roles r', $insideTx);
        self::assertStringContainsString('DELETE rp FROM role_permissions rp', $insideTx);
        self::assertStringContainsString('DELETE p FROM permissions p', $insideTx);
    }

    public function testCiMatrixCheckPinsReaderIsReadOnly(): void
    {
        $sql = (string) file_get_contents(self::CI_CHECK);

        $this->assertStringContainsString('code = \'vault_reader\' AND is_active = 1 AND is_system = 1', $sql);
        $this->assertStringContainsString("WHERE r.code = 'vault_reader' AND p.code = 'vault.manage'", $sql);
        $this->assertStringContainsString("HAVING COUNT(DISTINCT p.code) = 2", $sql);
        $this->assertStringContainsString("WHERE r.code = 'vault_reader');", $sql);
        // The matrix must not itself assign anything.
        $this->assertStringNotContainsString('INSERT INTO user_access_grants', $sql);
    }
}
