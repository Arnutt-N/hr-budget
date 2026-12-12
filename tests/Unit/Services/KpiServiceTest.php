<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateKpiDefinitionDto;
use App\Dtos\KpiDashboardQueryDto;
use App\Dtos\RecordKpiActualDto;
use App\Dtos\UpsertKpiTargetDto;
use App\Dtos\VerifyKpiActualDto;
use App\Services\KpiService;

/**
 * Exercises KpiService + KpiRepository on the in-memory SQLite harness:
 * deterministic status calculation, multi-owner visibility (lead/co-owner/
 * global), owner sync in a transaction, list/dashboard filtering and the
 * PlanVsActual budget-execution linkage.
 */
final class KpiServiceTest extends RbacSqliteTestCase
{
    use BudgetSnapshotFixture;

    private const ADMIN = ['id' => 1, 'role' => 'admin'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createKpiSchema();
        $this->seedKpiPermissions();
        $this->createPlanSchema();
    }

    private function service(): KpiService
    {
        return new KpiService();
    }

    private function createKpiSchema(): void
    {
        $this->pdo->exec(
            "CREATE TABLE kpi_sources (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE, name_th TEXT, name_en TEXT, description TEXT,
                is_system INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1
             );
             CREATE TABLE kpi_definitions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kpi_source_id INTEGER NOT NULL, code TEXT NOT NULL, name_th TEXT NOT NULL,
                name_en TEXT, description TEXT, metric_type TEXT DEFAULT 'percentage',
                calculation_method TEXT, unit TEXT DEFAULT '%', has_target INTEGER DEFAULT 1,
                target_type TEXT DEFAULT 'fixed', display_format TEXT DEFAULT '0.00',
                color_good TEXT, color_warning TEXT, color_bad TEXT, icon TEXT,
                fiscal_year INTEGER DEFAULT 2569, sort_order INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1, deleted_at TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                created_by INTEGER, updated_by INTEGER,
                kpi_level TEXT DEFAULT 'activity', indicator_category TEXT DEFAULT 'quantity',
                service_goal_text TEXT
             );
             CREATE TABLE kpi_targets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kpi_definition_id INTEGER NOT NULL,
                budget_line_item_id INTEGER, budget_type_id INTEGER, plan_id INTEGER,
                project_id INTEGER, activity_id INTEGER, organization_id INTEGER,
                fiscal_year INTEGER NOT NULL DEFAULT 2569,
                period_type TEXT NOT NULL DEFAULT 'yearly', period_value INTEGER,
                period_start_date TEXT, period_end_date TEXT,
                target_value REAL NOT NULL, threshold_warning REAL, threshold_critical REAL,
                notes TEXT, is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                created_by INTEGER, updated_by INTEGER
             );
             CREATE TABLE kpi_target_organizations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kpi_target_id INTEGER NOT NULL, organization_id INTEGER NOT NULL,
                ownership_role TEXT NOT NULL DEFAULT 'co_owner',
                sub_target_value REAL, sub_target_note TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
             );
             CREATE TABLE kpi_actuals (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kpi_target_id INTEGER NOT NULL, actual_value REAL NOT NULL, recorded_date TEXT NOT NULL,
                achievement_rate REAL, variance REAL, status TEXT DEFAULT 'pending',
                supporting_data TEXT, source_reference TEXT, remarks TEXT,
                verified_by INTEGER, verified_at TEXT, verification_notes TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                created_by INTEGER, updated_by INTEGER
             );"
        );
    }

    private function seedKpiPermissions(): void
    {
        $this->pdo->exec(
            "INSERT INTO permissions (code, name_th, resource) VALUES
                ('kpi.view','ดู KPI','kpi'),
                ('kpi.manage','จัดการ KPI','kpi'),
                ('kpi.record_actual','บันทึกผล KPI','kpi')"
        );
        foreach ([
            ['viewer', 'kpi.view'],
            ['executive', 'kpi.view'],
            ['budget_editor', 'kpi.view'],
            ['budget_editor', 'kpi.record_actual'],
            ['org_admin', 'kpi.view'],
            ['org_admin', 'kpi.manage'],
            ['org_admin', 'kpi.record_actual'],
        ] as [$role, $permission]) {
            $this->grantRolePermission($role, $permission);
        }
    }

    private function grantRolePermission(string $roleCode, string $permissionCode): void
    {
        $this->pdo->exec(
            "INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r, permissions p
             WHERE r.code = '{$roleCode}' AND p.code = '{$permissionCode}'"
        );
    }

    private function createPlanSchema(): void
    {
        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec("CREATE TABLE plans (id INTEGER PRIMARY KEY, name_th TEXT, activity_code TEXT)");
        $this->pdo->exec("CREATE TABLE projects (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)");
        $this->pdo->exec("CREATE TABLE activities (id INTEGER PRIMARY KEY, name_th TEXT)");
        $this->pdo->exec("CREATE TABLE expense_types (id INTEGER PRIMARY KEY, name_th TEXT, fiscal_code TEXT)");
        $this->pdo->exec(
            "CREATE TABLE budget_line_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fiscal_year INTEGER NOT NULL,
                plan_id INTEGER, project_id INTEGER, activity_id INTEGER, expense_type_id INTEGER,
                ministry_id INTEGER, department_id INTEGER, division_id INTEGER, section_id INTEGER,
                allocated_pba REAL DEFAULT 0, source TEXT DEFAULT 'manual', deleted_at TEXT
             );
             CREATE TABLE budget_types (id INTEGER PRIMARY KEY, name_th TEXT)"
        );
    }

    private function seedSource(): int
    {
        return Database::insert('kpi_sources', [
            'code' => 'SRC' . bin2hex(random_bytes(2)),
            'name_th' => 'แหล่งข้อมูลทดสอบ',
            'is_system' => 0,
            'sort_order' => 1,
            'is_active' => 1,
        ]);
    }

    /** @param array<string,mixed> $overrides */
    private function seedDefinition(int $sourceId, array $overrides = []): int
    {
        return Database::insert('kpi_definitions', array_merge([
            'kpi_source_id' => $sourceId,
            'code' => 'KPI' . bin2hex(random_bytes(2)),
            'name_th' => 'ตัวชี้วัดทดสอบ',
            'fiscal_year' => 2570,
            'metric_type' => 'percentage',
            'unit' => '%',
            'has_target' => 1,
            'target_type' => 'fixed',
            'is_active' => 1,
            'kpi_level' => 'activity',
            'indicator_category' => 'quantity',
            'sort_order' => 0,
        ], $overrides));
    }

    /**
     * @param array<string,mixed> $overrides
     * @param list<array<string,mixed>> $owners
     */
    private function seedTarget(int $definitionId, array $overrides = [], array $owners = []): int
    {
        $id = Database::insert('kpi_targets', array_merge([
            'kpi_definition_id' => $definitionId,
            'fiscal_year' => 2570,
            'period_type' => 'yearly',
            'period_value' => null,
            'target_value' => 100,
            'threshold_warning' => null,
            'threshold_critical' => null,
            'is_active' => 1,
        ], $overrides));

        foreach ($owners as $owner) {
            Database::insert('kpi_target_organizations', [
                'kpi_target_id' => $id,
                'organization_id' => (int) $owner['organization_id'],
                'ownership_role' => (string) ($owner['ownership_role'] ?? 'co_owner'),
                'sub_target_value' => $owner['sub_target_value'] ?? null,
                'sub_target_note' => $owner['sub_target_note'] ?? null,
            ]);
        }

        return $id;
    }

    /** @param list<int> $targetIds */
    private function ownerRows(int $targetId): array
    {
        return Database::query('SELECT * FROM kpi_target_organizations WHERE kpi_target_id = ? ORDER BY id', [$targetId]);
    }

    /** @test */
    public function scoped_manager_cannot_delete_a_global_target(): void
    {
        // Interrogate finding: a global (owner-less) target is visible to every
        // kpi.view holder, so visibility alone cannot authorize deletion.
        // updateTarget already forbids this; deleteTarget must match.
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $global = $this->seedTarget($definition);
        $manager = $this->grantedUser('org_admin', $this->makeOrg(null, 1));

        $denied = $this->service()->deleteTarget($manager, $global);
        $this->assertFalse($denied['ok']);
        $this->assertSame('forbidden', $denied['error']);

        $allowed = $this->service()->deleteTarget(self::ADMIN, $global);
        $this->assertTrue($allowed['ok']);
    }

    /** @test */
    public function scoped_user_cannot_record_or_verify_a_global_target(): void
    {
        // Same root cause as deleteTarget: recordActual/verifyActual used
        // visibility alone, and a global target is visible to everyone.
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $global = $this->seedTarget($definition);
        $manager = $this->grantedUser('org_admin', $this->makeOrg(null, 1));

        $record = $this->service()->recordActual(
            $manager,
            new RecordKpiActualDto($global, '50', '2027-01-15'),
        );
        $this->assertFalse($record['ok']);
        $this->assertSame('forbidden', $record['error']);

        $adminActual = $this->service()->recordActual(
            self::ADMIN,
            new RecordKpiActualDto($global, '50', '2027-01-15'),
        );
        $this->assertTrue($adminActual['ok']);

        $verify = $this->service()->verifyActual(
            $manager,
            (int) $adminActual['id'],
            new VerifyKpiActualDto(verified: true),
        );
        $this->assertFalse($verify['ok']);
        $this->assertSame('forbidden', $verify['error']);
    }

    /** @test */
    public function scoped_manager_cannot_mutate_definitions(): void
    {
        // Definitions are global catalog objects; a scoped kpi.manage grant
        // must not create, rewrite or delete them.
        $source = $this->seedSource();
        $manager = $this->grantedUser('org_admin', $this->makeOrg(null, 1));
        $dto = new CreateKpiDefinitionDto(
            kpiSourceId: $source,
            code: 'HACKED',
            nameTh: 'ถูกแฮก',
            fiscalYear: 2570,
        );

        $created = $this->service()->createDefinition($manager, $dto);
        $this->assertFalse($created['ok']);
        $this->assertSame('forbidden', $created['error']);

        $definition = $this->seedDefinition($source);
        $updated = $this->service()->updateDefinition($manager, $definition, $dto);
        $this->assertFalse($updated['ok']);

        $deleted = $this->service()->deleteDefinition($manager, $definition);
        $this->assertFalse($deleted['ok']);
    }

    /** @test */
    public function status_matrix_follows_the_documented_rule(): void
    {
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $target = $this->seedTarget($definition, [
            'target_value' => 100,
            'threshold_warning' => 80,
            'threshold_critical' => 50,
        ]);

        $cases = [
            [120, 'exceeded', 120.0, 20.0],
            [100, 'achieved', 100.0, 0.0],
            [90, 'warning', 90.0, -10.0],   // >= warning threshold (80)
            [70, 'warning', 70.0, -30.0],   // < 80 but >= critical (50)
            [40, 'critical', 40.0, -60.0],  // < critical
        ];
        foreach ($cases as [$actual, $status, $rate, $variance]) {
            $result = $this->service()->recordActual(
                self::ADMIN,
                new RecordKpiActualDto($target, (string) $actual, '2027-01-15')
            );
            $this->assertTrue($result['ok'], "actual {$actual} should be recorded");
            $row = Database::queryOne('SELECT * FROM kpi_actuals WHERE id = ?', [$result['id']]);
            $this->assertSame($status, $row['status'], "status for actual {$actual}");
            $this->assertEqualsWithDelta($rate, (float) $row['achievement_rate'], 0.001);
            $this->assertEqualsWithDelta($variance, (float) $row['variance'], 0.001);
        }
    }

    /** @test */
    public function below_target_without_thresholds_is_warning_and_zero_target_rates_zero(): void
    {
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $target = $this->seedTarget($definition, ['target_value' => 100]);

        $result = $this->service()->recordActual(self::ADMIN, new RecordKpiActualDto($target, '90', '2027-01-15'));
        $row = Database::queryOne('SELECT * FROM kpi_actuals WHERE id = ?', [$result['id']]);
        $this->assertSame('warning', $row['status']);

        $zeroTarget = $this->seedTarget($definition, ['target_value' => 0]);
        $result = $this->service()->recordActual(self::ADMIN, new RecordKpiActualDto($zeroTarget, '10', '2027-01-15'));
        $row = Database::queryOne('SELECT * FROM kpi_actuals WHERE id = ?', [$result['id']]);
        $this->assertSame('exceeded', $row['status']);
        $this->assertEqualsWithDelta(0.0, (float) $row['achievement_rate'], 0.001);
    }

    /** @test */
    public function target_without_actual_reads_pending_on_the_dashboard(): void
    {
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $this->seedTarget($definition, ['fiscal_year' => 2570]);

        $dashboard = $this->service()->dashboard(self::ADMIN, new KpiDashboardQueryDto(2570));

        $this->assertNotNull($dashboard);
        $this->assertCount(1, $dashboard['rows']);
        $this->assertSame('pending', $dashboard['rows'][0]['status']);
        $this->assertNull($dashboard['rows'][0]['latest_actual']);
        $this->assertNull($dashboard['rows'][0]['achievement_rate']);
        $this->assertSame(1, $dashboard['summary']['pending']);
        $this->assertSame('none', $dashboard['data_source']);
    }

    /** @test */
    public function target_visibility_follows_lead_and_co_owner_organizations(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $orgC = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);

        $created = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            organizations: [
                ['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => '60', 'sub_target_note' => null],
                ['organization_id' => $orgB, 'ownership_role' => 'co_owner', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ));
        $this->assertTrue($created['ok']);
        $targetId = (int) $created['id'];

        $viewA = $this->grantedUser('viewer', $orgA);
        $viewB = $this->grantedUser('viewer', $orgB);
        $viewC = $this->grantedUser('viewer', $orgC);

        $ids = static fn (array $rows): array => array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $this->assertContains($targetId, $ids($this->service()->targets($viewA, ['fiscal_year' => 2570])));
        $this->assertContains($targetId, $ids($this->service()->targets($viewB, ['fiscal_year' => 2570])));
        $this->assertNotContains($targetId, $ids($this->service()->targets($viewC, ['fiscal_year' => 2570])));
        $this->assertNull($this->service()->target($viewC, $targetId));
    }

    /** @test */
    public function global_target_is_visible_to_every_kpi_holder(): void
    {
        $orgC = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);

        $created = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
        ));
        $this->assertTrue($created['ok']);
        $targetId = (int) $created['id'];
        $this->assertSame([], $this->ownerRows($targetId));

        $viewC = $this->grantedUser('viewer', $orgC);
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->service()->targets($viewC, ['fiscal_year' => 2570])
        );
        $this->assertContains($targetId, $ids);
    }

    /** @test */
    public function recording_an_actual_is_rejected_outside_the_record_scope(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $orgC = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $target = $this->seedTarget($definition, ['target_value' => 100], [
            ['organization_id' => $orgA, 'ownership_role' => 'lead'],
            ['organization_id' => $orgB, 'ownership_role' => 'co_owner'],
        ]);

        $editorB = $this->grantedUser('budget_editor', $orgB);
        $editorC = $this->grantedUser('budget_editor', $orgC);

        // Independent review: the actual row is shared across owners, so a
        // lone co-owner (B only, target also owned by A) is denied too.
        $coOwnerOnly = $this->service()->recordActual($editorB, new RecordKpiActualDto($target, '50', '2027-01-15'));
        $this->assertFalse($coOwnerOnly['ok']);
        $this->assertSame('forbidden', $coOwnerOnly['error']);

        $denied = $this->service()->recordActual($editorC, new RecordKpiActualDto($target, '50', '2027-01-15'));
        $this->assertFalse($denied['ok']);
        $this->assertSame('forbidden', $denied['error']);
    }

    /** @test */
    public function verifying_requires_the_manage_scope(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $target = $this->seedTarget($definition, ['target_value' => 100], [
            ['organization_id' => $orgA, 'ownership_role' => 'lead'],
        ]);

        $recorded = $this->service()->recordActual(
            ['id' => 1, 'role' => 'admin'],
            new RecordKpiActualDto($target, '50', '2027-01-15')
        );

        // budget_editor has kpi.record_actual but no kpi.manage.
        $editorA = $this->grantedUser('budget_editor', $orgA);
        $denied = $this->service()->verifyActual($editorA, (int) $recorded['id'], new VerifyKpiActualDto(true));
        $this->assertSame('forbidden', $denied['error']);

        $adminA = $this->grantedUser('org_admin', $orgA);
        $allowed = $this->service()->verifyActual($adminA, (int) $recorded['id'], new VerifyKpiActualDto(true, 'ตรวจแล้ว'));
        $this->assertTrue($allowed['ok']);

        $row = Database::queryOne('SELECT * FROM kpi_actuals WHERE id = ?', [$recorded['id']]);
        $this->assertSame($adminA['id'], (int) $row['verified_by']);
        $this->assertNotNull($row['verified_at']);
        $this->assertSame('ตรวจแล้ว', $row['verification_notes']);

        $cleared = $this->service()->verifyActual($adminA, (int) $recorded['id'], new VerifyKpiActualDto(false));
        $this->assertTrue($cleared['ok']);
        $row = Database::queryOne('SELECT * FROM kpi_actuals WHERE id = ?', [$recorded['id']]);
        $this->assertNull($row['verified_by']);
        $this->assertNull($row['verified_at']);
    }

    /** @test */
    public function updating_a_target_replaces_owner_rows_and_keeps_the_legacy_lead(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);

        $created = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            organizations: [
                ['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => '10', 'sub_target_note' => null],
                ['organization_id' => $orgB, 'ownership_role' => 'co_owner', 'sub_target_value' => '20', 'sub_target_note' => 'หมายเหตุ'],
            ],
        ));
        $targetId = (int) $created['id'];
        $this->assertCount(2, $this->ownerRows($targetId));
        $row = Database::queryOne('SELECT organization_id FROM kpi_targets WHERE id = ?', [$targetId]);
        $this->assertSame($orgA, (int) $row['organization_id']);

        $updated = $this->service()->updateTarget(self::ADMIN, $targetId, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '150',
            organizations: [
                ['organization_id' => $orgB, 'ownership_role' => 'co_owner', 'sub_target_value' => '5', 'sub_target_note' => null],
            ],
        ));
        $this->assertTrue($updated['ok']);
        $owners = $this->ownerRows($targetId);
        $this->assertCount(1, $owners);
        $this->assertSame($orgB, (int) $owners[0]['organization_id']);
        $row = Database::queryOne('SELECT organization_id, target_value FROM kpi_targets WHERE id = ?', [$targetId]);
        $this->assertNull($row['organization_id'], 'no single lead -> legacy owner null');
        $this->assertEqualsWithDelta(150.0, (float) $row['target_value'], 0.001);

        $updated = $this->service()->updateTarget(self::ADMIN, $targetId, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '150',
            organizations: [
                ['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ));
        $this->assertTrue($updated['ok']);
        $row = Database::queryOne('SELECT organization_id FROM kpi_targets WHERE id = ?', [$targetId]);
        $this->assertSame($orgA, (int) $row['organization_id']);
    }

    /** @test */
    public function non_admin_must_keep_requested_owners_inside_the_manage_scope(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $orgC = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $adminA = $this->grantedUser('org_admin', $orgA);

        $denied = $this->service()->createTarget($adminA, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            organizations: [
                ['organization_id' => $orgB, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ));
        $this->assertSame('forbidden', $denied['error']);

        $missing = $this->service()->createTarget($adminA, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
        ));
        $this->assertSame('organization_required', $missing['error']);

        $allowed = $this->service()->createTarget($adminA, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            organizations: [
                ['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null],
                ['organization_id' => $orgC, 'ownership_role' => 'co_owner', 'sub_target_value' => null, 'sub_target_note' => null],
            ],
        ));
        $this->assertSame('forbidden', $allowed['error'], 'co-owner outside the manage scope must be rejected');
    }

    /** @test */
    public function create_and_update_target_reject_unknown_references(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);

        $cases = [
            'unknown_owner_org' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100',
                organizations: [['organization_id' => 9999, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null]],
            ),
            'unknown_budget_line_item' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100', budgetLineItemId: 9999,
            ),
            'unknown_budget_type' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100', budgetTypeId: 9999,
            ),
            'unknown_plan' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100', planId: 9999,
            ),
            'unknown_project' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100', projectId: 9999,
            ),
            'unknown_activity' => new UpsertKpiTargetDto(
                kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100', activityId: 9999,
            ),
        ];

        foreach ($cases as $label => $dto) {
            $result = $this->service()->createTarget(self::ADMIN, $dto);
            $this->assertFalse($result['ok'], $label);
            $this->assertSame('reference_not_found', $result['error'], $label);
        }
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM kpi_targets')->fetchColumn());

        $created = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100',
            organizations: [['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null]],
        ));
        $this->assertTrue($created['ok']);

        $updated = $this->service()->updateTarget(self::ADMIN, (int) $created['id'], $cases['unknown_plan']);
        $this->assertFalse($updated['ok']);
        $this->assertSame('reference_not_found', $updated['error']);
    }

    /** @test */
    public function definitions_enforce_uniqueness_and_soft_delete(): void
    {
        $source = $this->seedSource();
        $dto = new CreateKpiDefinitionDto(
            kpiSourceId: $source,
            code: 'UNIQUE1',
            nameTh: 'ตัวชี้วัดไม่ซ้ำ',
            fiscalYear: 2570,
            kpiLevel: 'agency_goal',
            indicatorCategory: 'quality',
            serviceGoalText: 'เป้าหมายบริการ',
        );

        $created = $this->service()->createDefinition(self::ADMIN, $dto);
        $this->assertTrue($created['ok']);

        $duplicate = $this->service()->createDefinition(self::ADMIN, $dto);
        $this->assertSame('duplicate_code', $duplicate['error']);

        $deleted = $this->service()->deleteDefinition(self::ADMIN, (int) $created['id']);
        $this->assertTrue($deleted['ok']);
        $this->assertNull($this->service()->definition((int) $created['id']));
        $this->assertSame([], $this->service()->definitions(2570, null, null));
    }

    /** @test */
    public function dashboard_filters_by_visibility_quarter_and_links_budget_execution(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);

        $this->pdo->exec("INSERT INTO plans (id, name_th, activity_code) VALUES (1, 'แผนงานทดสอบ', '16002690001800000')");
        $this->pdo->exec("INSERT INTO projects (id, name_th, fiscal_code) VALUES (1, 'โครงการทดสอบ', '16002070012001000001')");
        $this->pdo->exec("INSERT INTO activities (id, name_th) VALUES (1, 'กิจกรรมทดสอบ')");
        $this->pdo->exec("INSERT INTO expense_types (id, name_th, fiscal_code) VALUES (1, 'งบบุคลากร', '010')");
        $this->pdo->exec(
            'INSERT INTO budget_line_items
                (fiscal_year, plan_id, project_id, activity_id, expense_type_id,
                 ministry_id, department_id, division_id, section_id, allocated_pba, source, deleted_at)
             VALUES (2570, 1, 1, 1, 1, NULL, NULL, ' . $orgA . ', NULL, 1000, \'manual\', NULL)'
        );
        $this->seedSnapshot($this->pdo, [
            'organization_id' => $orgA,
            'fiscal_year' => 2570,
            'snapshot_scope' => 'activity_item',
            'snapshot_date' => '2027-03-31',
            'fiscal_month' => 3,
            'plan_id' => 1,
            'project_id' => 1,
            'activity_id' => 1,
            'expense_type_id' => 1,
            'allocated_received' => 900,
            'transfer' => 100,
            'disbursed' => 250,
            'po_commitment' => 50,
            'pending' => 10,
            'remaining' => 790,
        ]);

        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $quarterTarget = $this->seedTarget($definition, [
            'fiscal_year' => 2570,
            'period_type' => 'quarterly',
            'period_value' => 1,
            'plan_id' => 1,
            'project_id' => 1,
            'activity_id' => 1,
            'target_value' => 100,
        ], [['organization_id' => $orgA, 'ownership_role' => 'lead']]);
        $yearlyTarget = $this->seedTarget($definition, ['fiscal_year' => 2570], [
            ['organization_id' => $orgA, 'ownership_role' => 'lead'],
        ]);
        $foreignTarget = $this->seedTarget($definition, ['fiscal_year' => 2570], [
            ['organization_id' => $orgB, 'ownership_role' => 'lead'],
        ]);

        $dashboard = $this->service()->dashboard(self::ADMIN, new KpiDashboardQueryDto(2570, null, null, '1'));
        $this->assertNotNull($dashboard);
        $this->assertSame('snapshot', $dashboard['data_source']);
        $this->assertSame('2027-03-31', $dashboard['as_of_date']);
        $this->assertCount(1, $dashboard['rows']);
        $this->assertSame($quarterTarget, (int) $dashboard['rows'][0]['id']);
        $this->assertEqualsWithDelta(31.0, (float) $dashboard['rows'][0]['budget_execution_pct'], 0.001);

        $yearly = $this->service()->dashboard(self::ADMIN, new KpiDashboardQueryDto(2570));
        $yearlyIds = array_map(static fn (array $row): int => (int) $row['id'], $yearly['rows']);
        $this->assertEqualsCanonicalizing([$yearlyTarget, $foreignTarget], $yearlyIds);
        foreach ($yearly['rows'] as $row) {
            $this->assertNull($row['budget_execution_pct'], 'yearly target has no plan grain');
        }

        $viewA = $this->grantedUser('viewer', $orgA);
        $scoped = $this->service()->dashboard($viewA, new KpiDashboardQueryDto(2570));
        $scopedIds = array_map(static fn (array $row): int => (int) $row['id'], $scoped['rows']);
        $this->assertSame([$yearlyTarget], $scopedIds);
        $this->assertSame('subtree', $scoped['scope']);

        $this->assertNull($this->service()->dashboard($viewA, new KpiDashboardQueryDto(2570, null, (string) $orgB)));
        $this->assertNotNull($this->service()->dashboard($viewA, new KpiDashboardQueryDto(2570, null, (string) $orgA)));
    }

    /** @test */
    public function actuals_list_filters_to_visible_targets(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $targetA = $this->seedTarget($definition, [], [['organization_id' => $orgA, 'ownership_role' => 'lead']]);
        $targetB = $this->seedTarget($definition, [], [['organization_id' => $orgB, 'ownership_role' => 'lead']]);

        $this->service()->recordActual(self::ADMIN, new RecordKpiActualDto($targetA, '10', '2027-01-15'));
        $this->service()->recordActual(self::ADMIN, new RecordKpiActualDto($targetB, '20', '2027-01-15'));

        $viewA = $this->grantedUser('viewer', $orgA);
        $rows = $this->service()->actuals($viewA, null, 2570);
        $this->assertCount(1, $rows);
        $this->assertSame($targetA, (int) $rows[0]['kpi_target_id']);

        $this->assertNull($this->service()->actuals($viewA, $targetB, null));
    }

    /** @test */
    public function publish_gate_blocks_quarterly_target_without_period_value(): void
    {
        // PR-07: a KPI row missing its period stops publish. The DTO would
        // 422 at the controller, but the service gate must also refuse so a
        // direct caller cannot write an unperioded quarterly target.
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);
        $orgA = $this->makeOrg(null, 0);

        $result = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            periodType: 'quarterly',
            periodValue: null,
            organizations: [['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => null, 'sub_target_note' => null]],
        ));
        $this->assertFalse($result['ok']);
        $this->assertSame('unpublishable_period', $result['error']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM kpi_targets')->fetchColumn());

        $gate = KpiService::publishGate(new UpsertKpiTargetDto(
            kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100',
            periodType: 'quarterly', periodValue: 5,
        ));
        $this->assertNotEmpty($gate);

        $yearly = KpiService::publishGate(new UpsertKpiTargetDto(
            kpiDefinitionId: $definition, fiscalYear: 2570, targetValue: '100',
            periodType: 'yearly', periodValue: null,
        ));
        $this->assertSame([], $yearly);
    }

    /** @test */
    public function bridge_owners_are_the_publish_source_of_truth(): void
    {
        // PR-07: ownership comes from kpi_target_organizations, not the
        // legacy single-owner column. A target published with bridge rows
        // must read back through the bridge for every co-owner.
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $source = $this->seedSource();
        $definition = $this->seedDefinition($source);

        $created = $this->service()->createTarget(self::ADMIN, new UpsertKpiTargetDto(
            kpiDefinitionId: $definition,
            fiscalYear: 2570,
            targetValue: '100',
            periodType: 'quarterly',
            periodValue: 2,
            organizations: [
                ['organization_id' => $orgA, 'ownership_role' => 'lead', 'sub_target_value' => '60', 'sub_target_note' => null],
                ['organization_id' => $orgB, 'ownership_role' => 'co_owner', 'sub_target_value' => '40', 'sub_target_note' => 'ร่วม'],
            ],
        ));
        $this->assertTrue($created['ok']);
        $rows = $this->ownerRows((int) $created['id']);
        $this->assertCount(2, $rows);
        $this->assertSame([$orgA, $orgB], array_map(static fn (array $r): int => (int) $r['organization_id'], $rows));
    }

    /** @return array{id:int,role:string} */
    private function grantedUser(string $roleCode, int $orgId): array
    {
        $user = $this->makeUser($roleCode);
        $this->grant($user['id'], $roleCode, 'organization', $orgId);

        return $user;
    }
}
