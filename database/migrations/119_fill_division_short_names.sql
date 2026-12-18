-- 119_fill_division_short_names.sql
-- Fill divisions.short_name only for the two 2570-plan abbreviations that are
-- proven by exact amount match against the plan's unit totals
-- (docs/fiscal-report-agency-scope.md sections 3 and 5 Q2):
--
--   ปสจ. -> กองประสานราชการยุติธรรมจังหวัด (OPS-PROV)
--     ปสจ E 20 1 20 01 (22,204,395) + ปสจ U 20 1 20 02 (3,500,000)
--       = 25,704,395 = plan section 3 unit total for กองประสานราชการยุติธรรมจังหวัด
--     ปสจ. E 31 2 20 11 (31,502,100) + ปสจ. U 31 2 20 12 (5,288,000)
--       = 36,790,100 = plan section 3 "กองประสานราชการยุติธรรมจังหวัด (งบดำเนินงาน)"
--     ปสจ. P 33 0 51 01 (1,976,000) = section 3 unit total for
--       กองประสานราชการยุติธรรมจังหวัด (row description: ค่าใช้จ่ายในการขับเคลื่อนยุติธรรมชุมชน).
--
--   ศปท. -> ศูนย์ปฏิบัติการต่อต้านการทุจริต กระทรวงยุติธรรม (OPS-ACT)
--     ศปท P 70 0 51 01..08 sum = 705,700 = plan section 3 unit total.
--
-- The remaining 17 divisions stay NULL: their plan abbreviations (สก, พธ., พบ,
-- กค, ศท, กก, ...) are not confirmed as a mapping to divisions; the owner
-- fills them in via DivisionListPage (field "ชื่อย่อ"). Existing values are
-- never overwritten, so re-running this migration is a no-op.
-- budget_line_items is untouched: the 79 rows with division_id NULL have no
-- evidenced division and stay unassigned. They still carry department_id=2 and
-- ministry_id=1, so the report's COALESCE(division_id, department_id, ministry_id)
-- places them under department 2 for scope checks (only rows with all three
-- columns NULL fall out of every scoped user's list).
SET NAMES utf8mb4;

UPDATE divisions
   SET short_name = 'ปสจ.'
 WHERE code = 'OPS-PROV'
   AND short_name IS NULL;

UPDATE divisions
   SET short_name = 'ศปท.'
 WHERE code = 'OPS-ACT'
   AND short_name IS NULL;
