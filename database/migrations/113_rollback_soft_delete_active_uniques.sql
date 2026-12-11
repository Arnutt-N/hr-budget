-- Rollback for 113: restore the plain UNIQUE keys and drop the generated
-- active-only columns. position_versions keeps its FK-backed UNIQUE
-- (never dropped by 113), so its rollback only drops the active column.
-- WARNING: if duplicate live+soft-deleted business keys exist, re-adding
-- a plain UNIQUE fails with ERROR 1062 — that is the correct refusal;
-- resolve duplicates before rolling back.

SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'active_pay_no'),
    'ALTER TABLE positions DROP INDEX uk_positions_active_pay_no, DROP COLUMN active_pay_no, ADD UNIQUE KEY uk_positions_pay_no (pay_no)', 'DO 0'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'position_versions' AND COLUMN_NAME = 'active_key'),
    'ALTER TABLE position_versions DROP INDEX uk_position_versions_active, DROP COLUMN active_key', 'DO 0'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_definitions' AND COLUMN_NAME = 'active_key'),
    'ALTER TABLE kpi_definitions DROP INDEX uk_kpi_definitions_active, DROP COLUMN active_key, ADD UNIQUE KEY uk_source_code_year (kpi_source_id, code, fiscal_year)', 'DO 0'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_raise_progress' AND COLUMN_NAME = 'active_key'),
    'ALTER TABLE salary_raise_progress DROP INDEX uk_salary_raise_progress_active, DROP COLUMN active_key', 'DO 0'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_raise_rounds' AND COLUMN_NAME = 'active_key'),
    'ALTER TABLE salary_raise_rounds DROP INDEX uk_salary_raise_rounds_active, DROP COLUMN active_key', 'DO 0'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = @fk_saved_113;

-- Reconcile the runner ledger so a forward run re-applies 113 after rollback.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''113_soft_delete_active_uniques.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
