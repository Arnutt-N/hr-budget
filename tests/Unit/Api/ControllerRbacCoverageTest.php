<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Enforces RBAC coverage across all src/Api/Controllers/* public actions:
 * every public controller method must either call ->can() in executable code
 * or appear in an explicit, categorized allowlist.
 */
final class ControllerRbacCoverageTest extends TestCase
{
    /** @var array<string,list<string>> */
    private const ALLOWLIST = [
        // Public / auth / self-service / intentional authenticated-read endpoints
        'AuthController' => ['login', 'logout', 'me'],
        'ThaIdController' => ['status', 'flash', 'login', 'callback'],
        'MeController' => ['permissions'],
        'NotificationController' => ['list', 'unreadCount', 'markRead', 'markAllRead'],
        'FiscalYearController' => ['list'],

        // Service-enforced RBAC / org-scope endpoints
        'AnalyticsController' => ['comparison', 'forecast', 'requestVsApproved'],
        'ApprovalChainController' => ['approve', 'reject'],
        'BudgetExecutionController' => ['report', 'years', 'export'],
        'BudgetRequestController' => ['list', 'create', 'show', 'update', 'delete', 'submit', 'approve', 'reject'],
        'DashboardController' => ['summary', 'chartData'],
        'DisbursementRecordController' => ['create', 'show', 'update', 'expenseStructure'],
        'DisbursementSessionController' => ['list', 'create', 'show', 'delete', 'activities'],
        'FileController' => ['upload', 'list', 'download', 'delete'],

        // Pending U9 RBAC sweep (blocked on Issue #103 owner sign-off)
        'FiscalCodeReportController' => ['years', 'byExpenseCategory', 'byActivity', 'byParentRollup', 'byAgency'],
        'VaultFileController' => ['download', 'delete'],
        'VaultFolderController' => ['listFolders', 'tree', 'years', 'initialize', 'create', 'delete', 'listFiles', 'upload'],
        'AllowanceTypeController' => ['list', 'show', 'update', 'create', 'delete', 'listRates', 'createRate', 'updateRate', 'deleteRate'],
        'BudgetCategoryController' => ['list', 'tree', 'create', 'show', 'update', 'delete', 'listItems', 'createItem', 'updateItem', 'deleteItem', 'restoreItem'],
        'BudgetTargetController' => ['list', 'create', 'show', 'update', 'delete'],
        'DivisionController' => ['list', 'create', 'show', 'update', 'delete'],
        'FiscalYearController__pending' => ['create', 'show', 'update', 'delete', 'setCurrent'],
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
            $allowed = array_merge(
                self::ALLOWLIST[$short] ?? [],
                self::ALLOWLIST[$short . '__pending'] ?? [],
            );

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

                $hasCan = $this->methodCallsResolverCan($body);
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

        foreach (self::ALLOWLIST as $key => $methods) {
            $short = str_ends_with($key, '__pending') ? substr($key, 0, -strlen('__pending')) : $key;
            foreach ($methods as $m) {
                if (!in_array($m, $seenActions[$short] ?? [], true)) {
                    $staleAllowlist[] = "{$short}::{$m}";
                }
            }
        }

        $this->assertSame([], $uncovered, 'New controller actions must call AccessScopeResolver::can() or be explicitly allowlisted.');
        $this->assertSame([], $staleAllowlist, 'Remove obsolete entries from ControllerRbacCoverageTest::ALLOWLIST.');
    }

    private function methodCallsResolverCan(string $methodSource): bool
    {
        $tokens = array_values(array_filter(
            token_get_all("<?php\n" . $methodSource),
            static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ));
        $count = count($tokens);
        for ($i = 0; $i < $count - 4; $i++) {
            $t0 = $tokens[$i];
            $t1 = $tokens[$i + 1];
            $t2 = $tokens[$i + 2];
            $t3 = $tokens[$i + 3];
            $t4 = $tokens[$i + 4];
            if (is_array($t0) && $t0[0] === T_VARIABLE && $t0[1] === '$this'
                && is_array($t1) && $t1[0] === T_OBJECT_OPERATOR
                && is_array($t2) && $t2[0] === T_STRING && in_array($t2[1], ['resolver', 'scopeResolver'], true)
                && is_array($t3) && $t3[0] === T_OBJECT_OPERATOR
                && is_array($t4) && $t4[0] === T_STRING && $t4[1] === 'can'
                && ($tokens[$i + 5] ?? null) === '('
            ) {
                return true;
            }
        }
        return false;
    }
}
