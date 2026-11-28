-- Fill derived fiscal columns on rows written before the API derived them.
-- Safe to rerun: only rows with a valid 20-digit fiscal_code are changed.
SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

UPDATE budget_categories
   SET fiscal_code_parent = SUBSTR(fiscal_code, 1, 13),
       expense_cat_code = SUBSTR(fiscal_code, 13, 3)
 WHERE fiscal_code REGEXP '^[0-9]{20}$'
   AND (fiscal_code_parent IS NULL OR expense_cat_code IS NULL);
