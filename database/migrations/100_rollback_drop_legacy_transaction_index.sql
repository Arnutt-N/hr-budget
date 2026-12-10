SET @sql = (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_perf_transactions_type_created ON budget_transactions (transaction_type, created_at)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_transactions'
      AND index_name = 'idx_perf_transactions_type_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 100 after rollback.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''100_drop_legacy_transaction_index.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
