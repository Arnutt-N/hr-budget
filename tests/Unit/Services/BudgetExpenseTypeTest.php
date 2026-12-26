<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Services\BudgetExpenseTypeService;
use App\Services\BudgetSnapshotService;
use App\Services\DashboardService;
use PHPUnit\Framework\TestCase;

/**
 * The split of a report by expense type: importing it, and reading it next to the
 * headline figures it repeats.
 *
 * Organizations: 1 = owner with an office, 2 = another owner, 3 = closed owner, 11 = office.
 */
final class BudgetExpenseTypeTest extends TestCase
{
    use BudgetSnapshotFixture;

    private const FISCAL_YEAR = 2569;
    private const JULY = '2026-07-31';
    private const AUGUST = '2026-08-31';
    private const PERSONNEL = 1;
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
            'INSERT INTO organizations (id, is_active) VALUES (1, 1), (2, 1), (3, 0), (11, 1)',
            'CREATE TABLE plans (id INTEGER PRIMARY KEY)',
            'CREATE TABLE projects (id INTEGER PRIMARY KEY)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_items (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_types (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, expenditure_nature TEXT)',
            "INSERT INTO expense_types VALUES (3, 'ET-914f', 'งบลงทุน', 'capital'), (1, 'ET-dda6', 'งบบุคลากร', 'recurring'),
                (2, 'ET-57d1', 'งบดำเนินงาน', 'recurring'), (6, 'ET-552e', 'หมวดย่อย', 'capital')",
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

    /** @param array<string,int|float|string|null> $values @return array<string,mixed> */
    private function row(string $date, ?int $organizationId, array $values): array
    {
        $net = ($values['allocated_received'] ?? 0) + ($values['act_returned'] ?? 0) + ($values['transfer'] ?? 0);

        return $values + [
            'organization_id' => $organizationId, 'fiscal_year' => self::FISCAL_YEAR, 'snapshot_scope' => 'org_total',
            'snapshot_date' => $date, 'net_budget' => $net,
            'remaining' => $net - ($values['disbursed'] ?? 0) - ($values['po_commitment'] ?? 0),
        ];
    }

    /** @param array<string,int|float|string|null> $values @return array<string,mixed> */
    private function type(string $date, int $ownerId, int $typeId, array $values): array
    {
        return $this->row($date, $ownerId, $values + ['snapshot_scope' => 'expense_type', 'expense_type_id' => $typeId]);
    }

