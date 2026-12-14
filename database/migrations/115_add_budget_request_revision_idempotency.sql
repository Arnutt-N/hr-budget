-- ============================================================================
-- 115_add_budget_request_revision_idempotency.sql
-- Budget request optimistic lock + create-replay guard (PR-09 P1).
-- BudgetRequestRepository / BudgetRequestService already read and write these
-- three columns, but no migration ever created them, so POST and PUT
-- /api/v1/requests failed on MySQL with ERROR 1054 (Unknown column 'revision').
--
--   revision         optimistic-lock counter; existing rows become 1, the first
--                    version a client can seed an edit from. A stale save
--                    matches 0 rows and returns 409.
--   idempotency_key  client-supplied replay key, NULL when none was sent.
--                    ascii_bin: keys match byte for byte, so Key-1 and key-1
--                    are two keys (the DTO allows only A-Z a-z 0-9 . _ : -).
--   content_hash     sha256 of the create payload, tells a true replay from a
--                    reused key with different content.
--   UNIQUE (created_by, idempotency_key)  one key per creator. MySQL allows
--                    repeated NULLs in a UNIQUE index, so keyless rows never collide.
--
-- Idempotent (102 pattern): each statement is gated on information_schema, so a
-- re-run, or a run after a partial apply, converges to the same schema.
-- ============================================================================

SET NAMES utf8mb4;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE budget_requests ADD COLUMN revision INT NOT NULL DEFAULT 1 COMMENT ''เลขรุ่นสำหรับ optimistic lock (เริ่มที่ 1)''',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'revision');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE budget_requests ADD COLUMN idempotency_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL COMMENT ''คีย์กันสร้างซ้ำ ต่อผู้สร้าง (NULL = ไม่ส่งคีย์)''',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'idempotency_key');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE budget_requests ADD COLUMN content_hash CHAR(64) NULL COMMENT ''sha256 ของเนื้อหาคำขอ ใช้แยก replay ออกจากคีย์ที่ถูกใช้ซ้ำ''',
    'DO 0') FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND COLUMN_NAME = 'content_hash');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE budget_requests ADD UNIQUE KEY uq_budget_requests_creator_idem (created_by, idempotency_key)',
    'DO 0') FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests' AND INDEX_NAME = 'uq_budget_requests_creator_idem');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
