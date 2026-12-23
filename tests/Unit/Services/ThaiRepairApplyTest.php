<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 3) . '/scripts/lib/thai_repair_apply_lib.php';

/** R01 / #208: writing a reviewed repair plan, and taking it back. */
final class ThaiRepairApplyTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT, amount NUMERIC)');
        $this->pdo->exec("INSERT INTO organizations VALUES (1, '??????', 10), (2, '????????', 20)");
    }

    public function testDryRunReportsAndWritesNothing(): void
    {
        $result = applyThaiRepair($this->pdo, [$this->repair('1', '??????', 'กข')], false);

        $this->assertSame(1, $result['checked']);
        $this->assertSame(0, $result['written']);
        $this->assertSame('??????', $this->storedName(1));
    }

    public function testExecuteWritesRepairsOnlyAndHandsOverPriorValues(): void
    {
        $skip = ['action' => 'ambiguous'] + $this->repair('2', '????????', 'คง');
        $journal = [];

        $result = applyThaiRepair(
            $this->pdo,
            [$this->repair('1', '??????', 'กข'), $skip],
            true,
            static function (array $entries) use (&$journal): void {
                $journal = $entries;
            }
        );

        $this->assertSame(1, $result['written']);
        $this->assertSame('กข', $this->storedName(1));
        $this->assertSame('????????', $this->storedName(2));
        $this->assertSame(
            [['table' => 'organizations', 'id' => '1', 'column' => 'name_th', 'before' => '??????', 'after' => 'กข']],
            $journal
        );
    }

    public function testChangedPriorValueCancelsTheWholeBatch(): void
    {
        $this->pdo->exec("UPDATE organizations SET name_th = 'แก้แล้ว' WHERE id = 2");

        try {
            applyThaiRepair(
                $this->pdo,
                [$this->repair('1', '??????', 'กข'), $this->repair('2', '????????', 'คง')],
                true,
                static function (): void {
                }
            );
            $this->fail('expected the batch to be cancelled');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('organizations.name_th id=2', $e->getMessage());
        }

        $this->assertSame('??????', $this->storedName(1));
        $this->assertFalse($this->pdo->inTransaction());
    }

    public function testJournalFailureCancelsTheWrite(): void
    {
        try {
            applyThaiRepair($this->pdo, [$this->repair('1', '??????', 'กข')], true, static function (): void {
                throw new RuntimeException('disk full');
            });
            $this->fail('expected the journal failure to surface');
        } catch (RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }

        $this->assertSame('??????', $this->storedName(1));
    }

    public function testExecuteWithoutJournalIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        applyThaiRepair($this->pdo, [$this->repair('1', '??????', 'กข')], true);
    }

    public function testUnknownColumnIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        applyThaiRepair($this->pdo, [['column' => 'amount'] + $this->repair('1', '10', '11')], false);
    }

    public function testRollbackRestoresOnlyValuesStillMatchingTheRepair(): void
    {
        $journal = [
            ['table' => 'organizations', 'id' => '1', 'column' => 'name_th', 'before' => '??????', 'after' => 'กข'],
            ['table' => 'organizations', 'id' => '2', 'column' => 'name_th', 'before' => '????????', 'after' => 'คง'],
        ];
        $this->pdo->exec("UPDATE organizations SET name_th = 'กข' WHERE id = 1");
        $this->pdo->exec("UPDATE organizations SET name_th = 'ผู้ใช้แก้เอง' WHERE id = 2");

        $dry = rollbackThaiRepair($this->pdo, $journal, false);
        $this->assertSame('กข', $this->storedName(1));
        $real = rollbackThaiRepair($this->pdo, $journal, true);

        $this->assertSame(0, $dry['written']);
        $this->assertSame(1, $real['written']);
        $this->assertSame(['organizations.name_th id=2'], $real['skipped']);
        $this->assertSame('??????', $this->storedName(1));
        $this->assertSame('ผู้ใช้แก้เอง', $this->storedName(2));
    }

    public function testDumpEscapesDecodeToRealControlCharacters(): void
    {
        $values = parseSqlTupleValues("('a\\r\\nb\\tc','d\\\\n')");

        $this->assertSame(["a\r\nb\tc", 'd\\n'], $values);
    }

    public function testRepairWithoutAUsableCleanValueIsRefused(): void
    {
        $good = $this->repair('2', '????????', 'คง');
        $noClean = $this->repair('1', '??????', 'x');
        unset($noClean['clean']);
        $bad = [
            $noClean,
            ['clean' => null] + $this->repair('1', '??????', 'x'),
            $this->repair('1', '??????', ''),
            $this->repair('1', '??????', '????'),
        ];
        foreach ($bad as $decision) {
            $this->assertRefused([$good, $decision]);
        }
    }

    public function testTheSameCellTwiceIsRefused(): void
    {
        $this->assertRefused([$this->repair('1', '??????', 'กข'), $this->repair('1', '??????', 'คง')]);
    }

    public function testMalformedJournalIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        rollbackThaiRepair($this->pdo, [['table' => 'organizations', 'id' => '1', 'column' => 'name_th']], true);
    }

    public function testCommandLineAcceptsOnlyExactOptions(): void
    {
        $this->assertSame(['execute' => true, 'plan' => 'p.json'], parseThaiRepairArgs(['--execute', '--plan=p.json']));
        foreach (['--execute=no', '--exceute', 'plan.json', '--plan='] as $argument) {
            try {
                parseThaiRepairArgs([$argument]);
                $this->fail("accepted {$argument}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($argument, $e->getMessage());
            }
        }
    }

    public function testWhitespaceInsideDumpStringsSurvives(): void
    {
        $this->assertSame(["abc\r\n", 'x ', '5'], parseSqlTupleValues("('abc\\r\\n', 'x ' , 5 )"));
        $this->assertSame([' x', 'y '], parseSqlTupleValues("(' x', 'y ')"));
        $this->assertSame(' y ', sqlTokenValue(parseSqlTupleValues("(1, ' y ')")[1]));
    }

    /** @param list<array<string,mixed>> $decisions */
    private function assertRefused(array $decisions): void
    {
        try {
            applyThaiRepair($this->pdo, $decisions, true, static function (): void {
            });
            $this->fail('expected the plan to be refused');
        } catch (RuntimeException) {
            $this->assertSame('??????', $this->storedName(1));
            $this->assertSame('????????', $this->storedName(2));
        }
    }

    /** @return array<string,string> */
    private function repair(string $id, string $corrupt, string $clean): array
    {
        return [
            'table' => 'organizations', 'id' => $id, 'column' => 'name_th',
            'corrupt' => $corrupt, 'clean' => $clean, 'action' => 'repair',
        ];
    }

    private function storedName(int $id): string
    {
        return (string) $this->pdo->query("SELECT name_th FROM organizations WHERE id = {$id}")->fetchColumn();
    }
}
