-- Rollback for 106_create_strategic_linkage_tables.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- Drops only the two tables this migration created; organizations, plans and
-- strategic_nodes themselves are never dropped from another migration.

DROP TABLE IF EXISTS plan_strategic_links;
DROP TABLE IF EXISTS strategic_nodes;

-- Reconcile the runner ledger so a forward run re-applies 106 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''106_create_strategic_linkage_tables.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
