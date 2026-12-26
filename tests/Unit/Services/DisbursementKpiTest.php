<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Dtos\SaveDisbursementKpiDto;
use App\Services\BudgetSnapshotService;
use App\Services\DisbursementKpiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The OCSC disbursement KPI: targets per year, and the scores of both rounds. */
final class DisbursementKpiTest extends TestCase
{
    use BudgetSnapshotFixture;

    private const FISCAL_YEAR = 2569;
    private const MARCH = '2026-03-23';
    private const JULY = '2026-07-31';

    protected function setUp(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($pdo);
        $this->createBudgetMonthlySnapshotsTable($pdo);
        foreach ([
            'CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT, is_active INTEGER DEFAULT 1)',
            "INSERT INTO organizations (id, name_th) VALUES (1, 'กองหนึ่ง'), (2, 'กองสอง')",
            'CREATE TABLE plans (id INTEGER PRIMARY KEY)',
            'CREATE TABLE projects (id INTEGER PRIMARY KEY)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_items (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_types (id INTEGER PRIMARY KEY)',
            'CREATE TABLE budget_snapshot_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, import_batch_id TEXT,
                grain_key TEXT, imported_json TEXT, prior_json TEXT, created_at TEXT)',
            'CREATE TABLE report_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_by INTEGER)',
        ] as $sql) {
            $pdo->exec($sql);
        }
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function report(
        string $date,
        float $act,
        float $paid,
        float $po,
        float $returned = 0,
        float $pending = 0,
        int $ownerId = 1,
        int $year = self::FISCAL_YEAR,
    ): void {
        $net = $act + $returned;
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => [[
            'organization_id' => $ownerId, 'fiscal_year' => $year, 'snapshot_scope' => 'org_total',
            'snapshot_date' => $date, 'allocated_pba' => $act, 'allocated_received' => $act,
            'act_returned' => $returned, 'net_budget' => $net, 'disbursed' => $paid, 'pending' => $pending,
            'po_commitment' => $po, 'remaining' => $net - $paid - $pending - $po,
        ]]]);
        $this->assertSame([], $dto->validate());
        (new BudgetSnapshotService())->import($dto->rows, false);
    }

    /** @param array<string,mixed> $changes */
    private function save(array $changes = []): void
    {
        $dto = SaveDisbursementKpiDto::fromArray($changes + [
            'fiscal_year' => self::FISCAL_YEAR,
            'spending' => [38, 61, 81, 100],
            'disbursement' => [33, 55, 76, 93],
            'deduct_act_returned' => false,
        ]);
        $this->assertSame([], $dto->validate());
        (new DisbursementKpiService())->save($dto, 7);
    }

    /** @param list<int>|null $orgIds @return array<string,mixed> */
    private function kpi(?array $orgIds = null, int $year = self::FISCAL_YEAR): array
    {
        return (new DisbursementKpiService())->result($year, $orgIds);
    }

    /** @return array<string,array<string,mixed>> indicator key => score of the given round */
    private function scores(int $round, ?array $orgIds = null): array
    {
        $rounds = array_column($this->kpi($orgIds)['rounds'], null, 'round');

        return array_column($rounds[$round]['indicators'], null, 'key');
    }

    public function testScoresTheFirstRoundAgainstTheActBudgetWithoutPendingMoney(): void
    {
        $this->report(self::MARCH, 1000, 440, 115, 0, 30);

        $this->assertSame([1], array_column($this->kpi()['rounds'], 'round'));
        $scores = $this->scores(1);
        $this->assertSame(55.5, $scores['spending']['percent']);
        $this->assertSame(4.04, $scores['spending']['level']);
        $this->assertSame([38.0, 43.75, 49.5, 55.25, 61.0], $scores['spending']['targets']);
        $this->assertSame(3.0, $scores['disbursement']['level']);
        $this->assertSame([33.0, 38.5, 44.0, 49.5, 55.0], $scores['disbursement']['targets']);
        $this->assertSame(0.0, $scores['disbursement']['to_level_1']);
        $this->assertSame(110.0, $scores['disbursement']['to_level_5']);
    }

    public function testKeepsTheFirstRoundAfterTheSecondHasStarted(): void
    {
        $this->report(self::MARCH, 1000, 330, 50);
        $this->report(self::JULY, 1000, 700, 110);

        $rounds = $this->kpi()['rounds'];
        $this->assertSame([1, 2], array_column($rounds, 'round'));
        $this->assertSame([self::MARCH, self::JULY], array_column($rounds, 'as_of_date'));
        $this->assertSame(1.0, $this->scores(1)['disbursement']['level']);
        $this->assertSame(1.0, $this->scores(2)['spending']['level']);
    }

    public function testTheLastOfMarchIsStillTheFirstRound(): void
    {
        $this->report('2026-03-31', 1000, 330, 50);
        $this->assertSame([1], array_column($this->kpi()['rounds'], 'round'));

        $this->report('2026-04-01', 1000, 340, 50);
        $this->assertSame(
            [1 => '2026-03-31', 2 => '2026-04-01'],
            array_column($this->kpi()['rounds'], 'as_of_date', 'round')
        );
    }

    public function testAYearFirstReportedAfterMarchHasOnlyTheSecondRound(): void
    {
        $this->report(self::JULY, 1000, 700, 110);

        $this->assertSame([2], array_column($this->kpi()['rounds'], 'round'));
    }

    public function testGivesNothingBelowLevelOneAndNoMoreThanFive(): void
    {
        $this->report(self::JULY, 1000, 759.99, 300);

        $scores = $this->scores(2);
        $this->assertSame(0.0, $scores['disbursement']['level']);
        $this->assertSame(0.01, $scores['disbursement']['to_level_1']);
        $this->assertSame(5.0, $scores['spending']['level']);
        $this->assertSame(0.0, $scores['spending']['to_level_5']);
    }

    /** 1.65 / 5 * 100 is just under 33 as a float. */
    public function testCountsATargetThatIsMetExactly(): void
    {
        $this->report(self::MARCH, 5, 1.65, 0);

        $this->assertLessThan(33, 1.65 / 5 * 100);
        $this->assertSame(1.0, $this->scores(1)['disbursement']['level']);
    }

    public function testTheYearDecidesWhetherReturnedMoneyLeavesTheBudget(): void
    {
        $this->report(self::JULY, 1000, 720, 100, -100);

        $this->assertSame(0.0, $this->scores(2)['disbursement']['level']);
        $this->assertSame(1000.0, $this->kpi()['rounds'][0]['base']);

        $this->save(['deduct_act_returned' => true]);

        $this->assertSame(80.0, $this->scores(2)['disbursement']['percent']);
        $this->assertSame(1.94, $this->scores(2)['disbursement']['level']);
        $this->assertSame(900.0, $this->kpi()['rounds'][0]['base']);
        $this->assertFalse($this->kpi(null, 2570)['deduct_act_returned']);
    }

    public function testCountsOnlyTheOwnersTheCallerMaySee(): void
    {
        $this->report(self::MARCH, 1000, 550, 0);
        $this->report(self::MARCH, 1000, 0, 0, 0, 0, 2);

        $this->assertSame(27.5, $this->scores(1)['disbursement']['percent']);
        $this->assertSame(55.0, $this->scores(1, [1])['disbursement']['percent']);
        $this->assertSame([], $this->kpi([])['rounds']);
    }

    public function testUsesThePublishedTargetsUntilAnAdminSavesOthers(): void
    {
        $this->report(self::JULY, 1000, 700, 0, -100);
        $service = new DisbursementKpiService();

        $before = $service->settings(self::FISCAL_YEAR);
        $this->assertSame([33.0, 55.0, 76.0, 93.0], $before['disbursement']);
        $this->assertFalse($before['is_saved']);
        $this->assertStringContainsString('ว 1 ', (string) $before['source']);
        $this->assertSame([1000.0, -100.0, self::JULY], [$before['act_budget'], $before['act_returned'], $before['as_of_date']]);
        $this->assertSame([39.0, 58.0, 80.0, 93.0], $service->settings(2570)['disbursement']);

        $this->save(['disbursement' => [30, 50.25, 70, 90]]);

        $after = $service->settings(self::FISCAL_YEAR);
        $this->assertSame([30.0, 50.25, 70.0, 90.0], $after['disbursement']);
        $this->assertTrue($after['is_saved']);
        $this->assertSame(1.0, $this->scores(2)['disbursement']['level']);
    }

    public function testAYearWithoutTargetsHasNoScore(): void
    {
        $this->report('2024-12-31', 1000, 500, 0, 0, 0, 1, 2568);

        $result = $this->kpi(null, 2568);
        $this->assertFalse($result['is_configured']);
        $this->assertSame([], $result['rounds']);
        $this->assertNull((new DisbursementKpiService())->settings(2568)['spending']);
    }

    public function testAnOwnerWithoutAnActBudgetHasNoScore(): void
    {
        $this->report(self::MARCH, 0, 0, 0);

        $result = $this->kpi();
        $this->assertTrue($result['is_configured']);
        $this->assertSame([], $result['rounds']);
    }

    /** @param array<string,mixed> $changes */
    #[DataProvider('invalidSettings')]
    public function testRefusesSettingsThatCannotBeScored(string $field, array $changes): void
    {
        $dto = SaveDisbursementKpiDto::fromArray($changes + [
            'fiscal_year' => self::FISCAL_YEAR, 'spending' => [38, 61, 81, 100],
            'disbursement' => [33, 55, 76, 93], 'deduct_act_returned' => false,
        ]);

        $this->assertSame([$field], array_keys($dto->validate()));
    }

    /** @return array<string,array{0:string,1:array<string,mixed>}> */
    public static function invalidSettings(): array
    {
        return [
            'year' => ['fiscal_year', ['fiscal_year' => 0]],
            'three quarters' => ['spending', ['spending' => [38, 61, 81]]],
            'missing quarter' => ['spending', ['spending' => [38, null, 81, 100]]],
            'over 100' => ['spending', ['spending' => [38, 61, 81, 100.01]]],
            'falling' => ['disbursement', ['disbursement' => [33, 55, 54, 93]]],
            'no width' => ['disbursement', ['disbursement' => [33, 33, 76, 93]]],
            'zero' => ['disbursement', ['disbursement' => [0, 55, 76, 93]]],
            'negative' => ['disbursement', ['disbursement' => [-1, 55, 76, 93]]],
            'three decimals' => ['disbursement', ['disbursement' => [33.125, 55, 76, 93]]],
            'bool' => ['disbursement', ['disbursement' => [true, 55, 76, 93]]],
            'keyed' => ['spending', ['spending' => ['a' => 38, 'b' => 61, 'c' => 81, 'd' => 100]]],
            'no answer on returned money' => ['deduct_act_returned', ['deduct_act_returned' => null]],
        ];
    }
}
