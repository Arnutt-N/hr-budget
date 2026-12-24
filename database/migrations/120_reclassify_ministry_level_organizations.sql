-- 120_reclassify_ministry_level_organizations.sql
-- หน่วยงาน menu lists only กระทรวง and กรม. สำนักงานรัฐมนตรี (OPS-MIN) and
-- เนติบัณฑิตยสภา/สภาทนายความ (MOJ-EXT-LAW) are department-level: move OPS-MIN
-- up under the ministry at level 1 and drop the duplicate divisions row that
-- migration 118 copied from organizations; MOJ-EXT-LAW only changes org_type.
SET NAMES utf8mb4;

UPDATE organizations o
  JOIN organizations ministry ON ministry.code = 'MOJ'
   SET o.org_type = 'department',
       o.parent_id = ministry.id,
       o.level = ministry.level + 1
 WHERE o.code = 'OPS-MIN';

UPDATE organizations
   SET org_type = 'department'
 WHERE code = 'MOJ-EXT-LAW';

DELETE FROM divisions WHERE code = 'OPS-MIN';
