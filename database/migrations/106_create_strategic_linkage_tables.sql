-- ============================================================================
-- 106_create_strategic_linkage_tables.sql
-- Links a plan to the budget bureau's three strategy layers (ขาว-แดง §4):
--   strategic_nodes         the strategy tree (national strategy, master
--                           plan, allocation strategy), self-referencing;
--   plan_strategic_links    one row per fiscal year / organization / plan /
--                           allocation strategy, with the allocated amount.
--
-- Idempotent (104 pattern): CREATE TABLE IF NOT EXISTS. MySQL DDL is atomic
-- per statement, so an existing table has already applied in full.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS strategic_nodes (
    id INT NOT NULL AUTO_INCREMENT,
    parent_id INT NULL,
    node_type ENUM('national_strategy', 'master_plan', 'allocation_strategy') NOT NULL,
    code VARCHAR(50) NOT NULL,
    name_th VARCHAR(500) NOT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_strategic_node_type_code (node_type, code),
    KEY idx_strategic_parent (parent_id),
    CONSTRAINT fk_strategic_node_parent FOREIGN KEY (parent_id)
        REFERENCES strategic_nodes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='โหนดยุทธศาสตร์ชาติ แผนแม่บท และยุทธศาสตร์การจัดสรร';

CREATE TABLE IF NOT EXISTS plan_strategic_links (
    id INT NOT NULL AUTO_INCREMENT,
    fiscal_year INT NOT NULL,
    organization_id INT NOT NULL,
    plan_id INT NOT NULL,
    allocation_strategy_id INT NOT NULL,
    master_plan_id INT NULL,
    national_strategy_id INT NULL,
    allocated_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_psl_grain (fiscal_year, organization_id, plan_id, allocation_strategy_id),
    KEY idx_psl_org_fy (organization_id, fiscal_year),
    KEY idx_psl_master (master_plan_id),
    KEY idx_psl_national (national_strategy_id),
    CONSTRAINT fk_psl_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_psl_plan FOREIGN KEY (plan_id)
        REFERENCES plans (id) ON DELETE CASCADE,
    CONSTRAINT fk_psl_allocation_strategy FOREIGN KEY (allocation_strategy_id)
        REFERENCES strategic_nodes (id) ON DELETE CASCADE,
    CONSTRAINT fk_psl_master_plan FOREIGN KEY (master_plan_id)
        REFERENCES strategic_nodes (id) ON DELETE SET NULL,
    CONSTRAINT fk_psl_national_strategy FOREIGN KEY (national_strategy_id)
        REFERENCES strategic_nodes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='เชื่อมแผนงานกับยุทธศาสตร์ รายปีงบประมาณและหน่วยงาน';
