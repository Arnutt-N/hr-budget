-- ============================================================================
-- 130_create_report_settings.sql
-- Values an admin sets for the reports. The first one is budget_view: whether the
-- budget-execution report opens by the owner of the money or by who spent it.
-- (approval_settings holds only on/off switches.)
--
-- Idempotent (114 pattern).
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS report_settings (
    setting_key VARCHAR(50) NOT NULL,
    setting_value VARCHAR(50) NOT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='ค่าตั้งต้นของหน้ารายงาน';

INSERT IGNORE INTO report_settings (setting_key, setting_value) VALUES ('budget_view', 'owner');
