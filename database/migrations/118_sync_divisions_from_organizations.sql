-- 118_sync_divisions_from_organizations.sql
-- Remove department-level 16002 from divisions and seed the 19 active level-2
-- divisions from organizations (MOJ-OPS) with deterministic sort_order 1..19.
SET NAMES utf8mb4;

DELETE FROM divisions WHERE code = '16002';

INSERT INTO divisions (code, name_th, type, is_active, sort_order) VALUES
  ('OPS-STRAT', 'กองยุทธศาสตร์และแผนงาน', 'central', 1, 1),
  ('OPS-PROV', 'กองประสานราชการยุติธรรมจังหวัด', 'central', 1, 2),
  ('OPS-VOC', 'สำนักงานส่งเสริมสัมมาชีพและผลิตภัณฑ์เพื่อการพัฒนาพฤตินิสัย', 'central', 1, 3),
  ('OPS-SC', 'ศูนย์บริการร่วม กระทรวงยุติธรรม', 'central', 1, 4),
  ('OPS-INTL', 'กองการต่างประเทศ', 'central', 1, 5),
  ('OPS-HRD', 'สถาบันพัฒนาบุคลากรกระทรวงยุติธรรม', 'central', 1, 6),
  ('OPS-LAW', 'กองกฎหมาย', 'central', 1, 7),
  ('OPS-CENTRAL', 'กองกลาง', 'central', 1, 8),
  ('OPS-MIN', 'สำนักงานรัฐมนตรี', 'central', 1, 9),
  ('OPS-AUDIT', 'กลุ่มตรวจสอบภายใน', 'central', 1, 10),
  ('OPS-INSP', 'สำนักผู้ตรวจราชการกระทรวงยุติธรรม', 'central', 1, 11),
  ('OPS-HR', 'กองบริหารทรัพยากรบุคคล', 'central', 1, 12),
  ('OPS-CONS', 'กองออกแบบและก่อสร้าง', 'central', 1, 13),
  ('OPS-ICT', 'ศูนย์เทคโนโลยีสารสนเทศและการสื่อสาร', 'central', 1, 14),
  ('OPS-FIN', 'กองบริหารการคลัง', 'central', 1, 15),
  ('OPS-PSDG', 'กลุ่มพัฒนาระบบบริหาร กระทรวงยุติธรรม', 'central', 1, 16),
  ('OPS-ACT', 'ศูนย์ปฏิบัติการต่อต้านการทุจริต กระทรวงยุติธรรม', 'central', 1, 17),
  ('OPS-INNO', 'กองพัฒนานวัตกรรมการยุติธรรม', 'central', 1, 18),
  ('OPS-REHAB', 'กลุ่มภารกิจพัฒนาพฤตินิสัย', 'central', 1, 19)
ON DUPLICATE KEY UPDATE
  name_th = VALUES(name_th),
  is_active = VALUES(is_active);
