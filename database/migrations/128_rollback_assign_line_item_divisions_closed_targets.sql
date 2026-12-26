-- Rollback for 128_assign_line_item_divisions_closed_targets.sql.
-- A row that was given another unit after 128 keeps it.
SET NAMES utf8mb4;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 128
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'department_id'
   AND log.row_id = target.id
   SET target.department_id = log.old_org_id
 WHERE target.department_id = log.new_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 128
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'division_id'
   AND log.row_id = target.id
   SET target.division_id = log.old_org_id
 WHERE target.division_id = log.new_org_id;

DELETE FROM organization_remap_log WHERE migration = 128;

-- Reconcile the runner ledger so a forward run re-applies 128 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''128_assign_line_item_divisions_closed_targets.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