    /** Owner 1 holds 1,000 and moved 400 of it to an office. @return list<array<string,mixed>> */
    private function report(string $date = self::AUGUST): array
    {
        return [
            $this->row($date, 1, ['allocated_pba' => 1200, 'allocated_received' => 1000, 'transfer' => -400, 'disbursed' => 200]),
            $this->row($date, 11, ['transfer' => 300, 'disbursed' => 150, 'snapshot_scope' => 'transfer_recipient',
                'holder_organization_id' => 1, 'transfer_channel' => 'allocate']),
            $this->row($date, null, ['transfer' => 100, 'disbursed' => 10, 'snapshot_scope' => 'transfer_recipient',
                'holder_organization_id' => 1, 'transfer_channel' => 'on_behalf']),
            $this->type($date, 1, self::OPERATIONS, ['allocated_pba' => 900, 'allocated_received' => 700, 'transfer' => -50, 'disbursed' => 360]),
            $this->type($date, 1, self::INVESTMENT, ['allocated_pba' => 300, 'allocated_received' => 300, 'transfer' => 50]),
        ];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private function import(array $rows, bool $dryRun = false): array
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => $rows]);
        $this->assertSame([], $dto->validate());

        return (new BudgetSnapshotService())->import($dto->rows, $dryRun);
    }

    /** @param list<int>|null $orgIds @return array<string,mixed> */
    private function breakdown(?array $orgIds = null): array
    {
        return (new BudgetExpenseTypeService())->breakdown(self::FISCAL_YEAR, $orgIds);
    }

    /** @param array<string,mixed> $breakdown @return array<string,array<int,float>> */
    private function byName(array $breakdown): array
    {
        return array_map(
            static fn (array $t): array => [$t['allocated_pba'], $t['total_budget'], $t['total_used'], $t['remaining']],
            array_column($breakdown['types'], null, 'name')
        );
    }

    public function test_every_type_of_the_act_is_listed_in_plan_order_with_its_nature(): void
    {
        $this->import($this->report());

        $breakdown = $this->breakdown();

        $this->assertSame([
            'งบบุคลากร' => [0.0, 0.0, 0.0, 0.0],
            'งบดำเนินงาน' => [900.0, 650.0, 360.0, 290.0],
            'งบลงทุน' => [300.0, 350.0, 0.0, 350.0],
        ], $this->byName($breakdown));
        $this->assertSame(['recurring', 'recurring', 'capital'], array_column($breakdown['types'], 'nature'));
        $this->assertSame([55.4, null], [$breakdown['types'][1]['used_percent'], $breakdown['unspecified']]);
        $this->assertSame(['snapshot', self::AUGUST], [$breakdown['data_source'], $breakdown['as_of_date']]);
    }

    public function test_split_does_not_change_the_headline_figures(): void
    {
        $service = new BudgetSnapshotService();
        $this->import(array_slice($this->report(), 0, 3));
        $before = [$service->summary(self::FISCAL_YEAR, null), $service->monthlySeries(self::FISCAL_YEAR, null)];

        $this->import($this->report());

        $this->assertSame($before, [$service->summary(self::FISCAL_YEAR, null), $service->monthlySeries(self::FISCAL_YEAR, null)]);
        $this->assertSame([1000.0, 360.0], [$before[0]['total_budget'], $before[0]['total_used']]);
    }

    public function test_summary_tells_how_much_was_moved_to_other_units(): void
    {
        $this->import([...$this->report(), $this->row(self::AUGUST, 2, ['allocated_received' => 80])]);
        $moved = static fn (?array $orgIds): array => array_intersect_key(
            (new DashboardService())->summary(self::FISCAL_YEAR, $orgIds),
            ['moved_allocate' => true, 'moved_on_behalf' => true]
        );

        $this->assertSame(['moved_allocate' => 300.0, 'moved_on_behalf' => 100.0], $moved(null));
        $this->assertSame(['moved_allocate' => 0.0, 'moved_on_behalf' => 0.0], $moved([2]));
    }

    public function test_money_without_a_type_is_shown_apart(): void
    {
        $this->import([...$this->report(), $this->row(self::AUGUST, 2, ['allocated_received' => 80, 'po_commitment' => 30])]);

        $breakdown = $this->breakdown();

        $this->assertSame(
            ['allocated_pba' => 0.0, 'total_budget' => 80.0, 'total_used' => 30.0, 'remaining' => 50.0, 'used_percent' => 37.5],
            $breakdown['unspecified']
        );
        $this->assertSame([], $this->breakdown([2])['types']);
        $this->assertNull($this->breakdown([1])['unspecified']);
    }

    public function test_split_of_an_older_report_does_not_stand_in_for_the_latest_one(): void
    {
        $this->import($this->report(self::JULY));
        $this->import(array_slice($this->report(), 0, 3));

        $this->assertSame([], $this->breakdown()['types']);
    }

    public function test_closed_owner_is_left_out_like_in_the_headline(): void
    {
        $this->import([
            ...$this->report(),
            $this->row(self::AUGUST, 3, ['allocated_received' => 70]),
            $this->type(self::AUGUST, 3, self::PERSONNEL, ['allocated_received' => 70]),
        ]);

        $this->assertSame(0.0, $this->byName($this->breakdown())['งบบุคลากร'][1]);
        $this->assertNull($this->breakdown()['unspecified']);
    }

    public function test_year_without_reports_has_no_split(): void
    {
        $breakdown = $this->breakdown();

        $this->assertSame(['tracking', [], null], [$breakdown['data_source'], $breakdown['types'], $breakdown['unspecified']]);
        $this->import($this->report());
        $this->assertSame([], (new BudgetExpenseTypeService())->breakdown(self::FISCAL_YEAR, null, 'tracking')['types']);
    }

    public function test_split_needs_the_owners_row_and_may_not_stay_behind(): void
    {
        $this->assertSame(
            ['organization_id'],
            array_values(array_unique(array_column($this->import(array_slice($this->report(), 3), true)['errors'], 'field')))
        );

        $this->import($this->report());
        $this->assertTrue($this->import($this->report())['unchanged']);
        $withoutOneType = array_slice($this->report(), 0, 4);
        $this->assertSame(['snapshot_date'], array_column($this->import($withoutOneType)['errors'], 'field'));
    }

    public function test_type_rows_are_validated(): void
    {
        $valid = $this->type(self::AUGUST, 1, self::OPERATIONS, ['allocated_received' => 10]);
        $this->assertSame([], ImportBudgetSnapshotDto::fromArray(['rows' => [$valid]])->validate());
        foreach ([
            'expense_type_id' => ['expense_type_id' => null],
            'plan_id' => ['plan_id' => 1],
            'expense_item_id' => ['expense_item_id' => 1],
            'holder_organization_id' => ['holder_organization_id' => 2],
        ] as $field => $override) {
            $errors = ImportBudgetSnapshotDto::fromArray(['rows' => [array_merge($valid, $override)]])->validate();
            $this->assertArrayHasKey("rows.0.{$field}", $errors);
        }
        $this->assertArrayHasKey('rows.0.expense_type_id', ImportBudgetSnapshotDto::fromArray(
            ['rows' => [['snapshot_scope' => 'org_total'] + $valid]]
        )->validate());
    }
}
