-- ============================================================================
-- 096_rollback_seed_fiscal_agency_division.sql
-- Safe reverse: do not delete by code+name.
--
-- 096 used INSERT IGNORE, so a division with the same code and name may have
-- existed before the migration. Deleting by those values can remove master
-- data that 096 never created. Leaving the seeded row in place is harmless:
-- it only supplies a Thai label for the by-agency report.
--
-- To remove the row manually, first confirm no plans or line items reference
-- it, then delete the exact id recorded by the operator.
-- ============================================================================

SELECT 'No automatic rollback: 096 may have reused an existing division row.'
    AS rollback_notice;
