-- ============================================================================
-- 109_create_multi_year_commitments.sql
-- Multi-year commitments (รายการผูกพันข้ามปี, ขาว-แดง §7 / แผนปฏิบัติการฯ
-- หน้า 10) and the per-fiscal-year schedule that splits the total ceiling
-- into prior-allocated, current-fy and future-committed amounts.
--
-- commitment_status 'waitlist' carries the แผนปฏิบัติการฯ 2570 appendix rows
-- that await additional budget support.
--
-- Idempotent (104 pattern): CREATE TABLE IF NOT EXISTS. MySQL DDL is atomic
-- per statement, so an existing table has already applied in full.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS multi_year_commitments (
    id INT NOT NULL AUTO_INCREMENT,
    fiscal_year INT NOT NULL,
    organization_id INT NOT NULL,
    plan_id INT NULL,
    project_id INT NULL,
    activity_id INT NULL,
    expense_type_id INT NULL,
    item_name VARCHAR(500) NOT NULL,
    commitment_status ENUM('ongoing', 'new', 'waitlist') NOT NULL DEFAULT 'ongoing',
    budget_source ENUM('budgetary', 'non_budgetary') NOT NULL DEFAULT 'budgetary',
    total_ceiling DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    quantity DECIMAL(12,2) NULL,
    unit VARCHAR(50) NULL,
    unit_price DECIMAL(15,2) NULL,
    province_id INT NULL,
    district_id INT NULL,
    location_detail VARCHAR(500) NULL,
    start_fiscal_year INT NULL,
    end_fiscal_year INT NULL,
    source_doc_ref VARCHAR(100) NULL,
    remarks TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_myc_org_fy (organization_id, fiscal_year),
    KEY idx_myc_status (commitment_status),
    KEY idx_myc_province (province_id),
    KEY idx_myc_district (district_id),
    CONSTRAINT fk_myc_organization FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_myc_plan FOREIGN KEY (plan_id)
        REFERENCES plans (id) ON DELETE SET NULL,
    CONSTRAINT fk_myc_project FOREIGN KEY (project_id)
        REFERENCES projects (id) ON DELETE SET NULL,
    CONSTRAINT fk_myc_activity FOREIGN KEY (activity_id)
        REFERENCES activities (id) ON DELETE SET NULL,
    CONSTRAINT fk_myc_expense_type FOREIGN KEY (expense_type_id)
        REFERENCES expense_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_myc_province FOREIGN KEY (province_id)
        REFERENCES provinces (id) ON DELETE SET NULL,
    CONSTRAINT fk_myc_district FOREIGN KEY (district_id)
        REFERENCES districts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='รายการผูกพันข้ามปีงบประมาณและรายการรอรับการสนับสนุน';

CREATE TABLE IF NOT EXISTS multi_year_commitment_schedules (
    id INT NOT NULL AUTO_INCREMENT,
    commitment_id INT NOT NULL,
    schedule_fiscal_year INT NOT NULL,
    schedule_type ENUM('prior_allocated', 'current_fy', 'future_committed') NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mycs_commit_fy (commitment_id, schedule_fiscal_year),
    CONSTRAINT fk_mycs_commitment FOREIGN KEY (commitment_id)
        REFERENCES multi_year_commitments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='ยอดผูกพันรายปีของแต่ละรายการ';
