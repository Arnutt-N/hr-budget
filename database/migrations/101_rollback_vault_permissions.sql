-- Run in a fail-fast mysql session with foreign_key_checks=1 and RBAC writes paused.
-- Review every vault_reader assignment first, including inactive assignments.
-- The role foreign key rejects deletion while any assignment remains.
--
-- Recovery contract: re-running this file is safe from any interrupted state.
-- The seed-bookkeeping table is recreated empty when missing, so the deletes
-- below become no-ops and the final ledger reconciliation always runs. The
-- schema_migrations delete comes last: the ledger never claims "not applied"
-- while the revert is still incomplete.
START TRANSACTION;

-- Converge: recreate the ownership table (empty) if an earlier run dropped it
-- after deleting some of the seeded rows. DDL matches 101_vault_permissions.sql.
CREATE TABLE IF NOT EXISTS migration_101_vault_seed (
    reader_role_id INT NOT NULL PRIMARY KEY,
    new_view_permission_id INT NULL,
    new_manage_permission_id INT NULL,
    admin_role_id INT NOT NULL,
    new_admin_view_permission_id INT NULL,
    new_admin_manage_permission_id INT NULL
) ENGINE=InnoDB;

DELETE r FROM roles r
JOIN migration_101_vault_seed seed ON seed.reader_role_id = r.id
WHERE r.code = 'vault_reader';

DELETE rp FROM role_permissions rp
JOIN migration_101_vault_seed seed ON seed.admin_role_id = rp.role_id
WHERE rp.permission_id IN (seed.new_admin_view_permission_id, seed.new_admin_manage_permission_id);

DELETE p FROM permissions p
JOIN migration_101_vault_seed seed
    ON p.id IN (seed.new_view_permission_id, seed.new_manage_permission_id)
LEFT JOIN role_permissions rp ON rp.permission_id = p.id
WHERE rp.permission_id IS NULL AND p.code IN ('vault.view', 'vault.manage');

DELETE FROM migration_101_vault_seed;
COMMIT;

DROP TABLE IF EXISTS migration_101_vault_seed;

-- Reconcile the runner ledger: without this the runner keeps skipping 101 and
-- a forward run can never restore the reverted permissions. Guarded because
-- CI applies 101 directly with no ledger table present.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''101_vault_permissions.sql''',
    'DO 0') FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
