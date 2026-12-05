-- The dashboard now reads budget_trackings, so this index has no live API caller.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DROP INDEX idx_perf_transactions_type_created ON budget_transactions',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'budget_transactions'
      AND index_name = 'idx_perf_transactions_type_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
