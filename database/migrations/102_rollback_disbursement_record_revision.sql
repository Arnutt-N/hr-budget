-- Rollback for 102_add_disbursement_record_revision.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE disbursement_records DROP COLUMN revision',
    'DO 0') FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'disbursement_records'
      AND column_name = 'revision');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 102 after a rollback
-- (the ledger row is what makes the runner skip a migration).
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''102_add_disbursement_record_revision.sql''',
    'DO 0') FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
