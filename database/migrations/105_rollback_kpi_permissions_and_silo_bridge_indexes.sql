-- Rollback for 105_kpi_permissions_and_silo_bridge_indexes.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- Recovery contract (101 pattern): re-running this file is safe from any
-- interrupted state. The ownership table is recreated empty when missing by a
-- statement that runs BEFORE the transaction (MySQL DDL implicitly commits, so
-- a CREATE inside START TRANSACTION would silently end it). Every DML
-- statement runs in the single transaction below. The index drop, the ledger
-- table drop and the schema_migrations delete come after the commit, so the
-- ledger never claims "not applied" while the revert is still incomplete.

-- DATA NOTE (F10): rolling back drops the objects below; rows written
-- against the forward schema only (kpi_target_organizations /
-- migration_105_kpi_seed + the 105 grants) are NOT recoverable from
-- the forward files. Dump those tables first (mysqldump) if the
-- rollback must be lossless.

-- Converge: recreate the ownership table (empty) if an earlier run dropped it.
CREATE TABLE IF NOT EXISTS migration_105_kpi_seed (
    permission_id INT NOT NULL,
    role_id INT NOT NULL,
    PRIMARY KEY (permission_id, role_id)
) ENGINE=InnoDB;

START TRANSACTION;

-- Remove only the grants this migration inserted.
DELETE rp FROM role_permissions rp
JOIN migration_105_kpi_seed seed
  ON seed.role_id = rp.role_id AND seed.permission_id = rp.permission_id;

-- Then remove a KPI permission only when it is ledgered and now unreferenced
-- (a pre-existing permission that still has other grants survives).
DELETE p FROM permissions p
JOIN migration_105_kpi_seed seed ON seed.permission_id = p.id
LEFT JOIN role_permissions rp ON rp.permission_id = p.id
WHERE rp.permission_id IS NULL
  AND p.code IN ('kpi.view', 'kpi.manage', 'kpi.record_actual');

DELETE FROM migration_105_kpi_seed;
COMMIT;

DROP TABLE IF EXISTS migration_105_kpi_seed;

-- Index drop after COMMIT: DDL implicitly commits, so it must never sit
-- before START TRANSACTION (M8).
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_line_items DROP INDEX idx_bli_plan_vs_actual',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_line_items'
      AND INDEX_NAME = 'idx_bli_plan_vs_actual');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 105 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''105_kpi_permissions_and_silo_bridge_indexes.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
