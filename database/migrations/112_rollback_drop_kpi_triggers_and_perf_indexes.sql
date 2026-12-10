-- Rollback for 112: drop the perf indexes only. The 051 triggers/functions
-- are intentionally NOT recreated: they are broken (ERROR 1305 on
-- snapshot imports, DECIMAL(5,2) overflow at >=1000% on upgraded DBs)
-- and PHP computes the derived columns authoritatively. Re-running 112
-- forward after this rollback restores the indexes.

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE disbursement_sessions DROP INDEX idx_ds_fy_month_org', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'disbursement_sessions'
      AND INDEX_NAME = 'idx_ds_fy_month_org');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE multi_year_commitments DROP INDEX idx_myc_fy_deleted_org', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'multi_year_commitments'
      AND INDEX_NAME = 'idx_myc_fy_deleted_org');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE kpi_actuals DROP INDEX idx_kpi_actuals_target_date_id', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_actuals'
      AND INDEX_NAME = 'idx_kpi_actuals_target_date_id');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE files DROP INDEX idx_files_path', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files'
      AND INDEX_NAME = 'idx_files_path');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE notifications DROP INDEX idx_notifications_user_created', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'
      AND INDEX_NAME = 'idx_notifications_user_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_monthly_snapshots DROP INDEX idx_bms_scope_fy', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_monthly_snapshots'
      AND INDEX_NAME = 'idx_bms_scope_fy');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE user_access_grants DROP INDEX idx_grant_user_active_role', 'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_access_grants'
      AND INDEX_NAME = 'idx_grant_user_active_role');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 112 after rollback.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''112_drop_kpi_triggers_and_perf_indexes.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
