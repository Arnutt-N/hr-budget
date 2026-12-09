-- ============================================================================
-- 107_add_budget_source_and_expenditure_nature.sql
-- ขาว-แดง §6.1 / §8:
--   * expense_types gains the recurring/capital nature (รายจ่ายประจำ vs
--     รายจ่ายลงทุน) so every row carries at least the category default;
--   * budget_line_items gains the budget source (งบประมาณ vs นอกงบประมาณ)
--     and an optional per-row nature that overrides the category (some
--     เงินอุดหนุน rows are capital);
--   * non_budgetary_fund_plans stores the outside-budget status report
--     (opening balance, revenue, expenditure, closing balance, co-funding).
--
-- Idempotent (104 / 095 pattern): every ALTER is guarded by
-- information_schema and the backfill UPDATE only touches rows that are not
-- already 'capital', so a re-run changes nothing.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. expense_types.expenditure_nature (guarded on the column itself).
SET @has_col = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expense_types'
      AND COLUMN_NAME = 'expenditure_nature'
);
SET @ddl = IF(@has_col = 0,
    'ALTER TABLE expense_types
        ADD COLUMN expenditure_nature ENUM(''recurring'',''capital'') NOT NULL DEFAULT ''recurring'' AFTER fiscal_code',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Backfill the capital categories. 031 ครุภัณฑ์และค่าจ้างบริการ and
--    032 ค่าก่อสร้างและปรับปรุงอาคาร are capital by fiscal code; ET-914f
--    งบลงทุน carries no fiscal code (094) but its repaired name matches
--    '%ลงทุน%'. The WHERE keeps the statement a no-op on a re-run.
UPDATE expense_types
SET expenditure_nature = 'capital'
WHERE (fiscal_code IN ('031', '032') OR name_th LIKE '%ลงทุน%')
  AND expenditure_nature <> 'capital';

-- 3. budget_line_items: both columns in one atomic ALTER, guarded on the
--    budget_source sentinel.
SET @has_col = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_line_items'
      AND COLUMN_NAME = 'budget_source'
);
SET @ddl = IF(@has_col = 0,
    'ALTER TABLE budget_line_items
        ADD COLUMN budget_source ENUM(''budgetary'',''non_budgetary'') NOT NULL DEFAULT ''budgetary'' AFTER expense_type_id,
        ADD COLUMN expenditure_nature ENUM(''recurring'',''capital'') NULL AFTER budget_source',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Outside-budget fund status report per base/target year, organization,
--    fund and metric category.
CREATE TABLE IF NOT EXISTS non_budgetary_fund_plans (
    id INT NOT NULL AUTO_INCREMENT,
    base_fiscal_year INT NOT NULL,
    target_fiscal_year INT NOT NULL,
    organization_id INT NOT NULL,
    fund_name VARCHAR(255) NOT NULL,
    metric_category ENUM('opening_balance', 'revenue', 'expenditure', 'closing_balance', 'co_funding') NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nbfp_grain (base_fiscal_year, target_fiscal_year, organization_id, fund_name, metric_category),
    KEY idx_nbfp_org (organization_id, base_fiscal_year),
    CONSTRAINT fk_nbfp_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='แผนและสถานะเงินนอกงบประมาณรายกองทุน';
