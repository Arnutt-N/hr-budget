<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\BudgetRequestService;
use PHPUnit\Framework\TestCase;
use Tests\Support\BudgetRequestSchema;

/** Service-level budget request tests on in-memory SQLite, acting as user 5. */
abstract class BudgetRequestServiceTestCase extends TestCase
{
    protected function setUp(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        // findById() now resolves RBAC scope (additive read visibility), so the
        // resolver's tables must exist. Empty tables → empty scope → the
        // owner/admin checks below still decide visibility as before.
        $pdo->exec(
            "CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER, name_th TEXT);
             CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
             CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
             CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT);
             CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
             CREATE TABLE user_access_grants (
                id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER,
                scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE activity_logs (
                id INTEGER PRIMARY KEY, user_id INTEGER, action TEXT, details TEXT
             );
             CREATE TABLE approval_levels (
                id INTEGER PRIMARY KEY, level INTEGER, role_code TEXT, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE notifications (
                id INTEGER PRIMARY KEY, user_id INTEGER, type TEXT, title TEXT,
                message TEXT, link TEXT, is_read INTEGER DEFAULT 0
             );"
        );
        BudgetRequestSchema::create($pdo);
        // A configured single-level chain: submit starts at its first active level.
        $pdo->exec("INSERT INTO approval_levels (id, level, role_code, is_active) VALUES (1, 1, 'approver_division', 1)");
        // H3: mutation tests act as user 5 with request write permissions.
        $pdo->exec(
            "INSERT INTO roles (id, code, name_th, is_active) VALUES (1, 'planner', 'Planner', 1);
             INSERT INTO permissions (id, code) VALUES (1, 'request.create'), (2, 'request.submit');
             INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1), (1, 2);
             INSERT INTO organizations (id, parent_id) VALUES (1, NULL);
             INSERT INTO user_access_grants (id, user_id, role_id, scope_type, scope_ref_id, is_active)
             VALUES (1, 5, 1, 'organization', 1, 1), (2, 3, 1, 'organization', 1, 1);"
        );
        Database::setInstance($pdo);
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    protected function makeService(?array $requestRow = []): array {
        $reqRepo = new StubRequestRepo($requestRow);
        $itemRepo = new StubItemRepo();
        $approvalRepo = new StubApprovalRepo();
        $service = new BudgetRequestService($reqRepo, $itemRepo, $approvalRepo);
        return [$service, $reqRepo, $itemRepo, $approvalRepo];
    }

    protected function seedCeiling(string $amount, int $orgId = 1, int $fiscalYear = 2569): void
    {
        Database::insert('budget_allocations', [
            'fiscal_year' => $fiscalYear, 'organization_id' => $orgId,
            'allocated_pba' => $amount, 'allocated_received' => $amount,
            'transfer_in' => '0.00', 'transfer_out' => '0.00', 'net_budget' => $amount,
            'disbursed' => '0.00', 'po_commitment' => '0.00', 'remaining' => $amount,
            'status' => 'active',
        ]);
    }
}
