-- Defensive permission-matrix check for migration 101.
-- Runs against the imported CI snapshot in BOTH jobs that load it
-- (backend hr_budget_test, e2e hr_budget). Fail-fast: any violation
-- makes this statement error and the CI step non-zero.
--
-- What it asserts (least-privilege invariants of 101, nothing more):
--   * the dedicated vault_reader role exists, is active, and is_system
--   * vault_reader holds exactly vault.view and NOT vault.manage
--   * super_admin still holds both vault.view and vault.manage
--   * nobody is auto-assigned vault_reader (no user_access_grants)
CREATE TEMPORARY TABLE assert_vault_matrix (
    ok BOOLEAN NOT NULL,
    CONSTRAINT vault_matrix_check CHECK (ok = TRUE)
);

INSERT INTO assert_vault_matrix (ok)
SELECT
    EXISTS (SELECT 1 FROM roles
            WHERE code = 'vault_reader' AND is_active = 1 AND is_system = 1)
    AND NOT EXISTS (SELECT 1 FROM role_permissions rp
                    JOIN roles r ON r.id = rp.role_id
                    JOIN permissions p ON p.id = rp.permission_id
                    WHERE r.code = 'vault_reader' AND p.code = 'vault.manage')
    AND EXISTS (SELECT 1 FROM role_permissions rp
                JOIN roles r ON r.id = rp.role_id
                JOIN permissions p ON p.id = rp.permission_id
                WHERE r.code = 'vault_reader' AND p.code = 'vault.view')
    AND EXISTS (SELECT 1 FROM role_permissions rp
                JOIN roles r ON r.id = rp.role_id
                JOIN permissions p ON p.id = rp.permission_id
                WHERE r.code = 'super_admin' AND p.code IN ('vault.view', 'vault.manage')
                GROUP BY r.id HAVING COUNT(DISTINCT p.code) = 2)
    AND NOT EXISTS (SELECT 1 FROM user_access_grants g
                    JOIN roles r ON r.id = g.role_id
                    WHERE r.code = 'vault_reader');

DROP TEMPORARY TABLE assert_vault_matrix;
