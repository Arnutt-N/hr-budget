-- 121_flatten_provincial_offices.sql
-- สำนักงานยุติธรรมจังหวัด rank with กอง/สำนัก and report to สป.ยธ. directly, so
-- the tree is กระทรวง -> กรม -> กอง/สำนัก -> at most two sub-unit levels:
--   1. the 76 provincial offices move from the PROV-RGN-* nodes to MOJ-OPS;
--   2. their branches (สาขา) follow one level below them;
--   3. the six region nodes are closed, not deleted. ภาค is a grouping of
--      provinces, and provinces.region already carries it for all 76;
--   4. the abbreviations kept in divisions.short_name move to organizations,
--      which is the only table the กอง/สำนัก menu reads from now on.
-- Every organizations.id stays the same, so budget rows and grants keep pointing
-- at the same unit. Re-running is a no-op.
SET NAMES utf8mb4;

-- sort_order = region * 100 + position, which lists the offices after the
-- central divisions (1..19) in the order they already had.
UPDATE organizations office
  JOIN organizations region_node ON region_node.id = office.parent_id
  JOIN organizations ops ON ops.code = 'MOJ-OPS'
   SET office.parent_id = ops.id,
       office.level = ops.level + 1,
       office.sort_order = region_node.sort_order * 100 + office.sort_order
 WHERE office.org_type = 'province'
   AND region_node.code LIKE 'PROV-RGN-%';

UPDATE organizations branch
  JOIN organizations office ON office.id = branch.parent_id
   SET branch.level = office.level + 1
 WHERE branch.org_type = 'office'
   AND office.org_type = 'province';

UPDATE organizations
   SET is_active = 0,
       org_type = 'section'
 WHERE code LIKE 'PROV-RGN-%';

UPDATE organizations o
  JOIN divisions d ON d.code = o.code
   SET o.abbreviation = d.short_name
 WHERE COALESCE(d.short_name, '') <> ''
   AND COALESCE(o.abbreviation, '') = '';
