-- 116_seed_ops_prov_central.sql
-- Seed OPS-PROV-CENTRAL sub-organization under OPS-PROV (matching OPS-STRAT-CENTRAL and OPS-FIN-CENTRAL).
SET NAMES utf8mb4;

INSERT INTO organizations (code, name_th, org_type, parent_id, level, sort_order, is_active)
SELECT 'OPS-PROV-CENTRAL', 'กองประสานราชการยุติธรรมจังหวัด (ค่าใช้จ่ายส่วนกลาง)', 'section', p.id, 3, 1, 1
FROM organizations p
WHERE p.code = 'OPS-PROV'
  AND NOT EXISTS (SELECT 1 FROM organizations WHERE code = 'OPS-PROV-CENTRAL');
