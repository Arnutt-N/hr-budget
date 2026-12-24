-- Rollback for 123_recode_provincial_offices.sql.
-- An office's old code is JP-<province_code>, so only the branches need a list.
-- An office moved to another level after 123 keeps that type; only สำนัก/กอง
-- goes back.
SET NAMES utf8mb4;

UPDATE organizations
   SET code = CONCAT('JP-', province_code),
       org_type = IF(org_type = 'division', 'province', org_type)
 WHERE code REGEXP '^OPS-JP-[A-Z]{3}$'
   AND province_code IS NOT NULL;

UPDATE organizations
   SET code = CASE code
           WHEN 'OPS-JP-BRM-NANGRONG' THEN 'JP-3104'
           WHEN 'OPS-JP-CRI-THOENG' THEN 'JP-5704'
           WHEN 'OPS-JP-PBN-LOMSAK' THEN 'JP-6703'
           WHEN 'OPS-JP-KRI-THONGPHAPHUM' THEN 'JP-7107'
           WHEN 'OPS-JP-YLA-BETONG' THEN 'JP-9502'
       END
 WHERE code IN ('OPS-JP-BRM-NANGRONG', 'OPS-JP-CRI-THOENG', 'OPS-JP-PBN-LOMSAK',
                'OPS-JP-KRI-THONGPHAPHUM', 'OPS-JP-YLA-BETONG');

-- Reconcile the runner ledger so a forward run re-applies 123 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''123_recode_provincial_offices.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
