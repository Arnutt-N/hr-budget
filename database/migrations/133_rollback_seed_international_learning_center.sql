-- Rollback for 133_seed_international_learning_center.sql.
-- Run in a fail-fast mysql session (mysql --batch < this file).
--
-- Deleting a unit empties organization_id of its budget rows, so their money would belong
-- to nobody, and deletes its plans and targets with it. So this stops with "Table ...
-- OPS_ILC_is_still_in_use doesn't exist" while a row of any table refers to the unit: roll
-- back its imported reports first.

SET NAMES utf8mb4;
SET SESSION group_concat_max_len = 65535;

SET @unit = (SELECT id FROM organizations WHERE code = 'OPS-ILC');
-- One count per foreign key to organizations, whichever tables this database has.
SET @sql = (
    SELECT CONCAT('SELECT SUM(n) INTO @used FROM (', GROUP_CONCAT(
        'SELECT COUNT(*) AS n FROM `', TABLE_NAME, '` WHERE `', COLUMN_NAME, '` = @unit'
        SEPARATOR ' UNION ALL '), ') AS links')
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'organizations'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(@used > 0,
    'SELECT * FROM OPS_ILC_is_still_in_use',
    'DELETE FROM organizations WHERE code = ''OPS-ILC''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''133_seed_international_learning_center.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
