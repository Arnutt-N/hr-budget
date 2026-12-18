<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\FiscalCodeReportService;
use PDO;
use PHPUnit\Framework\TestCase;

final class FiscalCodeReportServiceTest extends TestCase
{
    private PDO $pdo;
    private FiscalCodeReportService $service;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->service = new FiscalCodeReportService();

        $this->pdo->exec(
            "CREATE TABLE expense_types (id INTEGER PRIMARY KEY, fiscal_code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE budget_categories (
                id INTEGER PRIMARY KEY, fiscal_code TEXT, fiscal_code_parent TEXT,
                expense_cat_code TEXT, activity_code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE plans (id INTEGER PRIMARY KEY, fiscal_year INTEGER,
                activity_code TEXT, name_th TEXT, deleted_at TEXT);
             CREATE TABLE divisions (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE budget_line_items (id INTEGER PRIMARY KEY, fiscal_year INTEGER,
                expense_type_id INTEGER, allocated_pba REAL, deleted_at TEXT,
                allocated_received REAL, transfer_in REAL, transfer_out REAL,
                ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER);
             CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER, code TEXT, name_th TEXT);
             CREATE TABLE user_access_grants (id INTEGER PRIMARY KEY, user_id INTEGER,
                role_id INTEGER, scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER);
             CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER);
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
             CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT);"
        );

        $this->pdo->exec(
            "INSERT INTO expense_types (id, fiscal_code, name_th) VALUES
                (1, '010', 'งบบุคลากร'), (2, '020', 'งบดำเนินงาน'),
                (3, '041', 'งบเงินอุดหนุน');
             INSERT INTO budget_categories (id, fiscal_code, fiscal_code_parent, expense_cat_code, name_th, is_active) VALUES
                (1, '16002070012001000001', '1600207001200', '010', 'รายการบุคลากร', 1),
                (2, '16002070012000200001', '1600207001200', '020', 'รายการดำเนินงาน', 1),
                (3, '16002140002001000001', '1600214000200', '010', 'รายการบุคลากร 2', 1),
                (4, '1600207001200', NULL, NULL, 'โครงการแม่', 1),
                (5, '1600214000200', NULL, NULL, 'โครงการแม่ 2', 1),
                (6, '16002140002001000002', '1600214000200', '010', 'รายการที่ยกเลิก', 0);
             INSERT INTO plans (id, fiscal_year, activity_code, name_th, deleted_at) VALUES
                (1, 2569, '16002690001800000', 'การพัฒนากฎหมาย', NULL),
                (2, 2569, '16002690001800000', 'การพัฒนากฎหมาย', NULL),
                (3, 2569, '16002690002300000', 'การพัฒนาระบบงาน', NULL),
                (4, 2570, '16002690001800000', 'การพัฒนากฎหมาย', NULL),
                (5, 2569, '16002690003200000', 'Activity ลบแล้ว', '2569-01-01');
             INSERT INTO divisions (id, code, name_th) VALUES
                (1, '16002', 'กรมยุติธรรม');
             INSERT INTO budget_line_items (id, fiscal_year, expense_type_id, allocated_pba, deleted_at,
                ministry_id, department_id, division_id, section_id) VALUES
                (1, 2569, 1, 100, NULL, 10, 11, 12, 13),
                (2, 2569, 1, 50, NULL, 10, 20, NULL, NULL),
                (3, 2569, 2, 25, NULL, 10, 20, NULL, NULL),
                (4, 2570, 1, 999, NULL, 10, 11, 12, 13),
                (5, 2569, 1, 999, '2569-01-01', 10, 11, 12, 13),
                (6, 2569, 3, 100, NULL, 10, 11, 12, 13);
             INSERT INTO organizations (id, parent_id, code, name_th) VALUES
                (10, NULL, 'MIN', 'กระทรวง'), (11, 10, 'DEP', 'กรมหนึ่ง'),
                (12, 11, 'DIV', 'กองหนึ่ง'), (13, 12, 'SEC', 'ฝ่ายหนึ่ง'),
                (20, 10, 'DEP2', 'กรมสอง');
             INSERT INTO roles (id, code, name_th, is_active) VALUES (1, 'viewer', 'ผู้ดูแล', 1);
             INSERT INTO permissions (id, code) VALUES (1, 'fiscal_code_report.view'), (2, 'budget.view');
             INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1), (1, 2);
             INSERT INTO user_access_grants (id, user_id, role_id, scope_type, scope_ref_id, is_active) VALUES
                (1, 7, 1, 'organization', 11, 1);"
        );
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
        parent::tearDown();
    }

    public function test_by_expense_category_scopes_allocations_to_granted_org_subtree(): void
    {
        $rows = $this->service->byExpenseCategory(['id' => 7, 'role' => 'viewer'], 2569);

        $this->assertSame(2, (int) $rows[0]['count']);
        $this->assertEquals(100, $rows[0]['allocated_pba']);
        $this->assertEquals(0, $rows[1]['allocated_pba']);
    }

    public function test_by_expense_category_prefers_division_over_section_and_department(): void
    {
        $this->pdo->exec(
            "INSERT INTO budget_line_items (id, fiscal_year, expense_type_id, allocated_pba, deleted_at,
                ministry_id, department_id, division_id, section_id) VALUES
                (20, 2569, 1, 77, NULL, 10, 20, 12, 20),
                (21, 2569, 1, 88, NULL, 10, 11, 20, NULL),
                (22, 2569, 1, 66, NULL, NULL, NULL, NULL, NULL);"
        );

        $scoped = $this->service->byExpenseCategory(['id' => 7, 'role' => 'viewer'], 2569);
        // Row 20 belongs to division 12 (in scope) despite its out-of-scope section 20.
        // Row 21 belongs to division 20 (out of scope) despite its in-scope department 11.
        // Row 22 has no org column at all and stays hidden from scoped users.
        $this->assertEquals(177, $scoped[0]['allocated_pba']);

        $admin = $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569);
        $this->assertEquals(381, $admin[0]['allocated_pba']);
    }

    public function test_by_expense_category_sums_net_budget_with_transfers_and_null_as_zero(): void
    {
        $this->pdo->exec(
            "UPDATE budget_line_items SET allocated_received = 80, transfer_in = 20, transfer_out = 5 WHERE id = 1;
             UPDATE budget_line_items SET allocated_received = NULL, transfer_in = 30, transfer_out = NULL WHERE id = 2;
             UPDATE budget_line_items SET allocated_received = 60, transfer_in = NULL, transfer_out = 10 WHERE id = 6;"
        );

        $rows = $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569);
        $this->assertEquals(125, $rows[0]['net_budget']);
        $this->assertEquals(0, $rows[1]['net_budget']);
        $this->assertEquals(50, $rows[2]['net_budget']);
        $this->assertEquals(150, $rows[0]['allocated_pba']);

        $scoped = $this->service->byExpenseCategory(['id' => 7, 'role' => 'viewer'], 2569);
        $this->assertEquals(95, $scoped[0]['net_budget']);
    }

    public function test_by_expense_category_hides_all_allocations_without_org_scope(): void
    {
        $rows = $this->service->byExpenseCategory(['id' => 8, 'role' => 'viewer'], 2569);

        $this->assertCount(3, $rows);
        $this->assertEquals(0, $rows[0]['allocated_pba']);
        $this->assertEquals(0, $rows[1]['allocated_pba']);
        $this->assertEquals(0, $rows[2]['allocated_pba']);
    }

    public function test_by_expense_category_reads_thai_labels_and_year_amounts(): void
    {
        $rows = $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569);

        $this->assertCount(3, $rows);
        $this->assertSame('010', $rows[0]['code']);
        $this->assertSame('งบบุคลากร', $rows[0]['name_th']);
        $this->assertSame(2, (int) $rows[0]['count']);
        $this->assertEquals(150, $rows[0]['allocated_pba']);
        $this->assertSame(1, (int) $rows[1]['count']);
        $this->assertEquals(25, $rows[1]['allocated_pba']);
    }

    public function test_by_expense_category_keeps_allocation_without_active_child_code(): void
    {
        $rows = $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569);

        $unmapped = array_values(array_filter($rows, static fn (array $row): bool => $row['code'] === '041'));
        $this->assertCount(1, $unmapped);
        $this->assertSame(0, (int) $unmapped[0]['count']);
        $this->assertEquals(100, $unmapped[0]['allocated_pba']);
    }

    public function test_reports_skip_inactive_rows(): void
    {
        $this->assertCount(3, $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569));
        $this->assertSame(2, (int) $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569)[0]['count']);

        $rollup = $this->service->byParentRollup();
        $this->assertCount(2, $rollup);
        $this->assertSame(2, (int) $rollup[0]['count']);

        $agency = $this->service->byAgency();
        $this->assertCount(1, $agency);
        $this->assertSame(3, (int) $agency[0]['count']);
    }

    public function test_by_activity_filters_fiscal_year(): void
    {
        $rows = $this->service->byActivity(2569);

        $this->assertCount(2, $rows);
        $this->assertSame('16002690001800000', $rows[0]['activity_code']);
        $this->assertSame('การพัฒนากฎหมาย', $rows[0]['name_th']);
        $this->assertSame(2, (int) $rows[0]['count']);
        $this->assertSame('16002690002300000', $rows[1]['activity_code']);
    }

    public function test_by_parent_rollup_counts_children_only(): void
    {
        $rows = $this->service->byParentRollup();

        $this->assertCount(2, $rows);
        $this->assertSame('1600207001200', $rows[0]['parent_code']);
        $this->assertSame('โครงการแม่', $rows[0]['name_th']);
        $this->assertSame(2, (int) $rows[0]['count']);
        $this->assertSame('1600214000200', $rows[1]['parent_code']);
        $this->assertSame(1, (int) $rows[1]['count']);
    }

    public function test_by_agency_groups_leading_five_digits_and_joins_division(): void
    {
        $rows = $this->service->byAgency();

        $this->assertCount(1, $rows);
        $this->assertSame('16002', $rows[0]['agency_code']);
        $this->assertSame('กรมยุติธรรม', $rows[0]['name_th']);
        $this->assertSame(3, (int) $rows[0]['count']);
    }

    public function test_by_expense_category_keeps_same_named_unmapped_types_as_separate_rows(): void
    {
        $this->pdo->exec(
            "INSERT INTO expense_types (id, fiscal_code, name_th) VALUES
                (4, NULL, 'หมวดเดียวกัน'), (5, '', 'หมวดเดียวกัน');
             INSERT INTO budget_line_items (id, fiscal_year, expense_type_id, allocated_pba, deleted_at) VALUES
                (10, 2569, 4, 10, NULL), (11, 2569, 5, 25, NULL);"
        );

        $rows = $this->service->byExpenseCategory(['role' => 'admin', 'id' => 1], 2569);
        $unmapped = array_values(array_filter($rows, static fn (array $row): bool => $row['code'] === '(unmapped)'));

        $this->assertCount(2, $unmapped);
        $this->assertSame([4, 5], array_map('intval', array_column($unmapped, 'expense_type_id')));
        $this->assertEqualsCanonicalizing([10, 25], array_column($unmapped, 'allocated_pba'));
        $this->assertEquals(35, array_sum(array_column($unmapped, 'allocated_pba')));
    }
}
