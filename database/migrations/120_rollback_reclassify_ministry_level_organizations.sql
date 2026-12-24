-- Rollback for 120_reclassify_ministry_level_organizations.sql.
SET NAMES utf8mb4;

UPDATE organizations o
  JOIN organizations ops ON ops.code = 'MOJ-OPS'
   SET o.org_type = 'division',
       o.parent_id = ops.id,
       o.level = ops.level + 1
 WHERE o.code = 'OPS-MIN';

UPDATE organizations
   SET org_type = 'office'
 WHERE code = 'MOJ-EXT-LAW';

INSERT INTO divisions (code, name_th, type, is_active, sort_order)
VALUES ('OPS-MIN', 'สำนักงานรัฐมนตรี', 'central', 1, 9)
ON DUPLICATE KEY UPDATE name_th = VALUES(name_th);

-- Reconcile the runner ledger so a forward run re-applies 120 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''120_reclassify_ministry_level_organizations.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
