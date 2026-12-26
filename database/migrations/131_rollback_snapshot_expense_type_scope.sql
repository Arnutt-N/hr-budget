-- Rollback for 131_snapshot_expense_type_scope.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- The older column cannot hold expense_type rows, so they are deleted. No total
-- changes: the rows only repeat what org_total and transfer_recipient hold. Import
-- the report again to get them back.

SET @has_scope = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope' AND COLUMN_TYPE LIKE '%expense_type%'
);

SET @sql = IF(@has_scope > 0,
    'DELETE FROM budget_monthly_snapshots WHERE snapshot_scope = ''expense_type''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_scope > 0,
    'ALTER TABLE budget_monthly_snapshots
        MODIFY COLUMN snapshot_scope ENUM(''org_total'',''activity_item'',''transfer_recipient'')
            NOT NULL DEFAULT ''org_total''',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''131_snapshot_expense_type_scope.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
