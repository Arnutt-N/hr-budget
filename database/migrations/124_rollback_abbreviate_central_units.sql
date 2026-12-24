-- Rollback for 124_abbreviate_central_units.sql.
-- Only a value that still equals what 124 writes is cleared. On the database
-- where the same values were typed by hand they are cleared too; running 124
-- again puts them back.
SET NAMES utf8mb4;

UPDATE organizations
   SET abbreviation = NULL
 WHERE abbreviation = CASE code
           WHEN 'OPS-STRAT' THEN 'ยผ.'
           WHEN 'OPS-VOC' THEN 'สมภพ.'
           WHEN 'OPS-SC' THEN 'ศบร.'
           WHEN 'OPS-INTL' THEN 'กต.'
           WHEN 'OPS-HRD' THEN 'พบ.'
           WHEN 'OPS-LAW' THEN 'กม.'
           WHEN 'OPS-CENTRAL' THEN 'กก.'
           WHEN 'OPS-MIN' THEN 'สร.'
           WHEN 'OPS-AUDIT' THEN 'ตน.'
           WHEN 'OPS-INSP' THEN 'สผต.'
           WHEN 'OPS-HR' THEN 'บค.'
           WHEN 'OPS-CONS' THEN 'กส.'
           WHEN 'OPS-ICT' THEN 'ศท.'
           WHEN 'OPS-FIN' THEN 'กค.'
           WHEN 'OPS-PSDG' THEN 'กพร.'
           WHEN 'OPS-INNO' THEN 'พธ.'
           WHEN 'OPS-REHAB' THEN 'พตส.'
       END;

-- Reconcile the runner ledger so a forward run re-applies 124 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''124_abbreviate_central_units.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
