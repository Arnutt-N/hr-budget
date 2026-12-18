-- Rollback for 119_fill_division_short_names.sql.
-- Clears only the two values this migration set. An owner-entered or edited
-- short_name is left untouched.
SET NAMES utf8mb4;

UPDATE divisions
   SET short_name = NULL
 WHERE code = 'OPS-PROV'
   AND short_name = 'ปสจ.';

UPDATE divisions
   SET short_name = NULL
 WHERE code = 'OPS-ACT'
   AND short_name = 'ศปท.';

-- Reconcile the runner ledger so a forward run re-applies 119 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''119_fill_division_short_names.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
