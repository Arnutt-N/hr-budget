-- ============================================================================
-- 094_rollback_fiscal_code_to_expense_types.sql
-- Rollback for 094_add_fiscal_code_to_expense_types.sql (PR1).
--
-- Reverses, in order:
--   1. Keep rows; INSERT IGNORE in 094 means a row may predate the migration
--   2. NULL-out fiscal_code on the mapped rows
--   3. DROP the unique key uk_expense_types_fiscal_code
--   4. DROP COLUMN fiscal_code
--
-- Idempotent: the column-existence flag from information_schema gates every
-- statement that touches fiscal_code. Once the first run drops the column, a
-- second run executes only no-op DO 0 statements instead of hitting error 1054.
-- The schema_migrations DELETE at the end runs unconditionally (it does not
-- reference fiscal_code).
-- ============================================================================

SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

SET @has_col = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expense_types'
      AND COLUMN_NAME = 'fiscal_code'
);

-- 1. Do not delete rows. 094 used INSERT IGNORE, so a row with the same code
-- may have existed before the migration; deleting by fiscal_code could remove
-- master data that 094 never created. Clearing the code plus dropping the
-- column restores the schema without destroying rows.

-- 2. Clear fiscal_code on the 3 existing rows the migration set (back to NULL).
SET @sql = IF(@has_col > 0,
    'UPDATE expense_types SET fiscal_code = NULL WHERE code = ''ET-dda6'' AND fiscal_code = ''010''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_col > 0,
    'UPDATE expense_types SET fiscal_code = NULL WHERE code = ''ET-57d1'' AND fiscal_code = ''020''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_col > 0,
    'UPDATE expense_types SET fiscal_code = NULL WHERE code = ''ET-8d6b'' AND fiscal_code = ''041''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3+4. Drop the unique key and the column, guarded so a re-run is a no-op.
SET @sql = IF(@has_col > 0,
    'ALTER TABLE expense_types DROP INDEX uk_expense_types_fiscal_code, DROP COLUMN fiscal_code',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Keep the ledger consistent with the rolled-back schema.
DELETE FROM schema_migrations WHERE filename = '094_add_fiscal_code_to_expense_types.sql';