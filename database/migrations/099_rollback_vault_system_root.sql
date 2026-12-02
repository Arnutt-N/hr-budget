-- Reverse 099_vault_system_root.sql. The drop is gated so a re-run is a no-op.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE folders DROP INDEX uq_vault_system_root, DROP COLUMN system_root_key',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND index_name = 'uq_vault_system_root');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
