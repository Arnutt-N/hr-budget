-- Rollback for 109_create_multi_year_commitments.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- Drops only the two tables this migration created; the child table first so
-- the parent drop never has to fight its FK.

DROP TABLE IF EXISTS multi_year_commitment_schedules;
DROP TABLE IF EXISTS multi_year_commitments;

-- Reconcile the runner ledger so a forward run re-applies 109 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''109_create_multi_year_commitments.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
