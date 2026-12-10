-- 112: drop the broken 051 KPI triggers/functions (C2) and add the
-- audit performance indexes (P-index table). PHP KpiService computes
-- achievement_rate/variance/status authoritatively, so the triggers are
-- redundant even where they exist; where the snapshot imported without
-- routines they call missing functions and every kpi_actuals insert
-- fails with ERROR 1305. Each statement is gated: re-runs are no-ops.

-- §1 functions/triggers may be absent on snapshot-imported databases.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DROP TRIGGER trg_kpi_actuals_before_insert', 'DO 0')
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_kpi_actuals_before_insert');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'DROP TRIGGER trg_kpi_actuals_before_update', 'DO 0')
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_kpi_actuals_before_update');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'DROP FUNCTION calculate_achievement_rate', 'DO 0')
    FROM information_schema.ROUTINES
    WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'calculate_achievement_rate'
      AND ROUTINE_TYPE = 'FUNCTION');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'DROP FUNCTION determine_kpi_status', 'DO 0')
    FROM information_schema.ROUTINES
    WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'determine_kpi_status'
      AND ROUTINE_TYPE = 'FUNCTION');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- §2 performance indexes (gated adds; rollback drops them).

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE disbursement_sessions ADD KEY idx_ds_fy_month_org (fiscal_year, record_month, organization_id)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'disbursement_sessions'
      AND INDEX_NAME = 'idx_ds_fy_month_org');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE multi_year_commitments ADD KEY idx_myc_fy_deleted_org (fiscal_year, deleted_at, organization_id)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'multi_year_commitments'
      AND INDEX_NAME = 'idx_myc_fy_deleted_org');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE kpi_actuals ADD KEY idx_kpi_actuals_target_date_id (kpi_target_id, recorded_date, id)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_actuals'
      AND INDEX_NAME = 'idx_kpi_actuals_target_date_id');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE files ADD KEY idx_files_path (file_path(191))',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files'
      AND INDEX_NAME = 'idx_files_path');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notifications ADD KEY idx_notifications_user_created (user_id, created_at)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'
      AND INDEX_NAME = 'idx_notifications_user_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE budget_monthly_snapshots ADD KEY idx_bms_scope_fy (snapshot_scope, fiscal_year)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'idx_bms_scope_fy');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE user_access_grants ADD KEY idx_grant_user_active_role (user_id, is_active, role_id)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_access_grants'
      AND INDEX_NAME = 'idx_grant_user_active_role');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
