-- The vault is global. Seed a fixed reader role without any user assignments.
SET NAMES utf8mb4;

-- Record ownership so rollback can distinguish seeded rows from existing ones.
CREATE TABLE IF NOT EXISTS migration_101_vault_seed (
    reader_role_id INT NOT NULL PRIMARY KEY,
    new_view_permission_id INT NULL,
    new_manage_permission_id INT NULL,
    admin_role_id INT NOT NULL,
    new_admin_view_permission_id INT NULL,
    new_admin_manage_permission_id INT NULL
) ENGINE=InnoDB;

START TRANSACTION;

-- A pre-existing role with this code is a collision, not a role to adopt.
INSERT INTO roles (code, name_th, name_en, is_system, is_active, sort_order)
SELECT 'vault_reader', 'ผู้อ่านคลังเอกสารส่วนกลาง', 'Vault Reader', 1, 1, 12
WHERE NOT EXISTS (SELECT 1 FROM migration_101_vault_seed);
SET @reader_role_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
SET @admin_role_id = (SELECT id FROM roles WHERE code = 'super_admin');
SET @old_view_id = (SELECT id FROM permissions WHERE code = 'vault.view');
SET @old_manage_id = (SELECT id FROM permissions WHERE code = 'vault.manage');

INSERT INTO permissions (code, name_th, resource)
SELECT 'vault.view', 'ดูคลังเอกสารส่วนกลาง', 'vault'
WHERE @reader_role_id IS NOT NULL AND @old_view_id IS NULL
UNION ALL
SELECT 'vault.manage', 'จัดการคลังเอกสารส่วนกลาง', 'vault'
WHERE @reader_role_id IS NOT NULL AND @old_manage_id IS NULL;
SET @view_id = (SELECT id FROM permissions WHERE code = 'vault.view');
SET @manage_id = (SELECT id FROM permissions WHERE code = 'vault.manage');

SET @new_admin_view_id = IF(EXISTS (
    SELECT 1 FROM role_permissions WHERE role_id = @admin_role_id AND permission_id = @view_id
), NULL, @view_id);
SET @new_admin_manage_id = IF(EXISTS (
    SELECT 1 FROM role_permissions WHERE role_id = @admin_role_id AND permission_id = @manage_id
), NULL, @manage_id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT @reader_role_id, @view_id WHERE @reader_role_id IS NOT NULL
UNION ALL
SELECT @admin_role_id, @new_admin_view_id
WHERE @reader_role_id IS NOT NULL AND @new_admin_view_id IS NOT NULL
UNION ALL
SELECT @admin_role_id, @new_admin_manage_id
WHERE @reader_role_id IS NOT NULL AND @new_admin_manage_id IS NOT NULL;

INSERT INTO migration_101_vault_seed (
    reader_role_id, new_view_permission_id, new_manage_permission_id, admin_role_id,
    new_admin_view_permission_id, new_admin_manage_permission_id
)
SELECT @reader_role_id, IF(@old_view_id IS NULL, @view_id, NULL),
    IF(@old_manage_id IS NULL, @manage_id, NULL), @admin_role_id,
    @new_admin_view_id, @new_admin_manage_id
WHERE @reader_role_id IS NOT NULL;

COMMIT;
