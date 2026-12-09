-- ============================================================================
-- 110_create_budget_quarterly_plans.sql
-- Quarterly spending plan per activity/expense type (แผนปฏิบัติการฯ §2), the
-- Q1..Q4 counterpart of the disbursement snapshots. total_amount must equal
-- q1 + q2 + q3 + q4; the rule is enforced by the DTO/Service, not a CHECK
-- (SQLite unit tests cannot rely on MySQL CHECK enforcement).
--
-- Idempotent (104 pattern): CREATE TABLE IF NOT EXISTS. MySQL DDL is atomic
-- per statement, so an existing table has already applied in full.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS budget_quarterly_plans (
    id INT NOT NULL AUTO_INCREMENT,
    fiscal_year INT NOT NULL,
    organization_id INT NOT NULL,
    plan_id INT NOT NULL,
    project_id INT NULL,
    activity_id INT NULL,
    expense_type_id INT NULL,
    q1_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    q2_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    q3_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    q4_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    source_doc_ref VARCHAR(100) NULL,
    created_by INT NULL,
    updated_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_bqp_fy_org_plan (fiscal_year, organization_id, plan_id, project_id, activity_id),
    CONSTRAINT fk_bqp_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_bqp_plan FOREIGN KEY (plan_id)
        REFERENCES plans (id) ON DELETE CASCADE,
    CONSTRAINT fk_bqp_project FOREIGN KEY (project_id)
        REFERENCES projects (id) ON DELETE SET NULL,
    CONSTRAINT fk_bqp_activity FOREIGN KEY (activity_id)
        REFERENCES activities (id) ON DELETE SET NULL,
    CONSTRAINT fk_bqp_expense_type FOREIGN KEY (expense_type_id)
        REFERENCES expense_types (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='แผนการใช้จ่ายงบประมาณรายไตรมาสระดับกิจกรรม';
