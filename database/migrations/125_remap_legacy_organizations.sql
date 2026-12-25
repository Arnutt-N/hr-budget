-- 125_remap_legacy_organizations.sql
-- Migration 068 closed four placeholder units but left budget data on them, so
-- the reports, which list active units only, hide those rows. Move them to the
-- active units (#237). Units are matched by code because ids differ between
-- databases. Section SC-ff2b holds only personnel rows, so it becomes งบบุคลากร.
--
-- budget_trackings and disbursement_sessions stay on the closed units on
-- purpose: their amounts do not match any FY 2569 or 2570 disbursement report,
-- and moving them would show test figures as real spending.
--
-- organization_remap_log keeps every old value, because the active units also
-- own rows that never moved. Re-running is a no-op.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS organization_remap_log (
    migration SMALLINT UNSIGNED NOT NULL,
    table_name VARCHAR(64) NOT NULL,
    column_name VARCHAR(64) NOT NULL,
    row_id INT NOT NULL,
    old_org_id INT NULL,
    new_org_id INT NOT NULL,
    logged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (migration, table_name, column_name, row_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO organization_remap_log (migration, table_name, column_name, row_id, old_org_id, new_org_id)
SELECT 125, refs.table_name, refs.column_name, refs.row_id, legacy.id, active.id
  FROM (
        SELECT 'budget_line_items' AS table_name, 'ministry_id' AS column_name, id AS row_id, ministry_id AS org_id FROM budget_line_items
        UNION ALL SELECT 'budget_line_items', 'department_id', id, department_id FROM budget_line_items
        UNION ALL SELECT 'budget_line_items', 'division_id', id, division_id FROM budget_line_items
        UNION ALL SELECT 'budget_line_items', 'section_id', id, section_id FROM budget_line_items
        UNION ALL SELECT 'budget_requests', 'org_id', id, org_id FROM budget_requests
        UNION ALL SELECT 'folders', 'organization_id', id, organization_id FROM folders
        UNION ALL SELECT 'source_of_truth_mappings', 'organization_id', id, organization_id FROM source_of_truth_mappings
       ) refs
  JOIN organizations legacy ON legacy.id = refs.org_id AND legacy.is_active = 0
  JOIN organizations active
    ON active.is_active = 1
   AND active.code = CASE legacy.code
           WHEN 'MN-2044' THEN 'MOJ'
           WHEN 'DP-0869' THEN 'MOJ-OPS'
           WHEN 'DV-5bc1' THEN 'OPS-HR'
           WHEN 'SC-ff2b' THEN 'OPS-HR-PERSONNEL'
       END
ON DUPLICATE KEY UPDATE old_org_id = VALUES(old_org_id), new_org_id = VALUES(new_org_id);

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'ministry_id'
   AND log.row_id = target.id
   SET target.ministry_id = log.new_org_id
 WHERE target.ministry_id = log.old_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'department_id'
   AND log.row_id = target.id
   SET target.department_id = log.new_org_id
 WHERE target.department_id = log.old_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'division_id'
   AND log.row_id = target.id
   SET target.division_id = log.new_org_id
 WHERE target.division_id = log.old_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'section_id'
   AND log.row_id = target.id
   SET target.section_id = log.new_org_id
 WHERE target.section_id = log.old_org_id;

UPDATE budget_requests target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'budget_requests'
   AND log.column_name = 'org_id'
   AND log.row_id = target.id
   SET target.org_id = log.new_org_id
 WHERE target.org_id = log.old_org_id;

UPDATE folders target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'folders'
   AND log.column_name = 'organization_id'
   AND log.row_id = target.id
   SET target.organization_id = log.new_org_id
 WHERE target.organization_id = log.old_org_id;

UPDATE source_of_truth_mappings target
  JOIN organization_remap_log log
    ON log.migration = 125
   AND log.table_name = 'source_of_truth_mappings'
   AND log.column_name = 'organization_id'
   AND log.row_id = target.id
   SET target.organization_id = log.new_org_id
 WHERE target.organization_id = log.old_org_id;
