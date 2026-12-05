-- Run in a fail-fast mysql session with foreign_key_checks=1 and RBAC writes paused.
-- Review every vault_reader assignment first, including inactive assignments.
-- The role foreign key rejects deletion while any assignment remains.
START TRANSACTION;

DELETE r FROM roles r
JOIN migration_101_vault_seed seed ON seed.reader_role_id = r.id
WHERE r.code = 'vault_reader';

DELETE rp FROM role_permissions rp
JOIN migration_101_vault_seed seed ON seed.admin_role_id = rp.role_id
WHERE rp.permission_id IN (seed.new_admin_view_permission_id, seed.new_admin_manage_permission_id);

DELETE p FROM permissions p
JOIN migration_101_vault_seed seed
    ON p.id IN (seed.new_view_permission_id, seed.new_manage_permission_id)
LEFT JOIN role_permissions rp ON rp.permission_id = p.id
WHERE rp.permission_id IS NULL AND p.code IN ('vault.view', 'vault.manage');

DELETE FROM migration_101_vault_seed;
COMMIT;

DROP TABLE migration_101_vault_seed;
