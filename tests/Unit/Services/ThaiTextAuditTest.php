<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/thai_text_audit_lib.php';

/**
 * Phase 1 / R01: Thai text corruption detection.
 *
 * Lanes:
 *  1. corrupted name (????) flagged
 *  2. clean Thai name not flagged
 *  3. natural question marks (1-3) not flagged
 *  4. truncated name flagged by run length only when 4+
 *  5. fresh clean value skipped
 *  8. idempotent: audit of clean set = 0
 * 10. export safety: JSON round-trip preserves Thai, invalid UTF-8 flagged
 */
final class ThaiTextAuditTest extends TestCase
{
    public function testDetectsQuestionRunCorruption(): void
    {
        $this->assertTrue(thaiTextIsCorrupted('???????'));
        $this->assertSame('question_run', thaiTextCorruptionKind('???????'));
        $this->assertTrue(thaiTextIsCorrupted('งบ????????บุคลากร'));
    }

    public function testCleanThaiNameIsNotFlagged(): void
    {
        $this->assertFalse(thaiTextIsCorrupted('งบบุคลากร'));
        $this->assertFalse(thaiTextIsCorrupted('สำนักงานปลัดกระทรวงยุติธรรม'));
        $this->assertNull(thaiTextCorruptionKind('งบบุคลากร'));
    }

    public function testNaturalQuestionMarksAreNotFlagged(): void
    {
        $this->assertFalse(thaiTextIsCorrupted('มีข้อสงสัย?'));
        $this->assertFalse(thaiTextIsCorrupted('ใช่ไหม??'));
        $this->assertFalse(thaiTextIsCorrupted('อะไร???'));
    }

    public function testShortDamagedAbbreviationsAreFlagged(): void
    {
        // Each Thai character is three bytes, so one lost character reads as "???".
        foreach (['???.???.???.', '???.???.', '???', '??? 2569'] as $damaged) {
            $this->assertSame('question_run', thaiTextCorruptionKind($damaged), $damaged);
        }
    }

    public function testShortQuestionRunsInReadableTextAreNotFlagged(): void
    {
        foreach (['Really???', 'Why??? When???', 'ตกลง??? ???', '??.??.', 'a??b'] as $natural) {
            $this->assertNull(thaiTextCorruptionKind($natural), $natural);
        }
    }

    public function testDoubleEncodedThaiIsFlagged(): void
    {
        $damaged = [
            "เธ\u{0084}เธ\u{0099}",   // two characters, bytes with no cp874 letter
            'เธฃเธฒ',                  // two characters, printable only
            'เน€เธกเธฒ',               // leading vowel
            "หน่วย: เธ\u{0084}",       // one damaged character beside intact text
            'à¸„à¸™',                   // read as Latin-1 instead of cp874
        ];
        foreach ($damaged as $value) {
            $this->assertSame('double_encoded', thaiTextCorruptionKind($value), bin2hex($value));
        }
    }

    public function testThaiThatResemblesDoubleEncodingIsNotFlagged(): void
    {
        foreach (['เธอ', 'เธอเธอ', 'เนย', 'เนติบัณฑิตยสภา', 'อเนกเนตร', 'เนินเนื้อ', 'à la carte'] as $natural) {
            $this->assertNull(thaiTextCorruptionKind($natural), $natural);
        }
    }

    public function testReplacementCharAndInvalidUtf8AreFlagged(): void
    {
        $this->assertSame('replacement_char', thaiTextCorruptionKind("bad\u{FFFD}name"));
        $this->assertSame('invalid_utf8', thaiTextCorruptionKind("\xFF\xFE invalid"));
        // Invalid UTF-8 wins over replacement_char when both are present
        // (review finding 3): "\xEF\xBF\xBD" is the UTF-8 bytes of U+FFFD.
        $this->assertSame('invalid_utf8', thaiTextCorruptionKind("\xEF\xBF\xBD\xFF"));
    }

    public function testUnknownTableIsReportedMissingNotSilent(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE real_table (id INTEGER PRIMARY KEY, name_th TEXT)');
        $pdo->exec("INSERT INTO real_table (id, name_th) VALUES (1, 'ปกติ')");

        $summary = scanThaiTextCorruption($pdo, ['real_table', 'no_such_table']);
        $this->assertSame(['no_such_table'], $summary['missing_tables']);
        $this->assertSame(['real_table'], $summary['tables_scanned']);
        $this->assertSame(1, $summary['total_cells']);
    }

    public function testScanIsReadOnly(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT)');
        $pdo->exec("INSERT INTO organizations (id, name_th) VALUES (1, '????????'), (2, 'กระทรวงยุติธรรม')");

        $before = (int) $pdo->query('SELECT COUNT(*) FROM organizations')->fetchColumn();
        scanThaiTextCorruption($pdo, ['organizations']);
        $after = (int) $pdo->query('SELECT COUNT(*) FROM organizations')->fetchColumn();
        $this->assertSame($before, $after);
        $this->assertSame('????????', $pdo->query('SELECT name_th FROM organizations WHERE id = 1')->fetchColumn());
    }

    public function testNullAndEmptyAreClean(): void
    {
        $this->assertFalse(thaiTextIsCorrupted(null));
        $this->assertFalse(thaiTextIsCorrupted(''));
        $this->assertNull(thaiTextCorruptionKind(null));
    }

    public function testAuditCellsCountsByTableAndColumn(): void
    {
        $summary = auditThaiTextCells([
            ['table' => 'organizations', 'column' => 'name_th', 'value' => '????????'],
            ['table' => 'organizations', 'column' => 'name_th', 'value' => 'กระทรวงยุติธรรม'],
            ['table' => 'expense_types', 'column' => 'name_th', 'value' => '????'],
            ['table' => 'expense_types', 'column' => 'name_th', 'value' => 'งบดำเนินงาน'],
            ['table' => 'plans', 'column' => 'name_th', 'value' => "bad\u{FFFD}"],
        ]);

        $this->assertSame(5, $summary['total_cells']);
        $this->assertSame(3, $summary['corrupted_cells']);
        $this->assertSame(['expense_types' => 1, 'organizations' => 1, 'plans' => 1], $summary['by_table']);
        $this->assertSame(1, $summary['by_table_column']['organizations']['name_th']);
        $this->assertCount(3, $summary['findings']);
    }

    public function testAuditIsIdempotentOnCleanSet(): void
    {
        $summary = auditThaiTextCells([
            ['table' => 't', 'column' => 'c', 'value' => 'ภาษาไทยปกติ'],
            ['table' => 't', 'column' => 'c', 'value' => 'plain ascii'],
        ]);
        $this->assertSame(0, $summary['corrupted_cells']);
    }

    public function testScanAgainstSqliteMemory(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT)');
        $pdo->exec("INSERT INTO organizations (id, name_th) VALUES (1, '????????'), (2, 'กระทรวงยุติธรรม')");

        $summary = scanThaiTextCorruption($pdo, ['organizations']);
        // SQLite path: PRAGMA discovery finds name_th TEXT column.
        $this->assertSame(1, $summary['corrupted_cells']);
        $this->assertSame(['organizations'], $summary['tables_scanned']);
        $this->assertSame(2, $summary['total_cells']);
    }

    public function testJsonExportPreservesThai(): void
    {
        $value = 'งบบุคลากร';
        $json = json_encode(['name_th' => $value], JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse($json);
        $decoded = json_decode((string) $json, true);
        $this->assertSame($value, $decoded['name_th']);
        $this->assertFalse(thaiTextIsCorrupted((string) $decoded['name_th']));
    }
}
