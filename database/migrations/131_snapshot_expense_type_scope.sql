-- ============================================================================
-- 131_snapshot_expense_type_scope.sql
-- The monthly report splits the budget of every unit by expense type (งบบุคลากร,
-- งบดำเนินงาน, งบเงินอุดหนุน, งบรายจ่ายอื่น, งบลงทุน). Scope expense_type holds that
-- split: one row per budget owner, report date and expense_type_id.
--
-- The rows repeat money that org_total and transfer_recipient already hold (what the
-- owner moved to other units included), so no total may add this scope to those two.
-- Existing rows do not change.
--
-- Guarded by information_schema (103 pattern), so re-running is a no-op.
-- ============================================================================

SET NAMES utf8mb4;

SET @has_scope = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope'
      AND COLUMN_TYPE LIKE '%expense_type%'
);
SET @ddl = IF(@has_scope = 0,
    'ALTER TABLE budget_monthly_snapshots
        MODIFY COLUMN snapshot_scope
            ENUM(''org_total'',''activity_item'',''transfer_recipient'',''expense_type'')
            NOT NULL DEFAULT ''org_total''',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
