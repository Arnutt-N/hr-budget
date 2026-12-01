-- Composite indexes for the hot read paths called out in the 2026-12-01 audit.
-- MySQL 8 has no CREATE INDEX IF NOT EXISTS, so each statement is gated by
-- information_schema.statistics and becomes DO 0 on a re-run.

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_trackings_fy_org_month ON budget_trackings (fiscal_year, organization_id, record_month)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_trackings'
      AND index_name = 'idx_perf_trackings_fy_org_month');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_transactions_type_created ON budget_transactions (transaction_type, created_at)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_transactions'
      AND index_name = 'idx_perf_transactions_type_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_requests_fy_org_status ON budget_requests (fiscal_year, org_id, request_status)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_requests'
      AND index_name = 'idx_perf_requests_fy_org_status');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_requests_fy_created_id ON budget_requests (fiscal_year, created_at, id)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_requests'
      AND index_name = 'idx_perf_requests_fy_created_id');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_line_items_fy_deleted_type ON budget_line_items (fiscal_year, deleted_at, expense_type_id)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_line_items'
      AND index_name = 'idx_perf_line_items_fy_deleted_type');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_line_items_fy_source_deleted ON budget_line_items (fiscal_year, source, deleted_at)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_line_items'
      AND index_name = 'idx_perf_line_items_fy_source_deleted');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_notifications_user_read_created ON notifications (user_id, is_read, created_at)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'notifications'
      AND index_name = 'idx_perf_notifications_user_read_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_folders_fy_parent ON folders (fiscal_year, parent_id)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND index_name = 'idx_perf_folders_fy_parent');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
