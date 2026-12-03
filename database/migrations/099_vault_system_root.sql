-- One root folder per fiscal year and budget category. A nullable key is
-- populated for the first existing root of a pair; pre-existing duplicates
-- keep NULL so the unique index can be added without deleting folders.
-- An earlier build of this migration added a generated column of the same
-- name; drop it first so the write below never targets a generated column.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'ALTER TABLE folders DROP COLUMN system_root_key',
    'DO 0') FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND column_name = 'system_root_key'
      AND generation_expression <> '');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE folders ADD COLUMN system_root_key VARCHAR(64) NULL',
    'DO 0') FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND column_name = 'system_root_key');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Re-running must not collide with a key already held by a higher id.
UPDATE folders SET system_root_key = NULL;

UPDATE folders f
JOIN (
    SELECT id, ROW_NUMBER() OVER (
        PARTITION BY fiscal_year, budget_category_id ORDER BY id
    ) AS rn
    FROM folders
    WHERE is_system = 1 AND parent_id IS NULL AND fiscal_year IS NOT NULL
) d ON d.id = f.id
SET f.system_root_key = CASE
    WHEN d.rn = 1 THEN CONCAT(f.fiscal_year, ':', COALESCE(f.budget_category_id, 0))
    ELSE NULL
END;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE folders ADD UNIQUE KEY uq_vault_system_root (system_root_key)',
    'DO 0') FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND index_name = 'uq_vault_system_root');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
