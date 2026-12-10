-- Rollback for 104_extend_kpi_for_action_plan.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- Drops only objects this migration created; kpi_targets / kpi_definitions
-- themselves (050) are never dropped. kpi_target_organizations rows are
-- derived from kpi_targets.organization_id, which the forward backfill
-- recreates, so dropping the table loses no source-of-truth data.

-- DATA NOTE (F10): rolling back drops the objects below; rows written
-- against the forward schema only (kpi_target_organizations /
-- migration_105_kpi_seed + the 105 grants) are NOT recoverable from
-- the forward files. Dump those tables first (mysqldump) if the
-- rollback must be lossless.

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE kpi_targets DROP INDEX idx_kpi_targets_plan_grain',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_targets'
      AND INDEX_NAME = 'idx_kpi_targets_plan_grain');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

DROP TABLE IF EXISTS kpi_target_organizations;

-- Columns in one atomic ALTER, guarded on the kpi_level sentinel.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE kpi_definitions
        DROP COLUMN service_goal_text,
        DROP COLUMN indicator_category,
        DROP COLUMN kpi_level',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_definitions'
      AND COLUMN_NAME = 'kpi_level');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 104 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''104_extend_kpi_for_action_plan.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
