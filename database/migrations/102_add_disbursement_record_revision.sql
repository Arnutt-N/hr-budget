-- Add an optimistic-lock revision to disbursement_records (H2).
-- The wizard save compares the revision it seeded from; a stale tab sends an
-- old revision and the conditional UPDATE matches 0 rows -> 409 conflict.
-- Idempotent: re-running is a no-op.

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE disbursement_records ADD COLUMN revision INT NOT NULL DEFAULT 0',
    'DO 0') FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'disbursement_records'
      AND column_name = 'revision');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
