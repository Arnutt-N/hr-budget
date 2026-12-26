-- ============================================================================
-- 129_snapshot_act_returned_and_recipients.sql
-- Two things the monthly report shows and the snapshots could not hold:
--
--   * act_returned: "พรบ.โอนกลับงบประมาณ", money that leaves the agency. It was
--     added into transfer, which made internal transfers look unbalanced.
--     Net budget = allocated_received + act_returned + transfer.
--   * scope transfer_recipient: money a unit (holder_organization_id) moved to a
--     provincial office (organization_id) and what the office spent of it.
--     organization_id is NULL when the report names no office.
--
-- Existing rows keep their values: act_returned starts at 0 and their transfer
-- still holds both, so every total stays the same until a report is re-imported.
--
-- The grain key of a transfer_recipient row ends with '|holder|channel'; the keys
-- of the two older scopes do not change.
--
-- Guarded by information_schema (103 pattern), so re-running is a no-op.
-- ============================================================================

SET NAMES utf8mb4;

SET @has_cols = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_monthly_snapshots'
      AND COLUMN_NAME = 'act_returned'
);
SET @ddl = IF(@has_cols = 0,
    'ALTER TABLE budget_monthly_snapshots
        MODIFY COLUMN snapshot_scope ENUM(''org_total'',''activity_item'',''transfer_recipient'')
            NOT NULL DEFAULT ''org_total'',
        ADD COLUMN act_returned DECIMAL(15,2) NOT NULL DEFAULT 0.00
            COMMENT ''พ.ร.บ. โอนกลับงบประมาณ'' AFTER allocated_received,
        ADD COLUMN holder_organization_id INT NULL
            COMMENT ''หน่วยเจ้าของงบ (เฉพาะแถวผู้รับโอน)'' AFTER organization_id,
        ADD COLUMN transfer_channel ENUM(''allocate'',''on_behalf'') NULL
            COMMENT ''โอนจัดสรร / โอนเบิกแทน'' AFTER holder_organization_id,
        ADD KEY idx_bms_holder (holder_organization_id, fiscal_year, snapshot_date)',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- RESTRICT: without its holder the money of the row would vanish from every total.
SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND CONSTRAINT_NAME = 'fk_bms_holder' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl = IF(@fk = 0,
    'ALTER TABLE budget_monthly_snapshots
        ADD CONSTRAINT fk_bms_holder FOREIGN KEY (holder_organization_id)
            REFERENCES organizations (id) ON DELETE RESTRICT',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
