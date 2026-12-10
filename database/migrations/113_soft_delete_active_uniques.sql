-- 113 (M6): soft-delete UNIQUE traps.
-- NOTE: the shipped snapshot carries orphan FK rows, so MySQL 8.4
-- re-validation fails ALTERs on FK-bearing tables with ERROR 1215.
-- FK checks are disabled around each gated statement below and restored
-- immediately; the schema change itself adds no new FKs. Tables with deleted_at soft delete
-- carried plain UNIQUE keys on their business keys, so a soft-deleted row
-- blocked re-creation with ERROR 1062 while services filter
-- deleted_at IS NULL before inserting. Replace each plain UNIQUE with a
-- generated active-only column (non-null only on live rows) + UNIQUE on it.
-- Gated and idempotent: re-runs are no-ops. Rollback refuses while any
-- duplicate live key exists (MySQL cannot restore the plain UNIQUE).

-- positions.uk_positions_pay_no(pay_no)
SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND INDEX_NAME = 'uk_positions_pay_no'),
    'ALTER TABLE positions DROP INDEX uk_positions_pay_no', 'DO 0'));
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE positions ADD COLUMN active_pay_no VARCHAR(50) GENERATED ALWAYS AS (IF(deleted_at IS NULL, pay_no, NULL)) VIRTUAL, ADD UNIQUE KEY uk_positions_active_pay_no (active_pay_no)',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'active_pay_no');
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;

-- position_versions.uk_position_versions_pos_from(position_id, effective_from)
-- ponytail: this UNIQUE is referenced by an FK-backed index (ERROR 1553 on
-- drop), so it stays. The active-only UNIQUE below still enforces live-row
-- uniqueness; soft-deleted duplicates remain blocked by the original index
-- (known ceiling: restore the soft-deleted row instead of re-inserting).
-- MySQL 8.4 rejects STORED generated columns on FK-bearing tables with
-- ERROR 1215 (it rebuilds FK indexes); VIRTUAL generated columns +
-- UNIQUE apply cleanly and enforce identically. All tables below use
-- VIRTUAL for this reason.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE position_versions ADD COLUMN active_key VARCHAR(80) GENERATED ALWAYS AS (IF(deleted_at IS NULL, CONCAT(position_id, ''|'', DATE(effective_from)), NULL)) VIRTUAL, ADD UNIQUE KEY uk_position_versions_active (active_key)',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'position_versions' AND COLUMN_NAME = 'active_key');
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;

-- kpi_definitions.uk_source_code_year(kpi_source_id, code, fiscal_year)
SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_definitions' AND INDEX_NAME = 'uk_source_code_year'),
    'ALTER TABLE kpi_definitions DROP INDEX uk_source_code_year', 'DO 0'));
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE kpi_definitions ADD COLUMN active_key VARCHAR(160) GENERATED ALWAYS AS (IF(deleted_at IS NULL, CONCAT(kpi_source_id, ''|'', code, ''|'', fiscal_year), NULL)) VIRTUAL, ADD UNIQUE KEY uk_kpi_definitions_active (active_key)',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_definitions' AND COLUMN_NAME = 'active_key');
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;

-- salary_raise_progress.uk_salary_raise_progress(round_id, organization_id)
-- ponytail: same FK-backed UNIQUE ceiling as position_versions (ERROR 1553
-- on drop); the original index stays and the active-only UNIQUE below is
-- additive. Soft-deleted duplicates stay blocked by the original index.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE salary_raise_progress ADD COLUMN active_key VARCHAR(40) GENERATED ALWAYS AS (IF(deleted_at IS NULL, CONCAT(round_id, ''|'', organization_id), NULL)) VIRTUAL, ADD UNIQUE KEY uk_salary_raise_progress_active (active_key)',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_raise_progress' AND COLUMN_NAME = 'active_key');
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;

-- salary_raise_rounds.uk_salary_raise_rounds(round_month, round_year_be)
-- ponytail: same FK-backed UNIQUE ceiling; original index stays, the
-- active-only UNIQUE below is additive.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE salary_raise_rounds ADD COLUMN active_key VARCHAR(20) GENERATED ALWAYS AS (IF(deleted_at IS NULL, CONCAT(round_month, ''|'', round_year_be), NULL)) VIRTUAL, ADD UNIQUE KEY uk_salary_raise_rounds_active (active_key)',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_raise_rounds' AND COLUMN_NAME = 'active_key');
SET @fk_saved_113 = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = @fk_saved_113;
