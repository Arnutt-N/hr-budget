<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Responses\ApiResponse;
use PhpParser\Node;
use PhpParser\NodeDumper;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

/**
 * Enforces RBAC coverage across all src/Api/Controllers/* public actions:
 * every public controller method must have a reachable resolver denial guard,
 * a Vault policy assertion, or appear in an explicit, categorized allowlist.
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
        'PlanVsActualController' => ['summary', 'hierarchy', 'export'],
        'QuarterlyPlanController' => ['list', 'vsActual'],
        'CommitmentController' => ['list', 'show', 'summary'],
        'MtefController' => ['summary', 'byAgency', 'nonBudgetaryFunds'],
        'StrategicController' => ['strategicLinks', 'expenditureNature'],
        'BudgetSnapshotController' => ['dates', 'latest'],
        'BudgetRequestController' => ['list', 'create', 'show', 'update', 'delete', 'submit', 'approve', 'reject'],
        'DashboardController' => ['summary', 'chartData'],
        'DisbursementRecordController' => ['create', 'show', 'update', 'expenseStructure'],
        'DisbursementSessionController' => ['list', 'create', 'show', 'delete', 'activities'],
        'FileController' => ['upload', 'list', 'download', 'delete'],

        // Pending U9 RBAC sweep (blocked on Issue #103 owner sign-off)
        'FiscalCodeReportController' => ['years', 'byExpenseCategory', 'byActivity', 'byParentRollup', 'byAgency'],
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

    /** @var array<string,array<string,string>> */
    private const VAULT_PERMISSIONS = [
        'VaultFolderController' => [
            'listFolders' => 'vault.view',
            'tree' => 'vault.view',
            'years' => 'vault.view',
            'listFiles' => 'vault.view',
            'initialize' => 'vault.manage',
            'create' => 'vault.manage',
            'delete' => 'vault.manage',
            'upload' => 'vault.manage',
        ],
        'VaultFileController' => ['download' => 'vault.view', 'delete' => 'vault.manage'],
    ];

    public function test_every_controller_action_has_a_guard_or_is_explicitly_tracked(): void
    {
        $controllerFiles = glob(dirname(__DIR__, 3) . '/src/Api/Controllers/*Controller.php') ?: [];
        $this->assertNotEmpty($controllerFiles);
        $uncovered = [];
        $staleAllowlist = [];
        $seenActions = [];

        foreach ($controllerFiles as $file) {
            $short = basename($file, '.php');
            $class = $this->parseClassFile($file, 'App\\Api\\Controllers\\' . $short);
            $allowed = array_merge(self::ALLOWLIST[$short] ?? [], self::ALLOWLIST[$short . '__pending'] ?? []);
            foreach ($class->getMethods() as $method) {
                $name = $method->name->toString();
                if (!$method->isPublic() || $name === '__construct') {
                    continue;
                }
                $seenActions[$short][] = $name;
                $hasCoverage = $this->hasResolverDenialGuard($method->stmts ?? [])
                    || isset(self::VAULT_PERMISSIONS[$short][$name])
                    || ($short === 'VaultFolderController' && $name === 'capabilities');
                $isAllowed = in_array($name, $allowed, true);
                if ($hasCoverage && $isAllowed) {
                    $staleAllowlist[] = "{$short}::{$name}";
                } elseif (!$hasCoverage && !$isAllowed) {
                    $uncovered[] = "{$short}::{$name}";
                }
            }
        }

        foreach (self::ALLOWLIST as $key => $methods) {
            $short = str_ends_with($key, '__pending') ? substr($key, 0, -strlen('__pending')) : $key;
            foreach ($methods as $method) {
                if (!in_array($method, $seenActions[$short] ?? [], true)) {
                    $staleAllowlist[] = "{$short}::{$method}";
                }
            }
        }

        $this->assertSame([], $uncovered, 'Controller actions need an explicit resolver denial guard or a documented exception.');
        $this->assertSame([], $staleAllowlist, 'Remove obsolete entries from ControllerRbacCoverageTest::ALLOWLIST.');
    }

    public function test_vault_actions_enforce_their_exact_permissions_before_work(): void
    {
        $directory = dirname(__DIR__, 3) . '/src/Api/Controllers';
        foreach (self::VAULT_PERMISSIONS as $controller => $permissions) {
            $class = $this->parseClassFile("{$directory}/{$controller}.php", 'App\\Api\\Controllers\\' . $controller);
            $isFolder = $controller === 'VaultFolderController';
            foreach ($permissions as $action => $permission) {
                $method = $this->getMethod($class, $action);
                $this->assertTrue($method->isPublic(), "{$controller}::{$action} must be public.");
                $label = "{$controller}::{$action}";
                $this->assertStatementShape($method, '$user = AuthMiddleware::require();', true);
                $try = $method->stmts[1] ?? null;
                $this->assertInstanceOf(Node\Stmt\TryCatch::class, $try, $label);
                if ($isFolder) {
                    $guard = "\$this->authorize(\$user, '{$permission}');";
                    $this->assertSameAst($this->fixtureStatements($guard), array_slice($try->stmts, 0, 1), $label);
                } else {
                    $this->assertVaultPolicyGuard($try->stmts[0] ?? null, "'{$permission}'", $label);
                }
            }
        }
    }

    public function test_vault_folder_authorize_and_capabilities_use_the_same_policy(): void
    {
        $class = $this->parseClassFile(
            dirname(__DIR__, 3) . '/src/Api/Controllers/VaultFolderController.php',
            'App\\Api\\Controllers\\VaultFolderController',
        );
        $authorize = $this->getMethod($class, 'authorize');
        $this->assertTrue($authorize->isPrivate());
        $this->assertCount(1, $authorize->stmts ?? []);
        $this->assertVaultPolicyGuard($authorize->stmts[0] ?? null, '$permission', 'VaultFolderController::authorize');

        $capabilities = $this->getMethod($class, 'capabilities');
        $this->assertTrue($capabilities->isPublic());
        $this->assertStatementShape($capabilities, <<<'PHP'
            $user = AuthMiddleware::require();
            ApiResponse::ok([
                'read' => $this->policy->allows($user, 'vault.view'),
                'write' => $this->policy->allows($user, 'vault.manage'),
            ]);
            PHP);
    }

    private function assertVaultPolicyGuard(?Node\Stmt $guard, string $permissionExpression, string $label): void
    {
        $this->assertInstanceOf(Node\Stmt\If_::class, $guard, $label);
        $this->assertSame([], $guard->elseifs, $label);
        $this->assertNull($guard->else, $label);
        $expected = $this->fixtureStatements("if (!\$this->policy->allows(\$user, {$permissionExpression})) {}")[0];
        $this->assertInstanceOf(Node\Stmt\If_::class, $expected);
        $this->assertSameAst([$expected->cond], [$guard->cond], $label);

        $response = $this->responseCall($guard->stmts[0] ?? null);
        $this->assertNotNull($response, $label);
        $this->assertSame('forbidden', $response->name->toString(), $label);
        $this->assertTrue($this->hasExplicitDenial($guard->stmts), $label);
    }

    public function test_vault_policy_requires_global_scope_except_for_legacy_admin(): void
    {
        $policy = $this->parseClassFile(dirname(__DIR__, 3) . '/src/Services/VaultAccessPolicy.php', 'App\\Services\\VaultAccessPolicy');
        $this->assertStatementShape($this->getMethod($policy, 'allows'), <<<'PHP'
            if (($user['role'] ?? '') === 'admin') {
                return true;
            }
            return $this->resolver->resolveForPermission((int) ($user['id'] ?? 0), $permission)['hasAll'];
            PHP);
    }

    public function test_guard_detector_recognizes_explicit_denials(): void
    {
        $this->assertGuardShape(true, 'top-level forbidden and return', <<<'PHP'
            if (!$this->resolver->can($user, 'fixture.read')) { ApiResponse::forbidden(); return; }
            PHP);
        $this->assertGuardShape(true, 'try-wrapped terminating forbidden', <<<'PHP'
            try {
                if (!$this->scopeResolver->can($user, 'fixture.read')) { ApiResponse::forbidden(); }
            } catch (\Throwable $e) { handle_error(); }
            PHP);
        $this->assertGuardShape(true, 'explicit 403 followed by return', <<<'PHP'
            if (!$this->resolver->can($user, 'fixture.read')) { ApiResponse::error('Denied', 403, null, false); return; }
            PHP);
        $this->assertGuardShape(true, 'explicit 403 followed by exit', <<<'PHP'
            if (!$this->resolver->can($user, 'fixture.read')) { ApiResponse::error(status: 403, exit: false, message: 'Denied'); exit; }
            PHP);
    }

    public function test_guard_detector_rejects_non_denials(): void
    {
        $cases = [
            'discarded permission result' => '$this->resolver->can($user, "fixture.read");',
            'missing response' => 'if (!$this->resolver->can($user, "fixture.read")) { return; }',
            'no termination or response' => 'if (!$this->resolver->can($user, "fixture.read")) { log_it(); }',
            'non-403 response' => 'if (!$this->resolver->can($user, "fixture.read")) { ApiResponse::error("Failed", 500); return; }',
            'response after return' => 'if (!$this->resolver->can($user, "fixture.read")) { return; ApiResponse::forbidden(); }',
            'response falls through' => 'if (!$this->resolver->can($user, "fixture.read")) { ApiResponse::forbidden("Denied", false); }',
            'wrong response class' => 'if (!$this->resolver->can($user, "fixture.read")) { OtherResponse::forbidden(); return; }',
            'permission call not negated' => 'if ($this->resolver->can($user, "fixture.read")) { ApiResponse::forbidden(); }',
            'permission callable reference' => 'if (!$this->resolver->can(...)) { ApiResponse::forbidden(); }',
            'response callable reference' => 'if (!$this->resolver->can($user, "fixture.read")) { ApiResponse::forbidden(...); return; }',
        ];
        foreach ($cases as $label => $body) {
            $this->assertGuardShape(false, $label, $body);
        }
    }

    public function test_guard_detector_rejects_guards_outside_the_reachable_statement_path(): void
    {
        $guard = 'if (!$this->resolver->can($user, "fixture.read")) { ApiResponse::forbidden(); return; }';
        $cases = [
            'after return' => 'return; ' . $guard,
            'after throw' => 'throw new \\LogicException(); ' . $guard,
            'after exit' => 'exit; ' . $guard,
            'after terminating response' => 'ApiResponse::ok(); ' . $guard,
            'after both branches return' => 'if ($fixture) { return; } else { return; } ' . $guard,
            'inside a conditional block' => 'if (false) { ' . $guard . ' }',
            'inside a deferred function' => '$callback = function () { ' . $guard . ' };',
            'after try body returns' => 'try { return; ' . $guard . ' } catch (\\Throwable $e) { handle_error(); }',
            'only inside a catch' => 'try { work(); } catch (\\Throwable $e) { ' . $guard . ' }',
        ];
        foreach ($cases as $label => $body) {
            $this->assertGuardShape(false, $label, $body);
        }
    }

    private function assertGuardShape(bool $expected, string $label, string $body): void
    {
        $this->assertSame($expected, $this->hasResolverDenialGuard($this->fixtureStatements($body)), $label);
    }

    /** @param list<Node\Stmt> $statements */
    private function hasResolverDenialGuard(array $statements): bool
    {
        // ponytail: Only inspect action and try bodies. Add control-flow analysis if new guard patterns need it.
        foreach ($statements as $statement) {
            if ($statement instanceof Node\Stmt\If_ && $statement->cond instanceof Node\Expr\BooleanNot
                && $this->isResolverCanCall($statement->cond->expr) && $this->hasExplicitDenial($statement->stmts)) {
                return true;
            }
            if ($statement instanceof Node\Stmt\TryCatch && $statement->finally === null
                && $this->hasResolverDenialGuard($statement->stmts)) {
                return true;
            }
            if ($this->statementTerminates($statement)) {
                return false;
            }
        }
        return false;
    }

    private function isResolverCanCall(Node\Expr $expr): bool
    {
        return $expr instanceof Node\Expr\MethodCall
            && $expr->name instanceof Node\Identifier && $expr->name->toString() === 'can'
            && $expr->var instanceof Node\Expr\PropertyFetch
            && $expr->var->name instanceof Node\Identifier
            && in_array($expr->var->name->toString(), ['resolver', 'scopeResolver'], true)
            && $expr->var->var instanceof Node\Expr\Variable && $expr->var->var->name === 'this'
            && !$expr->isFirstClassCallable();
    }

    /** @param list<Node\Stmt> $statements */
    private function hasExplicitDenial(array $statements): bool
    {
        $response = $this->responseCall($statements[0] ?? null);
        if ($response === null) {
            return false;
        }
        $status = $this->argument($response, 'status', 1)?->value;
        $denies = $response->name->toString() === 'forbidden'
            || ($response->name->toString() === 'error' && $status instanceof Node\Scalar\LNumber && $status->value === 403);
        $next = $statements[1] ?? null;

        return $denies && ($this->responseExits($response)
            || ($next instanceof Node\Stmt\Return_ && $next->expr === null)
            || ($next instanceof Node\Stmt\Expression && $next->expr instanceof Node\Expr\Exit_));
    }

    /** @param list<Node\Stmt> $statements */
    private function blockTerminates(array $statements): bool
    {
        foreach ($statements as $statement) {
            if ($this->statementTerminates($statement)) {
                return true;
            }
        }
        return false;
    }

    private function statementTerminates(Node\Stmt $statement): bool
    {
        if ($statement instanceof Node\Stmt\Expression) {
            $response = $this->responseCall($statement);
            return $statement->expr instanceof Node\Expr\Throw_ || $statement->expr instanceof Node\Expr\Exit_
                || ($response !== null && $this->responseExits($response));
        }
        if ($statement instanceof Node\Stmt\If_) {
            return $this->conditionalTerminates($statement);
        }
        if ($statement instanceof Node\Stmt\TryCatch) {
            return $this->blockTerminates($statement->finally->stmts ?? [])
                || ($this->blockTerminates($statement->stmts) && $this->branchesTerminate($statement->catches));
        }
        return $statement instanceof Node\Stmt\Return_;
    }

    private function conditionalTerminates(Node\Stmt\If_ $statement): bool
    {
        foreach ([$statement, ...$statement->elseifs] as $branch) {
            if ($this->isLiteralBool($branch->cond, false)) {
                continue;
            }
            if (!$this->blockTerminates($branch->stmts)) {
                return false;
            }
            if ($this->isLiteralBool($branch->cond, true)) {
                return true;
            }
        }
        return $statement->else !== null && $this->blockTerminates($statement->else->stmts);
    }

    /** @param list<Node\Stmt\Catch_> $branches */
    private function branchesTerminate(array $branches): bool
    {
        foreach ($branches as $branch) {
            if (!$this->blockTerminates($branch->stmts)) {
                return false;
            }
        }
        return true;
    }

    private function responseCall(?Node\Stmt $statement): ?Node\Expr\StaticCall
    {
        $expr = $statement instanceof Node\Stmt\Expression ? $statement->expr : null;
        if (!$expr instanceof Node\Expr\StaticCall || !$expr->class instanceof Node\Name
            || $expr->class->toString() !== ApiResponse::class || !$expr->name instanceof Node\Identifier
            || $expr->isFirstClassCallable()) {
            return null;
        }
        foreach ($expr->getArgs() as $argument) {
            if ($argument->unpack) {
                return null;
            }
        }
        return $expr;
    }

    private function responseExits(Node\Expr\StaticCall $response): bool
    {
        $position = match ($response->name->toString()) {
            'noContent' => 0,
            'created', 'unauthorized', 'forbidden', 'notFound' => 1,
            'ok', 'validationFailed' => 2,
            'error' => 3,
            default => null,
        };
        if ($position === null) {
            return false;
        }
        $exit = $this->argument($response, 'exit', $position);
        return $exit === null || $this->isLiteralBool($exit->value, true);
    }

    private function argument(Node\Expr\StaticCall $call, string $name, int $position): ?Node\Arg
    {
        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->name?->toString() === $name || ($argument->name === null && $index === $position)) {
                return $argument;
            }
        }
        return null;
    }

    private function isLiteralBool(Node\Expr $expr, bool $value): bool
    {
        return $expr instanceof Node\Expr\ConstFetch && strtolower($expr->name->toString()) === ($value ? 'true' : 'false');
    }

    private function parseClassFile(string $file, string $class): Node\Stmt\Class_
    {
        $source = file_get_contents($file);
        $this->assertNotFalse($source, "Cannot read {$file}.");
        return $this->parseClass($source, $class);
    }

    private function parseClass(string $source, string $class): Node\Stmt\Class_
    {
        $node = (new NodeFinder())->findFirst(
            $this->parse($source),
            static fn (Node $node): bool => $node instanceof Node\Stmt\Class_ && $node->namespacedName?->toString() === $class,
        );
        $this->assertInstanceOf(Node\Stmt\Class_::class, $node, $class);
        return $node;
    }

    /** @return list<Node\Stmt> */
    private function parse(string $source): array
    {
        $factory = new ParserFactory();
        $parser = method_exists($factory, 'createForNewestSupportedVersion')
            ? $factory->createForNewestSupportedVersion()
            : $factory->create(ParserFactory::PREFER_PHP7);
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        return $traverser->traverse($parser->parse($source) ?? []);
    }

    private function getMethod(Node\Stmt\Class_ $class, string $name): Node\Stmt\ClassMethod
    {
        $method = $class->getMethod($name);
        $this->assertInstanceOf(Node\Stmt\ClassMethod::class, $method, "{$class->name}::{$name}");
        return $method;
    }

    /** @return list<Node\Stmt> */
    private function fixtureStatements(string $body): array
    {
        $preamble = <<<'PHP'
            <?php
            namespace Tests\Unit\Api;
            use App\Api\Middleware\AuthMiddleware;
            use App\Api\Responses\ApiResponse;
            PHP;
        $namespace = $this->parse($preamble . "\n" . $body)[0];
        $this->assertInstanceOf(Node\Stmt\Namespace_::class, $namespace);
        return array_slice($namespace->stmts, 2);
    }

    private function assertStatementShape(Node\Stmt\ClassMethod $method, string $expected, bool $firstOnly = false): void
    {
        $statements = $method->stmts ?? [];
        $this->assertSameAst($this->fixtureStatements($expected), $firstOnly ? array_slice($statements, 0, 1) : $statements, $method->name->toString());
    }

    /** @param list<Node\Stmt> $expected @param list<Node\Stmt> $actual */
    private function assertSameAst(array $expected, array $actual, string $label): void
    {
        $dumper = new NodeDumper();
        $this->assertTrue($dumper->dump($expected) === $dumper->dump($actual), "Unexpected statement shape in {$label}.");
    }
}
