-- Rollback for 115_add_budget_request_revision_idempotency.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
-- WARNING: dropping the columns discards every stored revision, idempotency key
-- and content hash. The code that reads them (BudgetRequestRepository) must be
-- rolled back first, or POST and PUT /api/v1/requests fail again with ERROR 1054.

-- The UNIQUE index goes first. Dropping idempotency_key alone would shrink the
-- composite index to UNIQUE (created_by) and reject every second request by one user.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_requests DROP INDEX uq_budget_requests_creator_idem',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND INDEX_NAME = 'uq_budget_requests_creator_idem');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_requests DROP COLUMN content_hash',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'content_hash');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_requests DROP COLUMN idempotency_key',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'idempotency_key');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE budget_requests DROP COLUMN revision',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'revision');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Reconcile the runner ledger so a forward run re-applies 115 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''115_add_budget_request_revision_idempotency.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
