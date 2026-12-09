-- Rollback for 110_create_budget_quarterly_plans.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- Drops only the table this migration created; organizations, plans,
-- projects, activities and expense_types are never dropped here.

DROP TABLE IF EXISTS budget_quarterly_plans;

-- Reconcile the runner ledger so a forward run re-applies 110 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''110_create_budget_quarterly_plans.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
