<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Dtos\SaveCapitalItemsDto;
use App\Services\BudgetExpenseTypeService;
use App\Services\BudgetSnapshotService;
use App\Services\CapitalItemService;
use PHPUnit\Framework\TestCase;

/**
 * Items an admin counts as capital spending for a year, and the integrated plans.
 *
 * Owner 1 holds 1,000 of operations: a group ค่าใช้สอย of 700 with maintenance (400) and
 * car rental (300) inside, and materials (300). Owner 2 holds 200 of operations.
 */
final class CapitalItemTest extends TestCase
{
    use BudgetSnapshotFixture;

    private const FISCAL_YEAR = 2569;
    private const JULY = '2026-07-31';
    private const AUGUST = '2026-08-31';
    private const OPERATIONS = 2;
    private const INVESTMENT = 3;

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
            'CREATE TABLE expense_types (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, expenditure_nature TEXT)',
            "INSERT INTO expense_types VALUES (2, 'ET-57d1', 'งบดำเนินงาน', 'recurring'), (3, 'ET-914f', 'งบลงทุน', 'capital')",
            'CREATE TABLE budget_snapshot_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, import_batch_id TEXT,
                grain_key TEXT, imported_json TEXT, prior_json TEXT, created_at TEXT)',
            'CREATE TABLE capital_line_items (id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER,
                organization_id INTEGER, expense_type_id INTEGER, line_name TEXT, created_by INTEGER)',
            'CREATE TABLE report_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_by INTEGER)',
        ] as $sql) {
            $pdo->exec($sql);
        }
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    /** @param array<string,mixed> $extra @return array<string,mixed> */
    private function row(int $ownerId, float $budget, float $used, array $extra = [], string $date = self::AUGUST): array
    {
        return $extra + [
            'organization_id' => $ownerId, 'fiscal_year' => self::FISCAL_YEAR, 'snapshot_scope' => 'org_total',
            'snapshot_date' => $date, 'allocated_pba' => $budget, 'allocated_received' => $budget,
            'net_budget' => $budget, 'disbursed' => $used, 'remaining' => $budget - $used,
        ];
    }

    /** @return array<string,mixed> */
    private function line(int $ownerId, ?int $typeId, string $name, float $budget, float $used, string $group = ''): array
    {
        return $this->row($ownerId, $budget, $used, [
            'snapshot_scope' => 'report_line', 'expense_type_id' => $typeId, 'line_name' => $name, 'line_group' => $group,
        ]);
    }

    /** @return list<array<string,mixed>> */
    private function report(): array
    {
        $type = static fn (int $typeId): array => ['snapshot_scope' => 'expense_type', 'expense_type_id' => $typeId];

        return [
            $this->row(1, 1500, 900),
            $this->row(1, 1000, 700, $type(self::OPERATIONS)),
            $this->row(1, 500, 200, $type(self::INVESTMENT)),
            $this->line(1, self::OPERATIONS, 'ค่าใช้สอย', 700, 600),
            $this->line(1, self::OPERATIONS, 'ค่าบำรุงรักษา ระบบ', 400, 390, 'ค่าใช้สอย'),
            $this->line(1, self::OPERATIONS, 'ค่าเช่ารถ', 300, 210, 'ค่าใช้สอย'),
            $this->line(1, self::OPERATIONS, 'ค่าวัสดุ', 300, 100),
            $this->line(1, null, 'แผนงานบูรณาการรัฐบาลดิจิทัล', 400, 390),
            $this->row(2, 200, 50),
            $this->row(2, 200, 50, $type(self::OPERATIONS)),
            $this->line(2, self::OPERATIONS, 'ค่าวัสดุ', 200, 50),
            $this->line(2, null, 'แผนงานบูรณาการ รัฐบาลดิจิทัล', 100, 20),
            $this->line(2, null, 'แผนงานบูรณาการท่องเที่ยว', 50, 0),
        ];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private function import(array $rows): array
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => $rows]);
        $this->assertSame([], $dto->validate());

        return (new BudgetSnapshotService())->import($dto->rows, false);
    }

    /** @param list<array{0:int,1:string}> $items @return array<string,string> */
    private function save(array $items, int|float|string|null $planCapital = null): array
    {
        $dto = SaveCapitalItemsDto::fromArray([
            'fiscal_year' => self::FISCAL_YEAR,
            'plan_capital' => $planCapital,
            'items' => array_map(static fn (array $item): array => [
                'organization_id' => $item[0], 'expense_type_id' => self::OPERATIONS, 'line_name' => $item[1],
            ], $items),
        ]);
        $this->assertSame([], $dto->validate());

        return (new CapitalItemService())->save($dto, 7);
    }

    /** @param list<int>|null $orgIds @return array<string,mixed> */
    private function breakdown(?array $orgIds = null): array
    {
        return (new BudgetExpenseTypeService())->breakdown(self::FISCAL_YEAR, $orgIds);
    }

    /** @param array<string,mixed> $breakdown @return list<array<int,mixed>> */
    private function types(array $breakdown): array
    {
        return array_map(static fn (array $t): array => [
            $t['name'], $t['nature'], $t['is_by_item'], $t['allocated_pba'], $t['total_used'],
        ], $breakdown['types']);
    }

    public function test_type_counts_as_a_whole_until_items_are_chosen(): void
    {
        $this->import($this->report());

        $breakdown = $this->breakdown();

        $this->assertSame([
            ['งบดำเนินงาน', 'recurring', false, 1200.0, 750.0],
            ['งบลงทุน', 'capital', false, 500.0, 200.0],
        ], $this->types($breakdown));
        $this->assertSame(['is_configured' => false, 'missing' => 0], $breakdown['capital_items']);
        $this->assertNull($breakdown['unspecified']);
    }

    public function test_chosen_items_move_to_capital_and_the_total_stays(): void
    {
        $this->import($this->report());

        $this->assertSame([], $this->save([[1, 'ค่าบำรุงรักษา ระบบ']], 900));
        $breakdown = $this->breakdown();

        $this->assertSame([
            ['งบดำเนินงาน', 'recurring', false, 800.0, 360.0],
            ['งบดำเนินงาน', 'capital', true, 400.0, 390.0],
            ['งบลงทุน', 'capital', false, 500.0, 200.0],
        ], $this->types($breakdown));
        $this->assertSame(['is_configured' => true, 'missing' => 0], $breakdown['capital_items']);
        $this->assertNull($breakdown['unspecified']);
        // A unit without a chosen item keeps one row, and nothing of it is missing.
        $this->assertSame([['งบดำเนินงาน', 'recurring', false, 200.0, 50.0]], array_slice($this->types($this->breakdown([2])), 0, 1));
        $this->assertSame(['is_configured' => true, 'missing' => 0], $this->breakdown([2])['capital_items']);
    }

    public function test_a_later_report_needs_no_new_choice_even_with_other_spaces(): void
    {
        $this->import(array_map(static fn (array $row): array => ['snapshot_date' => self::JULY] + $row, $this->report()));
        $this->save([[1, 'ค่าบำรุงรักษา ระบบ']]);
        $august = $this->report();
        $august[4] = $this->line(1, self::OPERATIONS, 'ค่าบำรุง รักษาระบบ', 400, 395, 'ค่าใช้สอย');
        $this->import($august);

        $this->assertSame(['งบดำเนินงาน', 'capital', true, 400.0, 395.0], $this->types($this->breakdown())[1]);

        Database::query("DELETE FROM budget_monthly_snapshots WHERE line_name = 'ค่าบำรุง รักษาระบบ'");
        $this->assertSame(['is_configured' => true, 'missing' => 1], $this->breakdown()['capital_items']);
        $missing = array_filter(
            (new CapitalItemService())->settings(self::FISCAL_YEAR)['items'],
            static fn (array $item): bool => $item['is_missing']
        );
        $this->assertSame([['ค่าบำรุงรักษา ระบบ', true]], array_values(array_map(
            static fn (array $item): array => [$item['line_name'], $item['is_capital']],
            $missing
        )));
        // It can be saved again or dropped, not lost without a word.
        $this->assertSame([], $this->save([[1, 'ค่าบำรุงรักษา ระบบ']]));
    }

    public function test_settings_page_gets_the_items_and_the_control_total(): void
    {
        $this->import($this->report());
        $this->save([[1, 'ค่าใช้สอย'], [2, 'ค่าวัสดุ']], '1400.50');

        $settings = (new CapitalItemService())->settings(self::FISCAL_YEAR);

        $this->assertSame([1400.5, 1700.0, 500.0], [
            $settings['plan_capital'], $settings['act_budget'], $settings['capital_types'],
        ]);
        $this->assertCount(5, $settings['items']);
        $this->assertSame(['ค่าใช้สอย', 'ค่าวัสดุ'], array_column(array_filter($settings['items'], static fn (array $i): bool => $i['is_capital']), 'line_name'));
        $maintenance = $settings['items'][1];
        $this->assertSame($settings['items'][0]['key'], $maintenance['group_key']);
        $this->assertSame(['กองหนึ่ง', 'งบดำเนินงาน', 400.0, false], [
            $maintenance['organization_name'], $maintenance['expense_type_name'],
            $maintenance['allocated_pba'], $maintenance['is_capital'],
        ]);
    }

    public function test_an_item_inside_a_chosen_group_is_refused(): void
    {
        $this->import($this->report());

        $this->assertSame(['items'], array_keys($this->save([[1, 'ค่าเช่ารถ'], [1, 'ค่าใช้สอย']])));
        $this->assertSame(['items'], array_keys($this->save([[1, 'ไม่มีรายการนี้']])));
        $this->assertSame([], (new CapitalItemService())->chosen(self::FISCAL_YEAR, [], null)['lines']);
        $this->assertFalse($this->breakdown()['capital_items']['is_configured']);
    }

    public function test_saving_replaces_the_choices_of_that_year_only(): void
    {
        $this->import($this->report());
        Database::query("INSERT INTO capital_line_items (fiscal_year, organization_id, expense_type_id, line_name) VALUES (2568, 1, 2, 'ค่าใช้สอย')");

        $this->save([[1, 'ค่าเช่ารถ'], [1, 'ค่าเช่า รถ'], [1, 'ค่าวัสดุ']], 5);
        $this->save([[1, 'ค่าวัสดุ']]);

        $rows = Database::query('SELECT fiscal_year, line_name, created_by FROM capital_line_items ORDER BY fiscal_year');
        $this->assertSame([[2568, 'ค่าใช้สอย', null], [2569, 'ค่าวัสดุ', 7]], array_map(
            static fn (array $row): array => [$row['fiscal_year'], $row['line_name'], $row['created_by']],
            $rows
        ));
        $this->assertNull((new CapitalItemService())->planCapital(self::FISCAL_YEAR));
    }

    public function test_integrated_plans_are_shown_beside_the_types_not_added(): void
    {
        $this->import($this->report());

        $integrated = $this->breakdown()['integrated'];

        $this->assertSame([550.0, 410.0], [$integrated['allocated_pba'], $integrated['total_used']]);
        $this->assertSame([
            ['แผนงานบูรณาการรัฐบาลดิจิทัล', 500.0, 410.0], ['แผนงานบูรณาการท่องเที่ยว', 50.0, 0.0],
        ], array_map(static fn (array $p): array => [$p['name'], $p['allocated_pba'], $p['total_used']], $integrated['plans']));
        $this->assertSame([1700.0, 950.0], array_values(array_intersect_key(
            (new BudgetSnapshotService())->summary(self::FISCAL_YEAR, null), ['total_budget' => 1, 'total_used' => 1]
        )));
        Database::query('DELETE FROM budget_monthly_snapshots WHERE expense_type_id IS NULL AND line_name IS NOT NULL');
        $this->assertNull($this->breakdown()['integrated']);
    }

    public function test_a_corrected_group_name_is_written_even_when_no_amount_changed(): void
    {
        $this->import([$this->row(1, 700, 0), $this->line(1, self::OPERATIONS, 'ค่าเช่ารถ', 300, 210, 'ค่าใช้สอย')]);
        $corrected = [$this->row(1, 700, 0), $this->line(1, self::OPERATIONS, 'ค่าเช่ารถ', 300, 210, 'ค่าตอบแทน')];

        $result = $this->import($corrected);

        $this->assertSame([0, 1], [$result['inserted'], $result['updated']]);
        $group = static fn (): string => (string) Database::queryOne(
            "SELECT line_group FROM budget_monthly_snapshots WHERE line_name = 'ค่าเช่ารถ'"
        )['line_group'];
        $this->assertSame('ค่าตอบแทน', $group());
        $this->assertTrue($this->import($corrected)['unchanged']);
        (new BudgetSnapshotService())->rollbackBatch((string) $result['batch_id']);
        $this->assertSame('ค่าใช้สอย', $group());
    }

    public function test_line_rows_are_validated(): void
    {
        $valid = $this->line(1, self::OPERATIONS, 'ค่าวัสดุ', 10, 0);
        $this->assertSame([], ImportBudgetSnapshotDto::fromArray(['rows' => [$valid]])->validate());
        foreach ([
            'line_name' => ['line_name' => ' '],
            'line_group' => ['line_group' => str_repeat('ก', 256)],
            'plan_id' => ['plan_id' => 1],
        ] as $field => $override) {
            $errors = ImportBudgetSnapshotDto::fromArray(['rows' => [array_merge($valid, $override)]])->validate();
            $this->assertArrayHasKey("rows.0.{$field}", $errors);
        }
        $this->assertArrayHasKey('rows.0.line_name', ImportBudgetSnapshotDto::fromArray(
            ['rows' => [$this->row(1, 10, 0, ['line_name' => 'ค่าวัสดุ'])]]
        )->validate());
    }

    public function test_request_is_validated(): void
    {
        $valid = ['fiscal_year' => self::FISCAL_YEAR, 'plan_capital' => null, 'items' => []];
        $this->assertSame([], SaveCapitalItemsDto::fromArray($valid)->validate());
        $item = ['organization_id' => 1, 'expense_type_id' => 2, 'line_name' => 'ก'];
        foreach ([
            ['fiscal_year', ['fiscal_year' => 2026]],
            ['plan_capital', ['plan_capital' => -1]],
            ['plan_capital', ['plan_capital' => ['1']]],
            ['plan_capital', ['plan_capital' => true]],
            ['items', ['items' => null]],
            ['items', ['items' => ['x']]],
            ['items', ['items' => [['line_name' => ''] + $item]]],
            ['items', ['items' => [['organization_id' => '1'] + $item]]],
        ] as [$field, $override]) {
            $this->assertSame([$field], array_keys(SaveCapitalItemsDto::fromArray($override + $valid)->validate()));
        }
    }
}
