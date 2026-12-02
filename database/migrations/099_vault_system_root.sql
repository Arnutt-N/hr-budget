-- One root folder per fiscal year and budget category. MySQL treats NULL as
-- distinct in a UNIQUE key, so the generated column maps root rows to 1.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE folders ADD COLUMN system_root_key TINYINT GENERATED ALWAYS AS (CASE WHEN is_system = 1 AND parent_id IS NULL THEN 1 ELSE NULL END) VIRTUAL, ADD UNIQUE KEY uq_vault_system_root (fiscal_year, budget_category_id, system_root_key)',
    'DO 0') FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'folders'
      AND column_name = 'system_root_key');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
