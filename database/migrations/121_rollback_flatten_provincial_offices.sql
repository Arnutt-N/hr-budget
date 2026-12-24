-- Rollback for 121_flatten_provincial_offices.sql.
-- The region of each office comes from provinces.region. An abbreviation the
-- owner changed after 121 no longer equals divisions.short_name and is kept.
SET NAMES utf8mb4;

UPDATE organizations
   SET is_active = 1,
       org_type = 'division'
 WHERE code LIKE 'PROV-RGN-%';

UPDATE organizations office
  JOIN organizations ops ON ops.id = office.parent_id AND ops.code = 'MOJ-OPS'
  JOIN provinces p ON p.code = office.province_code
  JOIN organizations region_node ON region_node.code = CASE p.region
         WHEN 'north' THEN 'PROV-RGN-N'
         WHEN 'northeast' THEN 'PROV-RGN-NE'
         WHEN 'central' THEN 'PROV-RGN-C'
         WHEN 'east' THEN 'PROV-RGN-E'
         WHEN 'west' THEN 'PROV-RGN-W'
         WHEN 'south' THEN 'PROV-RGN-S'
       END
   SET office.parent_id = region_node.id,
       office.level = region_node.level + 1,
       office.sort_order = MOD(office.sort_order, 100)
 WHERE office.org_type = 'province';

UPDATE organizations branch
  JOIN organizations office ON office.id = branch.parent_id
   SET branch.level = office.level + 1
 WHERE branch.org_type = 'office'
   AND office.org_type = 'province';

UPDATE organizations o
  JOIN divisions d ON d.code = o.code
   SET o.abbreviation = NULL
 WHERE o.abbreviation = d.short_name;

-- Reconcile the runner ledger so a forward run re-applies 121 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''121_flatten_provincial_offices.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
