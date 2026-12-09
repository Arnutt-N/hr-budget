-- ============================================================================
-- 108_create_mtef_projections.sql
-- Medium-term expenditure framework (MTEF) grid from the ขาว-แดง §5 and
-- §7.x.1 documents: for one base fiscal year (the document year) each target
-- fiscal year carries an actual-prior, approved-act or forward-estimate row.
--
-- grain_key is the dedupe guard, exactly the 103 pattern:
--   * added nullable with no DEFAULT, because a DEFAULT '' would absorb the
--     first insert that omits the column and collide every later one (1062);
--   * backfilled with CONCAT_WS('|', ...), missing dimensions collapsing to -1;
--   * then MODIFY ... NOT NULL and UNIQUE, both guarded.
-- MtefRepository::grainKey() is the PHP mirror and the single source of truth
-- for writes and tests.
--
-- Idempotent (104 / 103 pattern): CREATE TABLE IF NOT EXISTS plus
-- information_schema guards on the grain MODIFY and the unique key.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mtef_projections (
    id INT NOT NULL AUTO_INCREMENT,
    base_fiscal_year INT NOT NULL,
    target_fiscal_year INT NOT NULL,
    organization_id INT NOT NULL,
    plan_id INT NULL,
    project_id INT NULL,
    expense_type_id INT NULL,
    budget_source ENUM('budgetary', 'non_budgetary') NOT NULL DEFAULT 'budgetary',
    projection_type ENUM('actual_prior', 'approved_act', 'forward_estimate') NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    grain_key VARCHAR(191) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mtef_base_org (base_fiscal_year, organization_id, target_fiscal_year),
    CONSTRAINT fk_mtef_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_mtef_plan FOREIGN KEY (plan_id)
        REFERENCES plans (id) ON DELETE SET NULL,
    CONSTRAINT fk_mtef_project FOREIGN KEY (project_id)
        REFERENCES projects (id) ON DELETE SET NULL,
    CONSTRAINT fk_mtef_expense_type FOREIGN KEY (expense_type_id)
        REFERENCES expense_types (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='ประมาณการรายจ่ายล่วงหน้าระยะปานกลาง (MTEF)';

-- Backfill the grain key for every existing row (NULL marks them, since the
-- column was added nullable with no default). Missing dimensions collapse to
-- -1 so one grain key never equals another.
UPDATE mtef_projections
SET grain_key = CONCAT_WS('|',
        base_fiscal_year, target_fiscal_year, organization_id,
        COALESCE(plan_id, -1), COALESCE(project_id, -1), COALESCE(expense_type_id, -1),
        budget_source, projection_type)
WHERE grain_key IS NULL;

-- Enforce NOT NULL once every row has a key. Guarded on IS_NULLABLE so a
-- re-run is a no-op.
SET @grain_nullable = (
    SELECT IS_NULLABLE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mtef_projections'
      AND COLUMN_NAME = 'grain_key'
);
SET @ddl = IF(@grain_nullable = 'YES',
    'ALTER TABLE mtef_projections MODIFY grain_key VARCHAR(191) NOT NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Unique grain key (guarded on STATISTICS so a re-run is a no-op).
SET @has_uq = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'mtef_projections'
      AND INDEX_NAME = 'uq_mtef_grain'
);
SET @ddl = IF(@has_uq = 0,
    'ALTER TABLE mtef_projections ADD UNIQUE KEY uq_mtef_grain (grain_key)',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
