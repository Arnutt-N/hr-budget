-- Fill derived fiscal columns on rows written before the API derived them.
-- Safe to rerun: rows whose derived columns are missing OR disagree with the
-- 20-digit code are corrected; matching rows are left untouched.
SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

UPDATE budget_categories
   SET fiscal_code_parent = SUBSTR(fiscal_code, 1, 13),
       expense_cat_code = SUBSTR(fiscal_code, 13, 3)
 WHERE fiscal_code REGEXP '^[0-9]{20}$'
   AND (
       fiscal_code_parent IS NULL
       OR fiscal_code_parent <> SUBSTR(fiscal_code, 1, 13)
       OR expense_cat_code IS NULL
       OR expense_cat_code <> SUBSTR(fiscal_code, 13, 3)
   );

-- Report parent links that disagree with the code prefix. Not auto-fixed:
-- moving a row is a business decision, so surface the count for the operator.
SELECT COUNT(*) AS fiscal_parent_mismatches
  FROM budget_categories c
  JOIN budget_categories p ON p.id = c.parent_id
 WHERE c.fiscal_code REGEXP '^[0-9]{20}$'
   AND (p.fiscal_code IS NULL OR p.fiscal_code <> SUBSTR(c.fiscal_code, 1, 13));
