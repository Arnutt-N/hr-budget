-- Rollback for 111_seed_moj_12_departments.sql.
-- Run in a fail-fast mysql session with foreign_key_checks=1.
--
-- Deletes only organizations recorded in the migration_111_moj_seed ownership
-- ledger whose code is one of the 11 seeded departments. MOJ, MOJ-OPS and
-- MOJ-EXT-LAW come from 068 and are never in the ledger, so they are never
<<<<<<< HEAD
-- touched. The live parent foreign key is ON DELETE SET NULL (see
-- database/hr_budget_only.sql; migration 014's original CASCADE was
-- superseded), so divisions added under a seeded department would be left
-- with parent_id NULL rather than removed: re-parent or delete them first,
-- or take a backup.
=======
-- touched. The parent foreign key cascades to children, so any divisions
-- added under a seeded department would be removed with it; run this only
-- while that is acceptable, or take a backup first.
>>>>>>> adbaff7 (feat(db): prepare gated MOJ 12-department seed (migration 111))
--
-- Recovery contract: re-running is safe from any interrupted state. The
-- ledger is recreated empty when missing by a statement that runs BEFORE the
-- transaction (MySQL DDL implicitly commits, so a CREATE inside
-- START TRANSACTION would silently end it). Every DML statement after that
-- runs in the single transaction below, so an interrupted run leaves the
-- organizations either fully reverted or untouched. The ledger drop and the
-- schema_migrations delete run last, after the commit: the runner ledger
-- never claims "not applied" while the revert is still incomplete.

CREATE TABLE IF NOT EXISTS migration_111_moj_seed (
    code VARCHAR(50) NOT NULL PRIMARY KEY,
    organization_id INT NOT NULL
) ENGINE=InnoDB;

START TRANSACTION;

DELETE o FROM organizations o
JOIN migration_111_moj_seed seed ON seed.organization_id = o.id
WHERE o.code = seed.code
  AND o.code IN (
    'MOJ-DOP', 'MOJ-RLPD', 'MOJ-LED', 'MOJ-DJOP', 'MOJ-DOC', 'MOJ-DSI',
    'MOJ-CIFS', 'MOJ-OJA', 'MOJ-ONCB', 'MOJ-THAC', 'MOJ-TIJ'
  );

DELETE FROM migration_111_moj_seed;
COMMIT;

DROP TABLE IF EXISTS migration_111_moj_seed;

-- Reconcile the runner ledger: without this the runner keeps skipping 111 and
-- a forward run can never restore the reverted departments. Guarded because
-- an imported snapshot applies migrations with no ledger table present.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''111_seed_moj_12_departments.sql''',
    'DO 0') FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
