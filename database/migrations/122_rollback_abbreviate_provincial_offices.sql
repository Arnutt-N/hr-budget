-- Rollback for 122_abbreviate_provincial_offices.sql.
-- Only a value that still equals what 122 writes is cleared; an abbreviation the
-- owner changed afterwards is kept. Branches go first because their value is
-- built from the office's.
SET NAMES utf8mb4;

UPDATE organizations branch
  JOIN organizations office ON office.id = branch.parent_id
   SET branch.abbreviation = NULL
 WHERE branch.org_type = 'office'
   AND office.org_type = 'province'
   AND branch.abbreviation = CONCAT(office.abbreviation, ' ', TRIM(SUBSTRING_INDEX(branch.name_th, 'สาขา', -1)));

UPDATE organizations
   SET abbreviation = NULL
 WHERE org_type = 'province'
   AND abbreviation = CONCAT('สยจ.', CASE province_code
       WHEN '11' THEN 'สป' WHEN '12' THEN 'นบ' WHEN '13' THEN 'ปท' WHEN '14' THEN 'อย'
       WHEN '15' THEN 'อท' WHEN '16' THEN 'ลบ' WHEN '17' THEN 'สห' WHEN '18' THEN 'ชน'
       WHEN '19' THEN 'สบ' WHEN '20' THEN 'ชบ' WHEN '21' THEN 'รย' WHEN '22' THEN 'จบ'
       WHEN '23' THEN 'ตร' WHEN '24' THEN 'ฉช' WHEN '25' THEN 'ปจ' WHEN '26' THEN 'นย'
       WHEN '27' THEN 'สก' WHEN '30' THEN 'นม' WHEN '31' THEN 'บร' WHEN '32' THEN 'สร'
       WHEN '33' THEN 'ศก' WHEN '34' THEN 'อบ' WHEN '35' THEN 'ยส' WHEN '36' THEN 'ชย'
       WHEN '37' THEN 'อจ' WHEN '38' THEN 'บก' WHEN '39' THEN 'นภ' WHEN '40' THEN 'ขก'
       WHEN '41' THEN 'อด' WHEN '42' THEN 'ลย' WHEN '43' THEN 'นค' WHEN '44' THEN 'มค'
       WHEN '45' THEN 'รอ' WHEN '46' THEN 'กส' WHEN '47' THEN 'สน' WHEN '48' THEN 'นพ'
       WHEN '49' THEN 'มห' WHEN '50' THEN 'ชม' WHEN '51' THEN 'ลพ' WHEN '52' THEN 'ลป'
       WHEN '53' THEN 'อต' WHEN '54' THEN 'พร' WHEN '55' THEN 'นน' WHEN '56' THEN 'พย'
       WHEN '57' THEN 'ชร' WHEN '58' THEN 'มส' WHEN '60' THEN 'นว' WHEN '61' THEN 'อน'
       WHEN '62' THEN 'กพ' WHEN '63' THEN 'ตก' WHEN '64' THEN 'สท' WHEN '65' THEN 'พล'
       WHEN '66' THEN 'พจ' WHEN '67' THEN 'พช' WHEN '70' THEN 'รบ' WHEN '71' THEN 'กจ'
       WHEN '72' THEN 'สพ' WHEN '73' THEN 'นฐ' WHEN '74' THEN 'สค' WHEN '75' THEN 'สส'
       WHEN '76' THEN 'พบ' WHEN '77' THEN 'ปข' WHEN '80' THEN 'นศ' WHEN '81' THEN 'กบ'
       WHEN '82' THEN 'พง' WHEN '83' THEN 'ภก' WHEN '84' THEN 'สฎ' WHEN '85' THEN 'รน'
       WHEN '86' THEN 'ชพ' WHEN '90' THEN 'สข' WHEN '91' THEN 'สต' WHEN '92' THEN 'ตง'
       WHEN '93' THEN 'พท' WHEN '94' THEN 'ปน' WHEN '95' THEN 'ยล' WHEN '96' THEN 'นธ'
   END);

-- Reconcile the runner ledger so a forward run re-applies 122 after a rollback.
-- Guarded because CI applies migrations directly with no ledger table.
SET @sql = (SELECT IF(COUNT(*) > 0,
    'DELETE FROM schema_migrations WHERE filename = ''122_abbreviate_provincial_offices.sql''',
    'DO 0') FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
