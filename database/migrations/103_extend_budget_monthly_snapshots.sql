-- ============================================================================
-- 103_extend_budget_monthly_snapshots.sql
-- Cumulative (YTD) snapshots need a second grain: the org totals from 069 and
-- the per-activity/expense-item rows the PDF breakdown requires.
--
-- Columns, foreign keys, indexes and the grain key are each guarded by
-- information_schema, so re-running is a no-op (095 / 102 pattern). MySQL 8
-- DDL is atomic per ALTER TABLE, so an ALTER whose sentinel column already
-- exists has already applied in full.
--
-- uq_bms_org_date cannot survive this change:
--   * it keys on (organization_id, fiscal_year, snapshot_date) and so cannot
--     separate one org_total row from the many activity_item rows that share
--     the same org, year and date; and
--   * a UNIQUE over the nullable dimension columns would not constrain them
--     in MySQL anyway (NULLs are distinct), so it would let duplicate
--     activity_item rows through.
-- uq_bms_grain replaces it with one deterministic string per snapshot row.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Columns (one atomic ALTER, guarded on the snapshot_scope sentinel).
--    grain_key carries no DEFAULT: with a DEFAULT '' the first insert that
--    omits it absorbs the '' key and every later one collides on 1062 (the
--    Python ETL writes that exact column list). NOT NULL without a default
--    fails loudly (1364) instead. It is backfilled in step 3 and added to the
--    table as nullable-then-not-null below so the ALTER never needs a default.
SET @has_cols = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'snapshot_scope'
);
SET @ddl = IF(@has_cols = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD COLUMN snapshot_scope ENUM(''org_total'',''activity_item'') NOT NULL DEFAULT ''org_total'' AFTER fiscal_year,
        ADD COLUMN fiscal_month TINYINT NULL AFTER snapshot_date,
        ADD COLUMN plan_id INT NULL,
        ADD COLUMN project_id INT NULL,
        ADD COLUMN activity_id INT NULL,
        ADD COLUMN expense_type_id INT NULL,
        ADD COLUMN expense_item_id INT NULL,
        ADD COLUMN import_batch_id VARCHAR(64) NULL,
        ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        ADD COLUMN grain_key VARCHAR(191) NULL,
        ADD KEY idx_bms_scope_fy_org_date (fiscal_year, snapshot_scope, organization_id, snapshot_date),
        ADD KEY idx_bms_scope_fy_act_date (fiscal_year, snapshot_scope, activity_id, snapshot_date)',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Foreign keys, one guarded ALTER each (a dropped dimension row clears the
--    column instead of cascading the snapshot away).
SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_plan' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_plan FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_project' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_activity' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_activity FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_expense_type' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_expense_type FOREIGN KEY (expense_type_id) REFERENCES expense_types (id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_expense_item' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_expense_item FOREIGN KEY (expense_item_id) REFERENCES expense_items (id) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Backfill the grain key for every existing row (NULL marks them, since the
--    column was added nullable with no default). Missing dimensions collapse
--    to -1 so one grain key never equals another.
UPDATE budget_monthly_snapshots
SET grain_key = CONCAT_WS('|',
        fiscal_year, snapshot_scope, COALESCE(organization_id, -1), snapshot_date,
        COALESCE(allocation_id, -1), COALESCE(plan_id, -1), COALESCE(project_id, -1),
        COALESCE(activity_id, -1), COALESCE(expense_type_id, -1), COALESCE(expense_item_id, -1))
WHERE grain_key IS NULL;

-- 3b. Enforce NOT NULL once every row has a key. Guarded on IS_NULLABLE so a
--     re-run is a no-op. This runs after the backfill, so no default is needed
--     on the populated column.
SET @grain_nullable = (
    SELECT IS_NULLABLE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'grain_key'
);
SET @ddl = IF(@grain_nullable = 'YES',
    'ALTER TABLE budget_monthly_snapshots MODIFY grain_key VARCHAR(191) NOT NULL',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Unique grain key (guarded on STATISTICS so a re-run is a no-op).
SET @has_uq = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'uq_bms_grain'
);
SET @ddl = IF(@has_uq = 0,
    'ALTER TABLE budget_monthly_snapshots ADD UNIQUE KEY uq_bms_grain (grain_key)',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Drop the legacy unique key; see the header for why it cannot coexist.
SET @has_org_date = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'uq_bms_org_date'
);
SET @ddl = IF(@has_org_date > 0,
    'ALTER TABLE budget_monthly_snapshots DROP INDEX uq_bms_org_date',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
