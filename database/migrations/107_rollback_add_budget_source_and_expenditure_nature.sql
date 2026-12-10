-- Rollback for 107_add_budget_source_and_expenditure_nature.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- The expenditure_nature backfill is deliberately NOT reverted: recomputing
-- which categories are 'capital' would depend on the repaired Thai names and
-- the 094 fiscal codes, which are data, not schema. Dropping the column
-- discards the derived values, which is the intended revert.

-- 1. budget_line_items columns (one atomic ALTER, guarded on budget_source).
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_line_items
        DROP COLUMN expenditure_nature,
        DROP COLUMN budget_source',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_line_items'
      AND COLUMN_NAME = 'budget_source');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. expense_types column (guarded on the column itself).
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE expense_types DROP COLUMN expenditure_nature',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_types'
      AND COLUMN_NAME = 'expenditure_nature');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. The table this migration created.
DROP TABLE IF EXISTS non_budgetary_fund_plans;

-- Reconcile the runner ledger so a forward run re-applies 107 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''107_add_budget_source_and_expenditure_nature.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
