-- Rollback for 103_extend_budget_monthly_snapshots.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- uq_bms_org_date is NOT re-added: once activity_item rows exist, the old
-- unique key would reject them and the restore itself would fail.

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP INDEX uq_bms_grain',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'uq_bms_grain');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP INDEX idx_bms_scope_fy_org_date',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'idx_bms_scope_fy_org_date');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP INDEX idx_bms_scope_fy_act_date',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'idx_bms_scope_fy_act_date');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Foreign keys first: their supporting columns cannot drop while they exist.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_plan',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_plan' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_project',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_project' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_activity',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_activity' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_expense_type',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_expense_type' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_expense_item',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_expense_item' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Columns in one atomic ALTER, guarded on the snapshot_scope sentinel.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots
        DROP COLUMN snapshot_scope,
        DROP COLUMN fiscal_month,
        DROP COLUMN plan_id,
        DROP COLUMN project_id,
        DROP COLUMN activity_id,
        DROP COLUMN expense_type_id,
        DROP COLUMN expense_item_id,
        DROP COLUMN import_batch_id,
        DROP COLUMN updated_at,
        DROP COLUMN grain_key',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 103 after a rollback.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''103_extend_budget_monthly_snapshots.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
