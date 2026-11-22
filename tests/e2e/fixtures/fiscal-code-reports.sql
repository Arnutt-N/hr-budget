-- Fixed two-year fixture for tests/e2e/fiscal-code-reports-smoke.spec.ts.
-- Load into a disposable test database BEFORE starting the app under test.
-- Do not load into hr_budget or hr_budget_test: those hold shared fixtures.

SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

INSERT INTO fiscal_years (year, start_date, end_date, is_current)
VALUES (2569, '2025-10-01', '2026-09-30', 1), (2570, '2026-10-01', '2027-09-30', 0);

INSERT INTO expense_types (code, name_th, fiscal_code, is_active)
VALUES ('ET-SMOKE', ' Smoke fixture', '010', 1);

INSERT INTO budget_categories (code, name_th, fiscal_code, expense_cat_code, is_active)
VALUES ('SMOKE-010', ' Smoke category', '16002070012001000001', '010', 1);

INSERT INTO budget_line_items (fiscal_year, expense_type_id, allocated_pba, deleted_at)
SELECT 2569, id, 150, NULL FROM expense_types WHERE code = 'ET-SMOKE';

INSERT INTO budget_line_items (fiscal_year, expense_type_id, allocated_pba, deleted_at)
SELECT 2570, id, 275, NULL FROM expense_types WHERE code = 'ET-SMOKE';
