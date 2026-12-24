-- 123_recode_provincial_offices.sql
-- สำนักงานยุติธรรมจังหวัด and their branches take the same scheme as the other
-- units under สป.ยธ.:
--   office  code      JP-<geocode>   ->  OPS-JP-<English province abbreviation>
--           org_type  province       ->  division (สำนัก/กอง)
--   branch  code      JP-<4 digits>  ->  <office code>-<branch name>
-- Branches keep their type, and district_code already holds their district
-- geocode. Ids do not change, so budget rows and grants keep pointing at the
-- same unit. Re-running is a no-op. Rollback 123 before rolling back 122 or
-- 121, which both find the offices by org_type = 'province'.
SET NAMES utf8mb4;

UPDATE organizations
   SET code = CONCAT('OPS-JP-', CASE province_code
           WHEN '10' THEN 'BKK' WHEN '11' THEN 'SPN' WHEN '12' THEN 'NBI' WHEN '13' THEN 'PTT'
           WHEN '14' THEN 'AYA' WHEN '15' THEN 'ATG' WHEN '16' THEN 'LRI' WHEN '17' THEN 'SNI'
           WHEN '18' THEN 'CNT' WHEN '19' THEN 'SBR' WHEN '20' THEN 'CBI' WHEN '21' THEN 'RYG'
           WHEN '22' THEN 'CTI' WHEN '23' THEN 'TRT' WHEN '24' THEN 'CCO' WHEN '25' THEN 'PRI'
           WHEN '26' THEN 'NYK' WHEN '27' THEN 'SKW' WHEN '30' THEN 'NMA' WHEN '31' THEN 'BRM'
           WHEN '32' THEN 'SRN' WHEN '33' THEN 'SSK' WHEN '34' THEN 'UBN' WHEN '35' THEN 'YST'
           WHEN '36' THEN 'CPM' WHEN '37' THEN 'ACR' WHEN '38' THEN 'BKN' WHEN '39' THEN 'NBP'
           WHEN '40' THEN 'KKN' WHEN '41' THEN 'UDN' WHEN '42' THEN 'LEI' WHEN '43' THEN 'NKI'
           WHEN '44' THEN 'MKM' WHEN '45' THEN 'RET' WHEN '46' THEN 'KSN' WHEN '47' THEN 'SNK'
           WHEN '48' THEN 'NPM' WHEN '49' THEN 'MDH' WHEN '50' THEN 'CMI' WHEN '51' THEN 'LPN'
           WHEN '52' THEN 'LPG' WHEN '53' THEN 'UTI' WHEN '54' THEN 'PRE' WHEN '55' THEN 'NAN'
           WHEN '56' THEN 'PYO' WHEN '57' THEN 'CRI' WHEN '58' THEN 'MSN' WHEN '60' THEN 'NSW'
           WHEN '61' THEN 'UTT' WHEN '62' THEN 'KPT' WHEN '63' THEN 'TAK' WHEN '64' THEN 'STI'
           WHEN '65' THEN 'PLK' WHEN '66' THEN 'PCT' WHEN '67' THEN 'PBN' WHEN '70' THEN 'RBR'
           WHEN '71' THEN 'KRI' WHEN '72' THEN 'SPB' WHEN '73' THEN 'NPT' WHEN '74' THEN 'SKN'
           WHEN '75' THEN 'SKM' WHEN '76' THEN 'PBI' WHEN '77' THEN 'PKN' WHEN '80' THEN 'NST'
           WHEN '81' THEN 'KBI' WHEN '82' THEN 'PNA' WHEN '83' THEN 'PKT' WHEN '84' THEN 'SRI'
           WHEN '85' THEN 'RNG' WHEN '86' THEN 'CPN' WHEN '90' THEN 'SKA' WHEN '91' THEN 'STN'
           WHEN '92' THEN 'TRG' WHEN '93' THEN 'PLG' WHEN '94' THEN 'PTN' WHEN '95' THEN 'YLA'
           WHEN '96' THEN 'NWT'
       END),
       org_type = 'division'
 WHERE code REGEXP '^JP-[0-9]{2}$'
   AND province_code = SUBSTRING(code, 4);

UPDATE organizations
   SET code = CASE code
           WHEN 'JP-3104' THEN 'OPS-JP-BRM-NANGRONG'
           WHEN 'JP-5704' THEN 'OPS-JP-CRI-THOENG'
           WHEN 'JP-6703' THEN 'OPS-JP-PBN-LOMSAK'
           WHEN 'JP-7107' THEN 'OPS-JP-KRI-THONGPHAPHUM'
           WHEN 'JP-9502' THEN 'OPS-JP-YLA-BETONG'
       END
 WHERE code IN ('JP-3104', 'JP-5704', 'JP-6703', 'JP-7107', 'JP-9502');
