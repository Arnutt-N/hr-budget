<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Enforces RBAC coverage across all src/Api/Controllers/* public actions:
 * every public controller method must either call ->can() directly or appear
 * in an explicit, categorized allowlist (so new endpoints cannot silently skip RBAC).
 */
final class ControllerRbacCoverageTest extends TestCase
{
    /** @var array<string,list<string>> */
    private const ALLOWLIST = [
        // Public / auth / self-service endpoints
        'AuthController' => ['login', 'logout', 'me'],
        'ThaIdController' => ['status', 'flash', 'login', 'callback'],
        'MeController' => ['permissions'],
        'NotificationController' => ['list', 'unreadCount', 'markRead', 'markAllRead'],

        // Service-enforced RBAC / org-scope endpoints
        'AnalyticsController' => ['comparison', 'forecast', 'requestVsApproved'],
        'ApprovalChainController' => ['approve', 'reject'],
        'BudgetExecutionController' => ['report', 'years', 'export'],
        'BudgetRequestController' => ['list', 'create', 'show', 'update', 'delete', 'submit', 'approve', 'reject'],
        'DashboardController' => ['summary', 'chartData'],
        'DisbursementRecordController' => ['create', 'show', 'update', 'expenseStructure'],
        'DisbursementSessionController' => ['list', 'create', 'show', 'delete', 'activities'],
        'FileController' => ['upload', 'list', 'download', 'delete'],
        'FiscalYearController' => ['list', 'create', 'show', 'update', 'delete', 'setCurrent'],

        // Pending U9 RBAC sweep (blocked on Issue #103 owner sign-off)
        'FiscalCodeReportController' => ['years', 'byExpenseCategory', 'byActivity', 'byParentRollup', 'byAgency'],
        'VaultFileController' => ['download', 'delete'],
        'VaultFolderController' => ['listFolders', 'tree', 'years', 'initialize', 'create', 'delete', 'listFiles', 'upload'],
        'AllowanceTypeController' => ['list', 'show', 'update', 'create', 'delete', 'listRates', 'createRate', 'updateRate', 'deleteRate'],
        'BudgetCategoryController' => ['list', 'tree', 'create', 'show', 'update', 'delete', 'listItems', 'createItem', 'updateItem', 'deleteItem', 'restoreItem'],
        'BudgetTargetController' => ['list', 'create', 'show', 'update', 'delete'],
        'DivisionController' => ['list', 'create', 'show', 'update', 'delete'],
        'OrganizationController' => ['list', 'create', 'show', 'update', 'delete'],
        'PersonnelAllowanceController' => ['list', 'create', 'update', 'delete'],
        'PersonnelAssignmentController' => ['list', 'create', 'update', 'delete'],
        'PersonnelBudgetController' => ['compute'],
        'PersonnelBudgetPolicyController' => ['list', 'create', 'update'],
        'PlanController' => ['list', 'create', 'show', 'update', 'delete'],
        'PositionAllowanceController' => ['listByPosition', 'create', 'update', 'delete'],
        'PositionController' => ['list', 'create', 'show', 'update', 'delete', 'listVersions', 'createVersion', 'updateVersion'],
        'SalaryRaiseController' => ['listRounds', 'createRound', 'setIncludeInBudget', 'listProgress', 'markProgress', 'seedProgress'],
        'SalaryScaleController' => ['list', 'create', 'update', 'delete'],
        'TargetTypeController' => ['list', 'create', 'show', 'update', 'delete'],
        'VacancyRecruitmentController' => ['list', 'create', 'update', 'delete'],
    ];

    public function test_every_controller_action_uses_can_or_explicit_allowlist(): void
    {
        $controllerFiles = glob(dirname(__DIR__, 3) . '/src/Api/Controllers/*Controller.php') ?: [];
        $this->assertNotEmpty($controllerFiles);

        $uncovered = [];
        $staleAllowlist = [];

        $seenActions = [];
        foreach ($controllerFiles as $file) {
            $short = basename($file, '.php');
            $class = 'App\\Api\\Controllers\\' . $short;
            $rc = new ReflectionClass($class);
            $lines = file($file) ?: [];
            $allowed = self::ALLOWLIST[$short] ?? [];

            foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || $method->isConstructor()) {
                    continue;
                }
                $name = $method->getName();
                $seenActions[$short][] = $name;

                $body = implode('', array_slice(
                    $lines,
                    $method->getStartLine() - 1,
                    $method->getEndLine() - $method->getStartLine() + 1
                ));

                $hasCan = str_contains($body, '->can(');
                if ($hasCan) {
                    if (in_array($name, $allowed, true)) {
                        $staleAllowlist[] = "{$short}::{$name}";
                    }
                    continue;
                }

                if (!in_array($name, $allowed, true)) {
                    $uncovered[] = "{$short}::{$name}";
                }
            }
        }

        foreach (self::ALLOWLIST as $short => $methods) {
            foreach ($methods as $m) {
                if (!in_array($m, $seenActions[$short] ?? [], true)) {
                    $staleAllowlist[] = "{$short}::{$m}";
                }
            }
        }

        $this->assertSame([], $uncovered, 'New controller actions must call AccessScopeResolver::can() or be explicitly allowlisted.');
        $this->assertSame([], $staleAllowlist, 'Remove obsolete entries from ControllerRbacCoverageTest::ALLOWLIST.');
    }
}
