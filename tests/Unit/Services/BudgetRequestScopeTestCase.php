<?php
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use Tests\Support\BudgetRequestSchema;

/** RBAC SQLite fixture plus the budget request tables. */
abstract class BudgetRequestScopeTestCase extends RbacSqliteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        BudgetRequestSchema::create($this->pdo);
    }

    protected function makeRequest(int $orgId, int $createdBy, string $status = 'pending'): int
    {
        return Database::insert('budget_requests', [
            'fiscal_year' => 2569,
            'request_title' => 'คำขอทดสอบ',
            'request_status' => $status,
            'total_amount' => 1000,
            'created_by' => $createdBy,
            'org_id' => $orgId,
        ]);
    }
}
