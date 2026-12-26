-- Rollback for 132_capital_line_items.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- The chosen items of every year are lost; write them down first. The older column
-- cannot hold report_line rows, so they are deleted. No total changes: the rows only
-- repeat what the other scopes hold. Import the report again to get them back.

DROP TABLE IF EXISTS capital_line_items;

SET @has_scope = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope' AND COLUMN_TYPE LIKE '%report_line%'
);

SET @sql = IF(@has_scope > 0,
    'DELETE FROM budget_monthly_snapshots WHERE snapshot_scope = ''report_line''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_scope > 0,
    'ALTER TABLE budget_monthly_snapshots
        MODIFY COLUMN snapshot_scope
            ENUM(''org_total'',''activity_item'',''transfer_recipient'',''expense_type'')
            NOT NULL DEFAULT ''org_total''',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_name = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'line_name'
);
SET @sql = IF(@has_name > 0,
    'ALTER TABLE budget_monthly_snapshots DROP COLUMN line_group, DROP COLUMN line_name', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''132_capital_line_items.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
