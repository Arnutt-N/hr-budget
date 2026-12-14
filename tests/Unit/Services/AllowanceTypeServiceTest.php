<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateAllowanceTypeDto;
use App\Dtos\UpdateAllowanceTypeDto;
use App\Services\AllowanceTypeService;
use PHPUnit\Framework\TestCase;

class AllowanceTypeServiceTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);

        $this->pdo->exec("CREATE TABLE expense_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name_th TEXT)");
        $this->pdo->exec("
            CREATE TABLE allowance_types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL,
                name_th TEXT NOT NULL,
                short_name TEXT,
                expense_item_id INTEGER,
                scope TEXT DEFAULT 'position',
                vacant_eligible INTEGER DEFAULT 0,
                report_scope TEXT DEFAULT 'personnel',
                basis TEXT DEFAULT 'flat',
                rate_kind TEXT DEFAULT 'exact',
                budget_basis TEXT DEFAULT 'establishment',
                legal_ref TEXT,
                is_active INTEGER DEFAULT 1,
                deleted_at TEXT
            )
        ");
        $this->pdo->exec("INSERT INTO allowance_types (code, name_th) VALUES ('PTK', 'พ.ต.ก.')");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function makeDto(string $code = 'NEW_TYPE'): CreateAllowanceTypeDto
    {
        return new CreateAllowanceTypeDto(
            code: $code,
            nameTh: 'เงินเพิ่มใหม่',
            shortName: 'ใหม่',
            expenseItemId: 18,
            scope: 'position',
            vacantEligible: false,
            reportScope: ['personnel'],
            basis: 'flat',
            rateKind: 'exact',
            budgetBasis: 'establishment',
            legalRef: null,
        );
    }

    /** @test */
    public function create_type_as_admin(): void
    {
        $service = new AllowanceTypeService();
        $id = $service->create('admin', $this->makeDto());
        $this->assertNotNull($id);

        $row = $service->findById($id);
        $this->assertSame('เงินเพิ่มใหม่', $row['name_th']);
        $this->assertSame('personnel', $row['report_scope']);
    }

    /** @test */
    public function create_as_non_admin_fails(): void
    {
        $service = new AllowanceTypeService();
        $this->assertNull($service->create('viewer', $this->makeDto()));
    }

    /** @test */
    public function duplicate_code_is_rejected(): void
    {
        $service = new AllowanceTypeService();
        $this->assertNotNull($service->create('admin', $this->makeDto()));
        $this->assertNull($service->create('admin', $this->makeDto()));
    }

    /** @test */
    public function soft_delete_removes_type(): void
    {
        $service = new AllowanceTypeService();
        $id = $service->create('admin', $this->makeDto());
        $this->assertNotNull($id);

        $this->assertTrue($service->delete('admin', $id));
        $this->assertNull($service->findById($id));
    }

    public function test_update_dto_rejects_empty_and_over_length_fields(): void
    {
        $emptyDto = new UpdateAllowanceTypeDto(
            nameTh: '',
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: '',
        );
        $emptyErrors = $emptyDto->validate();
        $this->assertArrayHasKey('code', $emptyErrors);
        $this->assertArrayHasKey('name_th', $emptyErrors);

        $longDto = new UpdateAllowanceTypeDto(
            nameTh: str_repeat('ก', 256),
            shortName: str_repeat('ข', 101),
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: str_repeat('ค', 501),
            isActive: null,
            code: str_repeat('A', 51),
        );
        $longErrors = $longDto->validate();
        $this->assertArrayHasKey('code', $longErrors);
        $this->assertArrayHasKey('name_th', $longErrors);
        $this->assertArrayHasKey('short_name', $longErrors);
        $this->assertArrayHasKey('legal_ref', $longErrors);
    }

    public function test_update_code_succeeds_when_unique_and_rejects_active_or_soft_deleted_collision(): void
    {
        $service = new AllowanceTypeService();
        $id = $service->create('admin', $this->makeDto('EDIT_ME'));
        $deletedId = $service->create('admin', $this->makeDto('DELETED_CODE'));
        $this->assertNotNull($id);
        $this->assertNotNull($deletedId);
        $this->assertTrue($service->delete('admin', $deletedId));

        $okDto = new UpdateAllowanceTypeDto(
            nameTh: 'ชื่อใหม่',
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: 'RENAMED_CODE',
        );
        $this->assertTrue($service->update('admin', $id, $okDto));
        $updated = $service->findById($id);
        $this->assertSame('RENAMED_CODE', $updated['code']);
        $this->assertSame('ชื่อใหม่', $updated['name_th']);

        $activeCollisionDto = new UpdateAllowanceTypeDto(
            nameTh: null,
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: 'PTK',
        );
        $this->assertFalse($service->update('admin', $id, $activeCollisionDto));

        $deletedCollisionDto = new UpdateAllowanceTypeDto(
            nameTh: null,
            shortName: null,
            expenseItemId: null,
            scope: null,
            vacantEligible: null,
            reportScope: null,
            basis: null,
            rateKind: null,
            budgetBasis: null,
            legalRef: null,
            isActive: null,
            code: 'DELETED_CODE',
        );
        $this->assertFalse($service->update('admin', $id, $deletedCollisionDto));
    }
}
