-- Rollback for 114_create_budget_snapshot_batches.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- Drops only the manifest table this migration created; snapshot rows in
-- budget_monthly_snapshots are never touched here.

DROP TABLE IF EXISTS budget_snapshot_batches;

-- Reconcile the runner ledger so a forward run re-applies 114 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''114_create_budget_snapshot_batches.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
