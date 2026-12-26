-- ============================================================================
-- 132_capital_line_items.sql
-- Which spending is capital (รายจ่ายลงทุน) is decided item by item in the plan book of
-- each year, not by expense type: some items of งบดำเนินงาน are capital spending.
--
--   * scope report_line holds the named rows of a monthly report (line_name, and
--     line_group for the group it is printed under). A row with expense_type_id is a
--     budget item; a row without it is an integrated plan (แผนงานบูรณาการ). The rows
--     repeat money of the other scopes and overlap each other, so nothing adds them up.
--   * capital_line_items holds the items an admin counts as capital for a fiscal year.
--
-- The names are compared without spaces, in PHP. Existing rows do not change.
--
-- Guarded by information_schema (103 pattern), so re-running is a no-op.
-- ============================================================================

SET NAMES utf8mb4;

SET @has_scope = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope'
      AND COLUMN_TYPE LIKE '%report_line%'
);
SET @ddl = IF(@has_scope = 0,
    'ALTER TABLE budget_monthly_snapshots
        MODIFY COLUMN snapshot_scope
            ENUM(''org_total'',''activity_item'',''transfer_recipient'',''expense_type'',''report_line'')
            NOT NULL DEFAULT ''org_total''',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_name = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'line_name'
);
SET @ddl = IF(@has_name = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD COLUMN line_name VARCHAR(255) NULL COMMENT ''ชื่อรายการหรือแผนงานตามรายงาน (เฉพาะ report_line)''
            AFTER expense_item_id,
        ADD COLUMN line_group VARCHAR(255) NULL COMMENT ''หมวดที่รายการนั้นอยู่ (เฉพาะ report_line)''
            AFTER line_name',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS capital_line_items (
    id INT NOT NULL AUTO_INCREMENT,
    fiscal_year INT NOT NULL,
    organization_id INT NOT NULL COMMENT 'หน่วยเจ้าของงบ',
    expense_type_id INT NOT NULL,
    line_name VARCHAR(255) NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cli_year (fiscal_year),
    KEY fk_cli_organization (organization_id),
    KEY fk_cli_expense_type (expense_type_id),
    CONSTRAINT fk_cli_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_cli_expense_type FOREIGN KEY (expense_type_id)
        REFERENCES expense_types (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='รายการที่แผนของปีนับเป็นรายจ่ายลงทุน';
