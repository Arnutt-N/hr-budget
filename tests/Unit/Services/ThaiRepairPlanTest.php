<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/lib/thai_repair_plan_lib.php';

/**
 * Phase 1 / R01 lanes for the dry-run repair planner:
 *  1. corrupted name with unique clean row -> repair
 *  2. clean Thai name -> no decision (skip by absence)
 *  3. duplicate code across clean rows -> ambiguous via key mismatch
 *  4. truncated stored value -> truncated, never guessed
 *  5. clean value with no corrupted row -> no decision
 *  6. budget request row -> amounts untouched, repair only title text
 *  7. role row -> repair name only, codes untouched
 *  8. idempotent: planning clean-vs-clean yields zero repairs
 *  9. rollback data: plan carries the exact pre-repair value per cell
 * 10. export: clean Thai survives JSON round-trip in the plan
 */
final class ThaiRepairPlanTest extends TestCase
{
    private const SCHEMA = [
        'organizations' => [
            ['name' => 'id', 'type' => 'int'],
            ['name' => 'code', 'type' => 'varchar(50)'],
            ['name' => 'name_th', 'type' => 'varchar(255)'],
            ['name' => 'budget_allocated', 'type' => 'decimal(15,2)'],
        ],
        'budget_requests' => [
            ['name' => 'id', 'type' => 'int'],
            ['name' => 'request_title', 'type' => 'varchar(255)'],
            ['name' => 'total_amount', 'type' => 'decimal(15,2)'],
        ],
    ];

