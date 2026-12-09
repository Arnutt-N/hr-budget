-- ============================================================================
-- 104_extend_kpi_for_action_plan.sql
-- Opens the dormant KPI tables (050/051) for the action-plan documents:
--   * kpi_definitions gains the goal level, the quantity/quality category and
--     the service-goal text (ขาว-แดง §5, แผนปฏิบัติการฯ หน้า 2-9);
--   * kpi_target_organizations links one target to several responsible
--     organizations (up to 15 กอง share one indicator) with a lead/co-owner
--     role and an optional per-org sub-target;
--   * kpi_targets gains the lookup index the new Plan-vs-Actual join grain
--     needs.
--
-- Idempotent (095 / 102 pattern): every ALTER/CREATE is guarded by
-- information_schema, the backfill is INSERT IGNORE against the unique key,
-- so re-running is a no-op. MySQL DDL is atomic per ALTER TABLE, so the
-- column ALTER's sentinel (kpi_level) proves the whole ALTER applied.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. kpi_definitions: level, category, service-goal text (one atomic ALTER).
SET @has_cols = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'kpi_definitions'
      AND COLUMN_NAME = 'kpi_level'
);
SET @ddl = IF(@has_cols = 0,
    'ALTER TABLE kpi_definitions
        ADD COLUMN kpi_level ENUM(''ministry_goal'',''agency_goal'',''output_project'',''activity'') NOT NULL DEFAULT ''activity'' AFTER name_en,
        ADD COLUMN indicator_category ENUM(''quantity'',''quality'') NOT NULL DEFAULT ''quantity'' AFTER kpi_level,
        ADD COLUMN service_goal_text VARCHAR(500) NULL AFTER indicator_category',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Multi-owner bridge. kpi_targets.organization_id stays for the legacy
--    single owner; this table is the source of truth for shared ownership.
CREATE TABLE IF NOT EXISTS kpi_target_organizations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kpi_target_id INT NOT NULL,
    organization_id INT NOT NULL,
    ownership_role ENUM('lead','co_owner') NOT NULL DEFAULT 'co_owner',
    sub_target_value DECIMAL(15,2) NULL,
    sub_target_note VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kto_target_org (kpi_target_id, organization_id),
    KEY idx_kto_org (organization_id, kpi_target_id),
    KEY idx_kto_role (kpi_target_id, ownership_role),
    CONSTRAINT fk_kto_target FOREIGN KEY (kpi_target_id) REFERENCES kpi_targets (id) ON DELETE CASCADE,
    CONSTRAINT fk_kto_organization FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='หน่วยงานผู้รับผิดชอบ KPI (หลายหน่วยงานต่อเป้าหมาย)';

-- 3. Backfill legacy single owners as the lead organization. The unique key
--    makes the INSERT IGNORE a no-op on a re-run.
INSERT IGNORE INTO kpi_target_organizations (kpi_target_id, organization_id, ownership_role)
SELECT id, organization_id, 'lead'
FROM kpi_targets
WHERE organization_id IS NOT NULL;

-- 4. Lookup index for the Plan-vs-Actual target grain (guarded on STATISTICS).
SET @has_idx = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'kpi_targets'
      AND INDEX_NAME = 'idx_kpi_targets_plan_grain'
);
SET @ddl = IF(@has_idx = 0,
    'ALTER TABLE kpi_targets
        ADD KEY idx_kpi_targets_plan_grain (fiscal_year, period_type, period_value, plan_id, project_id, activity_id)',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
