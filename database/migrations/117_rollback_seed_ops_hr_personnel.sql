SET NAMES utf8mb4;
DELETE FROM organizations WHERE code = 'OPS-HR-PERSONNEL';

SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''117_seed_ops_hr_personnel.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
