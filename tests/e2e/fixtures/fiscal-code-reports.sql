-- Fixed two-year fixture for tests/e2e/fiscal-code-reports-smoke.spec.ts.
-- Idempotent: re-running replaces only the smoke rows and the year flags.
-- Safe on a disposable CI database. Locally, load it into a throwaway DB,
-- not into a shared hr_budget_test that other suites rely on.
--
-- The smoke expense type uses fiscal code 090, outside the six real expense
-- categories (010/020/031/032/041/050). The snapshot already maps all six to
-- seeded expense types and uk_expense_types_fiscal_code is unique, so the
-- fixture needs its own unused code.

SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

-- 2569 is the fixture's current year; 2570 is the year the test switches to.
UPDATE fiscal_years SET is_current = 0 WHERE year <> 2569;
INSERT INTO fiscal_years (year, start_date, end_date, is_current)
VALUES (2569, '2025-10-01', '2026-09-30', 1), (2570, '2026-10-01', '2027-09-30', 0)
ON DUPLICATE KEY UPDATE
    start_date = VALUES(start_date),
    end_date = VALUES(end_date),
    is_current = VALUES(is_current);

INSERT INTO expense_types (code, name_th, fiscal_code, is_active)
VALUES ('ET-SMOKE', 'Smoke fixture', '090', 1)
ON DUPLICATE KEY UPDATE
    name_th = VALUES(name_th),
    fiscal_code = VALUES(fiscal_code),
    is_active = 1;

INSERT INTO budget_categories (code, name_th, fiscal_code, expense_cat_code, level, is_active)
VALUES ('SMOKE-090', 'Smoke category', '16002070012009000001', '090', 0, 1)
ON DUPLICATE KEY UPDATE
    name_th = VALUES(name_th),
    fiscal_code = VALUES(fiscal_code),
    expense_cat_code = VALUES(expense_cat_code),
    level = VALUES(level),
    is_active = 1;

DELETE FROM budget_line_items
 WHERE expense_type_id = (SELECT id FROM expense_types WHERE code = 'ET-SMOKE');

INSERT INTO budget_line_items (fiscal_year, expense_type_id, allocated_pba, deleted_at)
SELECT 2569, id, 150, NULL FROM expense_types WHERE code = 'ET-SMOKE';

INSERT INTO budget_line_items (fiscal_year, expense_type_id, allocated_pba, deleted_at)
SELECT 2570, id, 275, NULL FROM expense_types WHERE code = 'ET-SMOKE';
