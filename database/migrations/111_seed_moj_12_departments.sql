-- ============================================================================
-- 111_seed_moj_12_departments.sql
-- OPTION B (all 12 departments under กระทรวงยุติธรรม) - PREPARED, NOT ACTIVE.
--
-- The product decision in PRD §6 is option A (OPS-only): only
-- สำนักงานปลัดกระทรวงยุติธรรม (MOJ-OPS) and its divisions are in use. This
-- file is therefore deliberately NOT listed in migrations.manifest, so the
-- runner never applies it.
--
-- Enabling option B = append this filename to migrations.manifest and run the
-- runner. No code change is needed: AccessScopeResolver expands a grant on
-- MOJ to every department subtree, while a grant on MOJ-OPS stays inside
-- สป.ยธ.
--
-- Idempotent: each department is inserted only when its code is absent
-- (MOJ-OPS already exists from 068 and is skipped), and the
-- migration_111_moj_seed ledger records only the rows this run created, so
-- the rollback never touches pre-existing organizations (MOJ, MOJ-OPS,
-- MOJ-EXT-LAW, OPS-*).
--
-- Hierarchy (014/018): ministry (0) -> department (1) -> division (2).
-- parent_id is resolved by code, never by a hardcoded id.
-- ============================================================================

SET NAMES utf8mb4;

-- Ownership ledger (101 pattern). Created BEFORE the transaction because
-- MySQL DDL implicitly commits; every DML statement after it runs in one
-- transaction.
CREATE TABLE IF NOT EXISTS migration_111_moj_seed (
    code VARCHAR(50) NOT NULL PRIMARY KEY,
    organization_id INT NOT NULL
) ENGINE=InnoDB;

START TRANSACTION;

-- MOJ-DOP กรมคุมประพฤติ (DOP)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-DOP', 'กรมคุมประพฤติ', 'DOP', 'department', o.id, 1, 1, 10
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-DOP');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-DOP', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-RLPD กรมคุ้มครองสิทธิและเสรีภาพ (RLPD)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-RLPD', 'กรมคุ้มครองสิทธิและเสรีภาพ', 'RLPD', 'department', o.id, 1, 1, 11
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-RLPD');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-RLPD', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-LED กรมบังคับคดี (LED)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-LED', 'กรมบังคับคดี', 'LED', 'department', o.id, 1, 1, 12
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-LED');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-LED', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-DJOP กรมพินิจและคุ้มครองเด็กและเยาวชน (DJOP)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-DJOP', 'กรมพินิจและคุ้มครองเด็กและเยาวชน', 'DJOP', 'department', o.id, 1, 1, 13
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-DJOP');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-DJOP', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-DOC กรมราชทัณฑ์ (DOC)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-DOC', 'กรมราชทัณฑ์', 'DOC', 'department', o.id, 1, 1, 14
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-DOC');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-DOC', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-DSI กรมสอบสวนคดีพิเศษ (DSI)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-DSI', 'กรมสอบสวนคดีพิเศษ', 'DSI', 'department', o.id, 1, 1, 15
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-DSI');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-DSI', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-CIFS สถาบันนิติวิทยาศาสตร์ (CIFS)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-CIFS', 'สถาบันนิติวิทยาศาสตร์', 'CIFS', 'department', o.id, 1, 1, 16
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-CIFS');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-CIFS', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-OJA สำนักงานกิจการยุติธรรม (OJA)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-OJA', 'สำนักงานกิจการยุติธรรม', 'OJA', 'department', o.id, 1, 1, 17
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-OJA');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-OJA', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-ONCB สำนักงานคณะกรรมการป้องกันและปราบปรามยาเสพติด (ONCB)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-ONCB', 'สำนักงานคณะกรรมการป้องกันและปราบปรามยาเสพติด', 'ONCB', 'department', o.id, 1, 1, 18
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-ONCB');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-ONCB', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-THAC สถาบันอนุญาโตตุลาการ (THAC)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-THAC', 'สถาบันอนุญาโตตุลาการ', 'THAC', 'department', o.id, 1, 1, 19
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-THAC');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-THAC', @new_id WHERE @new_id IS NOT NULL;

-- MOJ-TIJ สถาบันเพื่อการยุติธรรมแห่งประเทศไทย (องค์การมหาชน) (TIJ)
INSERT INTO organizations (code, name_th, abbreviation, org_type, parent_id, level, is_active, sort_order)
SELECT 'MOJ-TIJ', 'สถาบันเพื่อการยุติธรรมแห่งประเทศไทย (องค์การมหาชน)', 'TIJ', 'department', o.id, 1, 1, 20
  FROM organizations o
 WHERE o.code = 'MOJ'
   AND NOT EXISTS (SELECT 1 FROM organizations x WHERE x.code = 'MOJ-TIJ');
SET @new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO migration_111_moj_seed (code, organization_id)
SELECT 'MOJ-TIJ', @new_id WHERE @new_id IS NOT NULL;

COMMIT;
