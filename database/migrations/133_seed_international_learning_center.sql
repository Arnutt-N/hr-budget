-- ============================================================================
-- 133_seed_international_learning_center.sql
-- The budget reports and the plan book of fiscal year 2570 list a unit that is not in the
-- organization tree: ศูนย์การเรียนรู้ระหว่างประเทศด้านกระบวนการยุติธรรม (OPS-ILC, ศรย.).
--
-- It is the new name of สมภพ. (OPS-VOC): the same activity of สร้างงาน สร้างอาชีพ, held by
-- OPS-VOC until fiscal year 2569. The unit is added instead of renamed, so the reports of
-- 2569 keep the name they were published with. OPS-VOC stays open: closed owners leave
-- the totals of the year they had a budget in.
--
-- A unit that already has this code is left alone, so re-running is a no-op.
-- ============================================================================

SET NAMES utf8mb4;

INSERT INTO organizations
    (code, name_th, abbreviation, org_type, parent_id, level, region, sort_order, is_active)
SELECT 'OPS-ILC', 'ศูนย์การเรียนรู้ระหว่างประเทศด้านกระบวนการยุติธรรม', 'ศรย.',
       'division', p.id, 2, 'central', 20, 1
FROM organizations p
WHERE p.code = 'MOJ-OPS'
  AND NOT EXISTS (SELECT 1 FROM organizations WHERE code = 'OPS-ILC');
