-- Rollback for 125_remap_legacy_organizations.sql.
-- Roll back 126 first. A row that was given another unit after 125 keeps it.
SET NAMES utf8mb4;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'ministry_id'
   AND log.row_id = target.id
   SET target.ministry_id = log.old_org_id
 WHERE target.ministry_id = log.new_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'department_id'
   AND log.row_id = target.id
   SET target.department_id = log.old_org_id
 WHERE target.department_id = log.new_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'division_id'
   AND log.row_id = target.id
   SET target.division_id = log.old_org_id
 WHERE target.division_id = log.new_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'section_id'
   AND log.row_id = target.id
   SET target.section_id = log.old_org_id
 WHERE target.section_id = log.new_org_id;

UPDATE budget_requests target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_requests'
   AND log.column_name = 'org_id'
   AND log.row_id = target.id
   SET target.org_id = log.old_org_id
 WHERE target.org_id = log.new_org_id;

UPDATE folders target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'folders'
   AND log.column_name = 'organization_id'
   AND log.row_id = target.id
   SET target.organization_id = log.old_org_id
 WHERE target.organization_id = log.new_org_id;

UPDATE source_of_truth_mappings target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'source_of_truth_mappings'
   AND log.column_name = 'organization_id'
   AND log.row_id = target.id
   SET target.organization_id = log.old_org_id
 WHERE target.organization_id = log.new_org_id;

-- The empty log table stays, so both rollbacks can be run again.
DELETE FROM organization_remap_log WHERE migration = 125;

-- Reconcile the runner ledger so a forward run re-applies 125 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''125_remap_legacy_organizations.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
