-- Rollback for 129_snapshot_act_returned_and_recipients.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- The older columns cannot hold transfer_recipient rows, so those rows are deleted
-- and the owners show only what they hold themselves; import the report again to get
-- them back. act_returned goes back into transfer, so net budgets stay the same.

SET @has_cols = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'act_returned'
);

SET @sql = IF(@has_cols > 0,
    'DELETE FROM budget_monthly_snapshots WHERE snapshot_scope = ''transfer_recipient''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_cols > 0,
    'UPDATE budget_monthly_snapshots
        SET transfer = COALESCE(transfer, 0) + act_returned WHERE act_returned <> 0', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP FOREIGN KEY fk_bms_holder',
    'DO 0') FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_holder' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_cols > 0,
    'ALTER TABLE budget_monthly_snapshots
        DROP INDEX idx_bms_holder,
        DROP COLUMN transfer_channel,
        DROP COLUMN holder_organization_id,
        DROP COLUMN act_returned,
        MODIFY COLUMN snapshot_scope ENUM(''org_total'',''activity_item'') NOT NULL DEFAULT ''org_total''',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 129 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''129_snapshot_act_returned_and_recipients.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
