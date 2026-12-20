<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PDO;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/seed_e2e_fixture.php';

/**
 * seedFixture() against an in-memory schema that carries the tables it touches.
 * The seeder's MySQL-specific bits are only the connection string in the CLI
 * branch; the fixture function itself takes a PDO.
 */
final class SeedE2EFixtureTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec(
            "CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, password TEXT, name TEXT, role TEXT, is_active INTEGER);
             CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, type TEXT, title TEXT, message TEXT, is_read INTEGER);
             CREATE TABLE fiscal_years (id INTEGER PRIMARY KEY AUTOINCREMENT, year INTEGER, is_current INTEGER);
             CREATE TABLE organizations (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name_th TEXT, is_active INTEGER);
             CREATE TABLE budget_trackings (id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, record_month INTEGER, organization_id INTEGER, allocated REAL, transfer REAL, disbursed REAL, pending REAL, po REAL);
             INSERT INTO users (email, password, name, role, is_active) VALUES ('boss@test.local', 'x', 'Admin', 'admin', 1);
             INSERT INTO fiscal_years (year, is_current) VALUES (2569, 1);
             INSERT INTO organizations (code, name_th, is_active) VALUES ('MOJ', 'กระทรวง', 1);"
        );
    }

    private function rowCount(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function test_refuses_a_database_not_ending_in_test(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('must end in _test');

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget');
    }

    public function test_connection_check_uses_the_database_selected_by_the_server(): void
    {
        $selected = 'hr_budget';
        $this->pdo->sqliteCreateFunction('DATABASE', function () use (&$selected): string {
            return $selected;
        }, 0);

        try {
            seedFromConnection($this->pdo, 'viewer@test.local', 'pw');
            $this->fail('Expected seedFromConnection to refuse a non-test connected database.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('must end in _test', $e->getMessage());
            $this->assertStringContainsString('hr_budget', $e->getMessage());
        }
        $this->assertSame(0, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));

        $selected = 'hr_budget_e2e_test';
        seedFromConnection($this->pdo, 'viewer@test.local', 'pw');
        $this->assertSame(12, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));
    }

    public function test_rerun_reactivates_the_seeders_own_organization(): void
    {
        $this->pdo->exec("INSERT INTO organizations (code, name_th, is_active) VALUES ('OTHER-OFF', 'หน่วยงานอื่นที่ปิดอยู่', 0)");
        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');
        $this->pdo->exec("UPDATE organizations SET is_active = 0 WHERE code = '" . SEEDER_ORG_CODE . "'");

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');

        $this->assertSame(1, $this->rowCount("SELECT COUNT(*) FROM organizations WHERE code = '" . SEEDER_ORG_CODE . "' AND is_active = 1"));
        $this->assertSame(0, $this->rowCount("SELECT COUNT(*) FROM organizations WHERE code = 'OTHER-OFF' AND is_active = 1"));
        $this->assertSame(12, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));
    }

    public function test_seeds_the_three_fixture_groups(): void
    {
        $result = seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');

        $this->assertSame(1, $result['admins']);
        $this->assertSame(2569, $result['year']);
        $this->assertSame(1, $this->rowCount("SELECT COUNT(*) FROM users WHERE email = 'viewer@test.local' AND role = 'viewer' AND name = 'E2E User' AND is_active = 1"));
        $this->assertSame(1, $this->rowCount("SELECT COUNT(*) FROM notifications WHERE user_id = 1 AND is_read = 0"));
        $this->assertSame(12, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));
    }

    public function test_rerun_restores_fixture_rows_without_duplicating(): void
    {
        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');
        $this->pdo->exec('UPDATE notifications SET is_read = 1');
        $this->pdo->exec('DELETE FROM budget_trackings WHERE record_month = 6');

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');

        $this->assertSame(1, $this->rowCount("SELECT COUNT(*) FROM users WHERE email = 'viewer@test.local'"));
        $this->assertSame(1, $this->rowCount('SELECT COUNT(*) FROM notifications'));
        $this->assertSame(0, $this->rowCount('SELECT COUNT(*) FROM notifications WHERE is_read = 1'));
        $this->assertSame(12, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));
        $this->assertSame(1, $this->rowCount('SELECT COUNT(*) FROM organizations WHERE code = ' . $this->pdo->quote(SEEDER_ORG_CODE)));
    }

    public function test_leaves_trackings_of_other_organizations_untouched(): void
    {
        $this->pdo->exec("INSERT INTO budget_trackings (fiscal_year, record_month, organization_id, allocated, transfer, disbursed, pending, po) VALUES (2569, 1, 1, 5000.00, 0, 0, 0, 0)");

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');

        $this->assertSame(1, $this->rowCount('SELECT COUNT(*) FROM budget_trackings WHERE organization_id = 1 AND allocated = 5000.00'));
        $this->assertSame(12, $this->rowCount('SELECT COUNT(*) FROM budget_trackings WHERE organization_id <> 1'));
    }

    public function test_leaves_notifications_with_another_shape_untouched(): void
    {
        $this->pdo->exec("INSERT INTO notifications (user_id, type, title, message, is_read) VALUES (1, 'approved', 'ต่างกัน', 'ข้อความอื่น', 0)");

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');

        $this->assertSame(1, $this->rowCount("SELECT COUNT(*) FROM notifications WHERE title = 'ต่างกัน'"));
        $this->assertSame(2, $this->rowCount('SELECT COUNT(*) FROM notifications'));
    }

    public function test_refuses_a_user_email_it_does_not_own_and_changes_nothing(): void
    {
        $this->pdo->exec("INSERT INTO users (email, password, name, role, is_active) VALUES ('human@test.local', 'original-hash', 'พนักงานจริง', 'viewer', 1)");

        try {
            seedFixture($this->pdo, 'human@test.local', 'new-pw', 'hr_budget_e2e_test');
            $this->fail('Expected the seeder to refuse an account it does not own.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not own', $e->getMessage());
        }

        $this->assertSame('original-hash', $this->pdo->query("SELECT password FROM users WHERE email = 'human@test.local'")->fetchColumn());
        $this->assertSame(0, $this->rowCount('SELECT COUNT(*) FROM notifications'));
        $this->assertSame(0, $this->rowCount('SELECT COUNT(*) FROM budget_trackings'));
    }

    public function test_refuses_an_organization_code_taken_by_another_name(): void
    {
        $this->pdo->exec("INSERT INTO organizations (code, name_th, is_active) VALUES ('" . SEEDER_ORG_CODE . "', 'หน่วยงานอื่น', 1)");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('does not own');

        seedFixture($this->pdo, 'viewer@test.local', 'pw', 'hr_budget_e2e_test');
    }
}
