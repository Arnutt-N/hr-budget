-- 117_seed_ops_hr_personnel.sql
-- Seed OPS-HR-PERSONNEL sub-organization under OPS-HR to separate personnel budget (งบบุคลากร) from HR division budget.
SET NAMES utf8mb4;

INSERT INTO organizations (code, name_th, org_type, parent_id, level, sort_order, is_active)
SELECT 'OPS-HR-PERSONNEL', 'กองบริหารทรัพยากรบุคคล (งบบุคลากร)', 'section', p.id, 3, 1, 1
FROM organizations p
WHERE p.code = 'OPS-HR'
  AND NOT EXISTS (SELECT 1 FROM organizations WHERE code = 'OPS-HR-PERSONNEL');
