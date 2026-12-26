<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Repositories\ReportSettingRepository;
use App\Services\BudgetExecutionService;
use App\Services\BudgetSnapshotService;
use PHPUnit\Framework\TestCase;

/**
 * Money a unit moves to provincial offices: importing it, reading it by owner and by
 * spender, and the default view an admin sets.
 *
 * Organizations: 1 = owner with offices, 2 = another owner, 11 and 12 = offices.
 */
final class BudgetSnapshotTransferTest extends TestCase
{
    use BudgetSnapshotFixture;

    private const FISCAL_YEAR = 2569;
    private const JULY = '2026-07-31';
    private const AUGUST = '2026-08-31';

    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        foreach ([
            'CREATE TABLE organizations (id INTEGER PRIMARY KEY, name_th TEXT, is_active INTEGER DEFAULT 1)',
            "INSERT INTO organizations (id, name_th) VALUES (1, 'กองเจ้าของงบ'), (2, 'กองอื่น'), (11, 'สยจ.ก'), (12, 'สยจ.ข')",
            'CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY, project_id INTEGER, name_th TEXT)',
            'CREATE TABLE plans (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_types (id INTEGER PRIMARY KEY)',
            'CREATE TABLE expense_items (id INTEGER PRIMARY KEY)',
            'CREATE TABLE disbursement_sessions (id INTEGER PRIMARY KEY, organization_id INTEGER, fiscal_year INTEGER, record_month INTEGER)',
            'CREATE TABLE disbursement_records (id INTEGER PRIMARY KEY, session_id INTEGER, activity_id INTEGER)',
            'CREATE TABLE budget_trackings (id INTEGER PRIMARY KEY, disbursement_record_id INTEGER, allocated REAL,
                transfer REAL, disbursed REAL, po REAL, pending REAL)',
            'CREATE TABLE budget_snapshot_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, import_batch_id TEXT,
                grain_key TEXT, imported_json TEXT, prior_json TEXT, created_at TEXT)',
            'CREATE TABLE report_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_by INTEGER)',
        ] as $sql) {
            $this->pdo->exec($sql);
        }
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    /**
     * One report: owner 1 has 1,000, returned 100 and moved 400 to its offices.
     *
     * @return list<array<string,mixed>>
     */
    private function report(string $date = self::AUGUST, float $officeSpent = 150.0): array
    {
        return [
            $this->row($date, 1, ['allocated_pba' => 1000, 'allocated_received' => 1000,
                'act_returned' => -100, 'transfer' => -400, 'disbursed' => 200]),
            $this->row($date, 2, ['allocated_pba' => 500, 'allocated_received' => 500, 'disbursed' => 50]),
            $this->transfer($date, 11, ['transfer' => 250, 'disbursed' => $officeSpent]),
            $this->transfer($date, 12, ['transfer' => 100, 'disbursed' => 20]),
            $this->transfer($date, null, ['transfer' => 50, 'disbursed' => 10], 'on_behalf'),
        ];
    }

    /** @param array<string,int|float> $amounts @return array<string,mixed> */
    private function row(string $date, ?int $organizationId, array $amounts): array
    {
        $net = ($amounts['allocated_received'] ?? 0) + ($amounts['act_returned'] ?? 0) + ($amounts['transfer'] ?? 0);

        return $amounts + [
            'organization_id' => $organizationId, 'fiscal_year' => self::FISCAL_YEAR, 'snapshot_scope' => 'org_total',
            'snapshot_date' => $date, 'net_budget' => $net, 'remaining' => $net - ($amounts['disbursed'] ?? 0),
        ];
    }

    /** @param array<string,int|float> $amounts @return array<string,mixed> */
    private function transfer(string $date, ?int $officeId, array $amounts, string $channel = 'allocate'): array
    {
        return array_merge($this->row($date, $officeId, $amounts), [
            'snapshot_scope' => 'transfer_recipient', 'holder_organization_id' => 1, 'transfer_channel' => $channel,
        ]);
    }

    /** @param list<array<string,mixed>> $rows @param list<int>|null $allowed @return array<string,mixed> */
    private function import(array $rows, bool $dryRun = false, ?array $allowed = null): array
    {
        $dto = ImportBudgetSnapshotDto::fromArray(['rows' => $rows]);
        $this->assertSame([], $dto->validate());

        return (new BudgetSnapshotService())->import($dto->rows, $dryRun, $allowed);
    }

    /** @return array<string,mixed> */
    private function read(?string $view = null, ?int $orgId = null, ?string $asOfDate = null): array
    {
        return (new BudgetExecutionService())->report(self::FISCAL_YEAR, $orgId, null, null, $asOfDate, $view);
    }

    /** @param array<string,mixed> $report @return array<string,array{0:float,1:float}> name => [net budget, disbursed] */
    private function byUnit(array $report): array
    {
        return array_map(
            static fn (array $p): array => [$p['net_budget'], $p['disbursed']],
            array_column($report['projects'], null, 'project_name')
        );
    }

    public function test_owner_view_counts_moved_money_for_the_owner(): void
    {
        $this->import($this->report());

        $report = $this->read('owner');

        $this->assertSame(['กองเจ้าของงบ' => [900.0, 380.0], 'กองอื่น' => [500.0, 50.0]], $this->byUnit($report));
        $this->assertSame([-100.0, 0.0], [$report['stats']['act_returned'], $report['stats']['transfer']]);
    }

    public function test_spender_view_shows_moved_money_where_it_is_spent(): void
    {
        $this->import($this->report());

        $this->assertSame([
            'กองเจ้าของงบ' => [500.0, 200.0],
            'กองอื่น' => [500.0, 50.0],
            'สยจ.ก' => [250.0, 150.0],
            'สยจ.ข' => [100.0, 20.0],
            'ไม่ระบุจังหวัด' => [50.0, 10.0],
        ], $this->byUnit($this->read('spender')));
    }

    public function test_both_views_have_the_same_grand_total(): void
    {
        $this->import(array_merge($this->report(self::JULY, 90.0), $this->report()));
        // One office closes and one leaves the next report: neither may change a total.
        $this->pdo->exec('UPDATE organizations SET is_active = 0 WHERE id = 12');

        foreach ([null, self::JULY] as $asOfDate) {
            $owner = $this->read('owner', null, $asOfDate)['stats'];
            $spender = $this->read('spender', null, $asOfDate)['stats'];
            $this->assertSame($owner, $spender);
        }
        $this->assertArrayHasKey('หน่วยงานที่ปิดใช้งาน', $this->byUnit($this->read('spender')));
    }

    public function test_office_missing_from_the_latest_report_is_not_added_back(): void
    {
        $august = array_values(array_filter(
            $this->report(),
            static fn (array $r): bool => $r['organization_id'] !== 12
        ));
        $august[0] = $this->row(self::AUGUST, 1, ['allocated_pba' => 1000, 'allocated_received' => 1000,
            'act_returned' => -100, 'transfer' => -300, 'disbursed' => 200]);
        $this->import(array_merge($this->report(self::JULY), $august));

        $spender = $this->read('spender');

        $this->assertArrayNotHasKey('สยจ.ข', $this->byUnit($spender));
        $this->assertSame($this->read('owner')['stats'], $spender['stats']);
    }

    public function test_quarters_add_up_to_the_disbursed_amount(): void
    {
        $this->import(array_merge($this->report('2026-03-31', 90.0), $this->report()));

        foreach (['owner', 'spender'] as $view) {
            foreach ($this->read($view)['projects'] as $project) {
                $this->assertSame(
                    $project['disbursed'],
                    $project['q1'] + $project['q2'] + $project['q3'] + $project['q4'],
                    $view . ' ' . $project['project_name']
                );
            }
        }
    }

    public function test_office_opens_with_what_it_spends(): void
    {
        $this->import($this->report());

        $report = $this->read(null, 11);

        $this->assertSame('spender', $report['view']);
        $this->assertSame(['สยจ.ก' => [250.0, 150.0]], $this->byUnit($report));
        $this->assertSame(self::AUGUST, $report['as_of_date']);
        $this->assertSame([self::AUGUST], (new BudgetSnapshotService())->availableDates(2569, [11]));
    }

    public function test_stored_default_decides_the_first_view_and_a_bad_value_is_ignored(): void
    {
        $this->import($this->report());
        $settings = new ReportSettingRepository();
        $this->assertSame('owner', $this->read()['view']);

        (new BudgetExecutionService())->setDefaultView('spender', 1);
        $this->assertSame(['spender', 'spender'], [$this->read()['view'], $this->read()['default_view']]);
        $this->assertSame('owner', $this->read('owner')['view']);

        $settings->set('budget_view', 'unknown', 1);
        $this->assertSame('owner', $this->read()['view']);
    }

    public function test_year_without_transfers_has_one_view(): void
    {
        $this->import([$this->row(self::AUGUST, 2, ['allocated_received' => 500])]);

        $report = $this->read('spender');

        $this->assertSame(['owner', false], [$report['view'], $report['can_switch_view']]);
    }

    public function test_dashboard_summary_and_series_count_moved_money_once(): void
    {
        $this->import($this->report());
        $service = new BudgetSnapshotService();

        $summary = $service->summary(self::FISCAL_YEAR, [1]);
        $series = $service->monthlySeries(self::FISCAL_YEAR, [1]);

        $this->assertSame([900.0, 380.0, -100.0], [$summary['total_budget'], $summary['disbursed'], $summary['act_returned']]);
        // August is the eleventh month of the fiscal year.
        $this->assertSame([900.0, 380.0], [$series['cumulative_budget'][10], $series['cumulative'][10]]);
    }

    public function test_transfer_without_its_owners_row_is_refused(): void
    {
        $result = $this->import(array_slice($this->report(), 2), true);

        $this->assertSame(
            ['holder_organization_id'],
            array_values(array_unique(array_column($result['errors'], 'field')))
        );
        $this->assertSame(0, $result['valid_count']);
    }

    public function test_file_that_leaves_old_transfers_behind_is_refused(): void
    {
        $this->import($this->report());
        // The older importer put everything in the owner's row and had no transfers.
        $wholeOwner = [$this->row(self::AUGUST, 1, ['allocated_received' => 1000, 'transfer' => -100, 'disbursed' => 380])];

        $result = $this->import($wholeOwner);

        $this->assertSame('snapshot_date', $result['errors'][0]['field']);
        $this->assertSame(380.0, $this->byUnit($this->read('owner'))['กองเจ้าของงบ'][1]);
    }

    public function test_reimport_is_a_no_op_and_rollback_removes_the_batch(): void
    {
        $batch = $this->import($this->report());

        $this->assertTrue($this->import($this->report())['unchanged']);

        $undone = (new BudgetSnapshotService())->rollbackBatch((string) $batch['batch_id']);
        $this->assertSame([5, 0], [$undone['deleted'], $undone['skipped']]);
    }

    public function test_scoped_importer_needs_both_units_of_a_transfer(): void
    {
        $rows = [$this->report()[0], $this->report()[2]];

        $this->assertSame([], $this->import($rows, true, [1, 11])['errors']);
        $this->assertSame('organization_id', $this->import($rows, true, [1])['errors'][0]['field']);
        $this->assertContains('holder_organization_id', array_column($this->import($rows, true, [11])['errors'], 'field'));
    }

    public function test_files_from_before_the_new_columns_keep_their_batch_id(): void
    {
        $row = $this->row(self::AUGUST, 2, ['allocated_received' => 500]);
        $old = ImportBudgetSnapshotDto::fromArray(['rows' => [$row]])->rows;
        $withZero = ImportBudgetSnapshotDto::fromArray(['rows' => [$row + ['act_returned' => '0']]])->rows;
        $returned = ImportBudgetSnapshotDto::fromArray(['rows' => [['act_returned' => '-1'] + $row]])->rows;

        $this->assertSame(BudgetSnapshotService::contentHash($old), BudgetSnapshotService::contentHash($withZero));
        $this->assertNotSame(BudgetSnapshotService::contentHash($old), BudgetSnapshotService::contentHash($returned));
    }

    public function test_transfer_rows_are_validated(): void
    {
        $valid = $this->transfer(self::AUGUST, 11, ['transfer' => 10]);
        $cases = [
            'holder_organization_id' => [
                ['holder_organization_id' => null], ['holder_organization_id' => 11], ['snapshot_scope' => 'org_total'],
            ],
            'transfer_channel' => [['transfer_channel' => null], ['transfer_channel' => 'other']],
            'allocated_pba' => [['allocated_pba' => 5]],
            'act_returned' => [['act_returned' => -5]],
            'organization_id' => [['organization_id' => 0]],
            'plan_id' => [['plan_id' => 1]],
            'note' => [['note' => str_repeat('ก', 501)]],
        ];
        $this->assertSame([], ImportBudgetSnapshotDto::fromArray(['rows' => [$valid]])->validate());
        foreach ($cases as $field => $overrides) {
            foreach ($overrides as $override) {
                $errors = ImportBudgetSnapshotDto::fromArray(['rows' => [array_merge($valid, $override)]])->validate();
                $this->assertArrayHasKey("rows.0.{$field}", $errors, (string) json_encode($override));
            }
        }
    }
}
