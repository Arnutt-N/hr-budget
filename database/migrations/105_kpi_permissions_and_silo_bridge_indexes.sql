-- ============================================================================
-- 105_kpi_permissions_and_silo_bridge_indexes.sql
-- Seeds the three KPI permissions and their role grants, and adds the index
-- the Plan-vs-Actual plan-side query needs.
--
-- Ownership ledger (101 pattern): the migration_105_kpi_seed table records
-- every role_permissions row this run inserts, so the rollback removes only
-- our grants. The table is created BEFORE the transaction (MySQL DDL
-- implicitly commits, so a CREATE inside START TRANSACTION would silently
-- end it). The capture query runs before the INSERT IGNORE: only grants that
-- do not exist yet are ours. A re-run captures nothing new and the
-- INSERT IGNORE is a no-op, so the migration is idempotent.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS migration_105_kpi_seed (
    permission_id INT NOT NULL,
    role_id INT NOT NULL,
    PRIMARY KEY (permission_id, role_id)
) ENGINE=InnoDB;

START TRANSACTION;

-- 1. Permissions (INSERT ... WHERE NOT EXISTS each).
INSERT INTO permissions (code, name_th, resource)
SELECT 'kpi.view', 'ดูข้อมูลและรายงาน KPI', 'kpi'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'kpi.view');

INSERT INTO permissions (code, name_th, resource)
SELECT 'kpi.manage', 'จัดการนิยามและเป้าหมาย KPI', 'kpi'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'kpi.manage');

INSERT INTO permissions (code, name_th, resource)
SELECT 'kpi.record_actual', 'บันทึกผลการดำเนินงาน KPI', 'kpi'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'kpi.record_actual');

-- 2. Capture ownership of the grants this run will insert (join by code, no
--    hardcoded ids). Rows that already exist belong to an earlier run and
--    stay out of the ledger.
INSERT INTO migration_105_kpi_seed (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON
    (p.code = 'kpi.view' AND r.code IN (
        'super_admin', 'org_admin', 'planner', 'budget_editor', 'finance_officer',
        'approver_division', 'approver_department', 'approver_ministry',
        'auditor', 'executive', 'viewer'
    ))
 OR (p.code = 'kpi.manage' AND r.code IN ('super_admin', 'org_admin', 'planner'))
 OR (p.code = 'kpi.record_actual' AND r.code IN ('super_admin', 'org_admin', 'planner', 'budget_editor'))
WHERE NOT EXISTS (
    SELECT 1 FROM role_permissions rp
    WHERE rp.role_id = r.id AND rp.permission_id = p.id
);

-- 3. Grant exactly the ledgered rows (idempotent via INSERT IGNORE).
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT role_id, permission_id FROM migration_105_kpi_seed;

COMMIT;

-- 4. Plan-side grain index for the Plan-vs-Actual report (guarded on STATISTICS).
SET @has_idx = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_line_items'
      AND INDEX_NAME = 'idx_bli_plan_vs_actual'
);
SET @ddl = IF(@has_idx = 0,
    'ALTER TABLE budget_line_items
        ADD KEY idx_bli_plan_vs_actual (fiscal_year, deleted_at, plan_id, project_id, activity_id, expense_type_id)',
    'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
