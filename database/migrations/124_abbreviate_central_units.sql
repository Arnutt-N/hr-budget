-- 124_abbreviate_central_units.sql
-- Abbreviations of the central units under สป.ยธ., as the owner typed them on
-- screen. Only empty values are filled, so a value already typed in the target
-- database stays. Re-running is a no-op.
SET NAMES utf8mb4;

UPDATE organizations
   SET abbreviation = CASE code
           WHEN 'OPS-STRAT' THEN 'ยผ.'
           WHEN 'OPS-VOC' THEN 'สมภพ.'
           WHEN 'OPS-SC' THEN 'ศบร.'
           WHEN 'OPS-INTL' THEN 'กต.'
           WHEN 'OPS-HRD' THEN 'พบ.'
           WHEN 'OPS-LAW' THEN 'กม.'
           WHEN 'OPS-CENTRAL' THEN 'กก.'
           WHEN 'OPS-MIN' THEN 'สร.'
           WHEN 'OPS-AUDIT' THEN 'ตน.'
           WHEN 'OPS-INSP' THEN 'สผต.'
           WHEN 'OPS-HR' THEN 'บค.'
           WHEN 'OPS-CONS' THEN 'กส.'
           WHEN 'OPS-ICT' THEN 'ศท.'
           WHEN 'OPS-FIN' THEN 'กค.'
           WHEN 'OPS-PSDG' THEN 'กพร.'
           WHEN 'OPS-INNO' THEN 'พธ.'
           WHEN 'OPS-REHAB' THEN 'พตส.'
       END
 WHERE code IN ('OPS-STRAT', 'OPS-VOC', 'OPS-SC', 'OPS-INTL', 'OPS-HRD', 'OPS-LAW',
                'OPS-CENTRAL', 'OPS-MIN', 'OPS-AUDIT', 'OPS-INSP', 'OPS-HR', 'OPS-CONS',
                'OPS-ICT', 'OPS-FIN', 'OPS-PSDG', 'OPS-INNO', 'OPS-REHAB')
   AND COALESCE(abbreviation, '') = '';
