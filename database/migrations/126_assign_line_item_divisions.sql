-- 126_assign_line_item_divisions.sql
-- 79 FY 2569 line items had no กอง. Give 57 of them the unit named by the signed
-- spending plan and the disbursement reports, and move the two external grants to
-- เนติบัณฑิตยสภา/สภาทนายความ (#237). Items that several units share go to the unit
-- whose ส่วนกลาง page lists them: กค. or ยผ. The other 20 rows have no single owner
-- and stay at สป.ยธ.
--
-- A row changes only when it is still the reviewed one: same id, activity and
-- expense codes, no กอง yet and every amount 0. Runs after 125, which moves the
-- rows to MOJ-OPS and creates organization_remap_log. Re-running is a no-op.
SET NAMES utf8mb4;

INSERT INTO organization_remap_log (migration, table_name, column_name, row_id, old_org_id, new_org_id)
SELECT 126, 'budget_line_items',
       IF(unit.org_type = 'department', 'department_id', 'division_id'),
       item.id,
       IF(unit.org_type = 'department', item.department_id, item.division_id),
       unit.id
  FROM (
        SELECT 249 AS id, 32 AS activity_id, 2 AS expense_type_id, 3 AS expense_group_id, 41 AS expense_item_id, 'OPS-HR' AS unit_code
        UNION ALL SELECT 250, 32, 2, 3, 42, 'OPS-STRAT'
        UNION ALL SELECT 251, 32, 2, 3, 43, 'OPS-STRAT'
        UNION ALL SELECT 252, 32, 2, 3, 44, 'OPS-FIN'
        UNION ALL SELECT 253, 32, 2, 3, 45, 'OPS-AUDIT'
        UNION ALL SELECT 254, 32, 2, 3, 46, 'OPS-STRAT'
        UNION ALL SELECT 255, 32, 2, 3, 47, 'OPS-FIN'
        UNION ALL SELECT 256, 32, 2, 3, 48, 'OPS-FIN'
        UNION ALL SELECT 257, 32, 2, 3, 49, 'OPS-FIN'
        UNION ALL SELECT 258, 32, 2, 3, 50, 'OPS-FIN'
        UNION ALL SELECT 259, 32, 2, 3, 51, 'OPS-FIN'
        UNION ALL SELECT 260, 32, 2, 3, 52, 'OPS-FIN'
        UNION ALL SELECT 261, 32, 2, 3, 53, 'OPS-STRAT'
        UNION ALL SELECT 262, 32, 2, 3, 54, 'OPS-STRAT'
        UNION ALL SELECT 263, 32, 2, 3, 55, 'OPS-STRAT'
        UNION ALL SELECT 264, 32, 2, 3, 56, 'OPS-FIN'
        UNION ALL SELECT 265, 32, 2, 3, 57, 'OPS-CENTRAL'
        UNION ALL SELECT 266, 32, 2, 3, 58, 'OPS-HR'
        UNION ALL SELECT 267, 32, 2, 3, 59, 'OPS-CENTRAL'
        UNION ALL SELECT 268, 32, 2, 3, 60, 'OPS-FIN'
        UNION ALL SELECT 269, 32, 2, 3, 61, 'OPS-CENTRAL'
        UNION ALL SELECT 270, 32, 2, 3, 62, 'OPS-CENTRAL'
        UNION ALL SELECT 271, 32, 2, 3, 63, 'OPS-FIN'
        UNION ALL SELECT 278, 32, 2, 3, 66, 'OPS-ICT'
        UNION ALL SELECT 279, 32, 2, 3, 66, 'OPS-ICT'
        UNION ALL SELECT 280, 32, 2, 3, 67, 'OPS-STRAT'
        UNION ALL SELECT 281, 32, 2, 3, 67, 'OPS-STRAT'
        UNION ALL SELECT 282, 32, 2, 3, 67, 'OPS-STRAT'
        UNION ALL SELECT 283, 32, 2, 3, 68, 'OPS-PSDG'
        UNION ALL SELECT 284, 32, 2, 3, 68, 'OPS-PSDG'
        UNION ALL SELECT 285, 32, 2, 3, 68, 'OPS-PSDG'
        UNION ALL SELECT 286, 32, 2, 3, 69, 'OPS-HRD'
        UNION ALL SELECT 287, 32, 2, 3, 69, 'OPS-HRD'
        UNION ALL SELECT 288, 32, 2, 3, 69, 'OPS-HRD'
        UNION ALL SELECT 292, 32, 2, 4, NULL, 'OPS-FIN'
        UNION ALL SELECT 293, 32, 2, 4, NULL, 'OPS-FIN'
        UNION ALL SELECT 294, 32, 2, 4, NULL, 'OPS-FIN'
        UNION ALL SELECT 298, 32, 3, 5, 73, 'OPS-FIN'
        UNION ALL SELECT 299, 32, 3, 5, 73, 'OPS-FIN'
        UNION ALL SELECT 300, 32, 3, 5, 73, 'OPS-FIN'
        UNION ALL SELECT 304, 33, 5, 7, NULL, 'OPS-INTL'
        UNION ALL SELECT 305, 33, 4, 6, NULL, 'OPS-INTL'
        UNION ALL SELECT 306, 34, 4, 6, NULL, 'OPS-INTL'
        UNION ALL SELECT 307, 35, 4, 6, NULL, 'OPS-CENTRAL'
        UNION ALL SELECT 308, 36, 5, 7, NULL, 'MOJ-EXT-LAW'
        UNION ALL SELECT 309, 36, 4, 6, NULL, 'OPS-STRAT'
        UNION ALL SELECT 310, 37, 4, 6, NULL, 'OPS-PROV'
        UNION ALL SELECT 313, 38, 2, 3, 70, 'OPS-PROV'
        UNION ALL SELECT 314, 38, 2, 4, NULL, 'OPS-PROV'
        UNION ALL SELECT 315, 38, 3, 5, 74, 'OPS-CONS'
        UNION ALL SELECT 319, 38, 5, 7, NULL, 'MOJ-EXT-LAW'
        UNION ALL SELECT 320, 38, 4, 6, NULL, 'OPS-INNO'
        UNION ALL SELECT 321, 39, 4, 8, NULL, 'OPS-LAW'
        UNION ALL SELECT 322, 40, 4, 9, NULL, 'OPS-PROV'
        UNION ALL SELECT 323, 41, 4, 10, NULL, 'OPS-INNO'
        UNION ALL SELECT 324, 42, 4, 11, NULL, 'OPS-PROV'
        UNION ALL SELECT 325, 43, 4, 12, NULL, 'OPS-HRD'
        UNION ALL SELECT 326, 44, 2, 3, NULL, 'OPS-ICT'
        UNION ALL SELECT 327, 45, 4, 13, NULL, 'OPS-ACT'
       ) reviewed
  JOIN budget_line_items item
    ON item.id = reviewed.id
   AND item.activity_id <=> reviewed.activity_id
   AND item.expense_type_id <=> reviewed.expense_type_id
   AND item.expense_group_id <=> reviewed.expense_group_id
   AND item.expense_item_id <=> reviewed.expense_item_id
  JOIN organizations ops ON ops.id = item.department_id AND ops.code = 'MOJ-OPS'
  JOIN organizations unit
    ON unit.code = reviewed.unit_code COLLATE utf8mb4_unicode_ci
   AND unit.is_active = 1
 WHERE item.fiscal_year = 2569
   AND item.division_id IS NULL
   AND item.section_id IS NULL
   AND COALESCE(item.allocated_pba, 0) = 0
   AND COALESCE(item.allocated_received, 0) = 0
   AND COALESCE(item.transfer_in, 0) = 0
   AND COALESCE(item.transfer_out, 0) = 0
   AND COALESCE(item.disbursed, 0) = 0
   AND COALESCE(item.po_commitment, 0) = 0
   AND COALESCE(item.remaining, 0) = 0
ON DUPLICATE KEY UPDATE old_org_id = VALUES(old_org_id), new_org_id = VALUES(new_org_id);

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 126
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'department_id'
   AND log.row_id = target.id
   SET target.department_id = log.new_org_id
 WHERE target.department_id <=> log.old_org_id;

UPDATE budget_line_items target
  JOIN organization_remap_log log
    ON log.migration = 126
   AND log.table_name = 'budget_line_items'
   AND log.column_name = 'division_id'
   AND log.row_id = target.id
   SET target.division_id = log.new_org_id
 WHERE target.division_id <=> log.old_org_id;