    public function testRepairUniqueCleanRow(): void
    {
        // Anchored value: ASCII skeleton proves the match position.
        // 'MOJ: กระทรวงยุติธรรม' damages to 'MOJ: ' + 45 '?'.
        $cleanName = 'MOJ กระทรวงยุติธรรม';
        $corrupt = 'MOJ ' . str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', $cleanName)]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]]
        );
        $this->assertSame(1, $plan['summary']['repair']);
        $this->assertSame($cleanName, $plan['decisions'][0]['clean']);
    }

    public function testCleanValueProducesNoDecision(): void
    {
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]]
        );
        $this->assertSame(0, $plan['summary']['repair']);
        $this->assertSame([], $plan['decisions']);
    }

    public function testKeyMismatchIsAmbiguous(): void
    {
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'OTHER', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]],
            ['organizations' => ['code']]
        );
        $this->assertSame(1, $plan['summary']['ambiguous']);
        $this->assertSame('key_mismatch', $plan['decisions'][0]['reason']);
    }

    public function testTruncatedStoredValueIsNotGuessed(): void
    {
        $clean = str_repeat('ก', 300);
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', $clean)]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', str_repeat('?', 255))]]
        );
        $this->assertSame(1, $plan['summary']['truncated']);
        $this->assertSame($clean, $plan['decisions'][0]['clean']);
    }

    public function testDriftedRowIsConflict(): void
    {
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม', '100.00')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt, '200.00')]]
        );
        $this->assertSame(1, $plan['summary']['conflict']);
    }

    public function testShortDamagedAbbreviationIsRepaired(): void
    {
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'ค.ต.น.')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', '???.???.???.')]]
        );
        $this->assertSame(1, $plan['summary']['repair']);
        $this->assertSame('ค.ต.น.', $plan['decisions'][0]['clean']);
    }

    public function testDoubleEncodedCleanValueIsNeverProposed(): void
    {
        $tainted = "A เธ\u{0084}เธ\u{0099}";
        $corrupt = 'A ' . str_repeat('?', strlen($tainted) - 2);
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', $tainted)]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]]
        );
        $this->assertSame(0, $plan['summary']['repair']);
        $this->assertSame('clean_value_tainted', $plan['decisions'][0]['reason']);
    }

    public function testMissingCleanRowIsSkip(): void
    {
        $plan = $this->plan(
            ['organizations' => []],
            ['organizations' => ['9' => $this->org('9', 'NEW', '????????')]]
        );
        $this->assertSame(1, $plan['summary']['skip']);
        $this->assertSame('no_clean_row', $plan['decisions'][0]['reason']);
    }

    public function testBudgetRequestAmountsUntouched(): void
    {
        $clean = ['id' => '7', 'request_title' => 'คำขอปี 2570', 'total_amount' => '6006020.00'];
        // Only non-ASCII bytes became '?'; ASCII space and digits survive.
        $corruptTitle = str_repeat('?', strlen('คำขอปี')) . ' 2570';
        $current = ['id' => '7', 'request_title' => $corruptTitle, 'total_amount' => '6006020.00'];
        $plan = $this->plan(
            ['budget_requests' => ['7' => $clean]],
            ['budget_requests' => ['7' => $current]]
        );
        $this->assertSame(1, $plan['summary']['repair']);
        $this->assertSame('request_title', $plan['decisions'][0]['column']);
        $this->assertArrayNotHasKey('total_amount', $plan['decisions'][0]);
    }

    public function testIdempotentCleanVsClean(): void
    {
        $rows = ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]];
        $plan = $this->plan($rows, $rows);
        $this->assertSame(0, $plan['summary']['repair']);
    }

    public function testRollbackValueIsCarried(): void
    {
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]]
        );
        $this->assertSame($corrupt, $plan['decisions'][0]['corrupt']);
    }

    public function testPlanJsonRoundTripPreservesThai(): void
    {
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]]
        );
        $json = json_encode($plan, JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse($json);
        $decoded = json_decode((string) $json, true);
        $this->assertSame('กระทรวงยุติธรรม', $decoded['decisions'][0]['clean']);
    }

    public function testSqlParsingHandlesEscapedQuotesAndDoubledQuotes(): void
    {
        $sql = "INSERT INTO `organizations` VALUES (1,'MOJ','กระทรวง ''ยุติธรรม''',100.00),(2,'X','it\\'s fine',0);";
        $rows = parseSeedInserts($sql, self::SCHEMA);
        $this->assertSame('กระทรวง \'ยุติธรรม\'', $rows['organizations']['1']['name_th']);
        $this->assertSame("it's fine", $rows['organizations']['2']['name_th']);
    }

    public function testSqlParsingKeepsSpacesInsideQuotedStrings(): void
    {
        $sql = "INSERT INTO `organizations` VALUES (1,'MOJ',' ชื่อ ',100.00);";
        $rows = parseSeedInserts($sql, self::SCHEMA);
        $this->assertSame(' ชื่อ ', $rows['organizations']['1']['name_th']);
    }

    public function testSqlParsingHandlesColumnListedInsert(): void
    {
        // `folders` style: mysqldump column list order wins (finding 4).
        $schema = [
            'folders' => [
                ['name' => 'id', 'type' => 'int'],
                ['name' => 'name', 'type' => 'varchar(255)'],
                ['name' => 'folder_path', 'type' => 'varchar(500)'],
            ],
        ];
        $sql = "INSERT INTO `folders` (`folder_path`,`id`,`name`) VALUES ('a/b',3,'????????');";
        $rows = parseSeedInserts($sql, $schema);
        $this->assertSame('3', $rows['folders']['3']['id']);
        $this->assertSame('a/b', $rows['folders']['3']['folder_path']);
        $this->assertSame('????????', $rows['folders']['3']['name']);
    }

    public function testCompatibilityBindsGapsToAnchorPositions(): void
    {
        // Finding 1: a Thai block moved across an ASCII anchor must fail.
        $this->assertFalse(thaiRepairCompatible('A??????B', 'ABกข'));
        $this->assertFalse(thaiRepairCompatible('A??????B', 'กขAB'));
        $this->assertTrue(thaiRepairCompatible('A??????B', 'AกขB'));
        $this->assertTrue(thaiRepairCompatible('??????AB', 'กขAB'));
        $this->assertFalse(thaiRepairCompatible('??????AB', 'ABกข'));
    }

    public function testAnchorlessIdOnlyCellIsAmbiguousNotRepair(): void
    {
        // Finding 2: pure-'?' matches any same-length clean value; with
        // id-only keys and no drift columns it must not auto-repair.
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]]
        );
        $this->assertSame(1, $plan['summary']['ambiguous']);
        $this->assertSame('anchorless_id_only', $plan['decisions'][0]['reason']);
    }

    public function testAnchorlessCellWithKeyRepairs(): void
    {
        $corrupt = str_repeat('?', strlen('กระทรวงยุติธรรม'));
        $plan = $this->plan(
            ['organizations' => ['1' => $this->org('1', 'MOJ', 'กระทรวงยุติธรรม')]],
            ['organizations' => ['1' => $this->org('1', 'MOJ', $corrupt)]],
            ['organizations' => ['code']]
        );
        $this->assertSame(1, $plan['summary']['repair']);
    }

    /**
     * @param array<string,array<string,array<string,string>>> $cleanRows
     * @param array<string,array<string,array<string,string>>> $currentRows
     * @param array<string,list<string>> $matchKeys
     * @return array<string,mixed>
     */
    private function plan(array $cleanRows, array $currentRows, array $matchKeys = []): array
    {
        return buildThaiRepairPlan(self::SCHEMA, self::SCHEMA, $cleanRows, $currentRows, $matchKeys);
    }

    /** @return array<string,string> */
    private function org(string $id, string $code, string $name, string $amount = '100.00'): array
    {
        return ['id' => $id, 'code' => $code, 'name_th' => $name, 'budget_allocated' => $amount];
    }
}
