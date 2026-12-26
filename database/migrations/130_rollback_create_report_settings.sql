-- Rollback for 130_create_report_settings.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).

DROP TABLE IF EXISTS report_settings;

-- Reconcile the runner ledger so a forward run re-applies 130 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''130_create_report_settings.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
