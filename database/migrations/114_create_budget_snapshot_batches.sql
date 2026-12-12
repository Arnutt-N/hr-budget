-- ============================================================================
-- 114_create_budget_snapshot_batches.sql
-- PR-03 (R03) batch integrity: one manifest row per imported snapshot grain.
-- import_batch_id is the content hash (sha256 of the canonical rows), so the
-- same file re-imports to the same batch and rollback-by-batch can guard on
-- the live values still hashing to that id. prior_json holds the persisted
-- values the batch replaced (NULL = the batch inserted the grain).
--
-- Idempotent (110 pattern): CREATE TABLE IF NOT EXISTS. MySQL DDL is atomic
-- per statement, so an existing table has already applied in full.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS budget_snapshot_batches (
    id BIGINT NOT NULL AUTO_INCREMENT,
    import_batch_id CHAR(64) NOT NULL COMMENT 'content hash sha256 ของแถว canonical ทั้งชุด',
    grain_key VARCHAR(191) NOT NULL,
    imported_json JSON NOT NULL,
    prior_json JSON NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_bsb_batch (import_batch_id),
    KEY idx_bsb_grain (grain_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='บันทึกชุดนำเข้า snapshot เพื่อการย้อนชุด (PR-03)';
