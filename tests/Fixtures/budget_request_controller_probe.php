<?php

declare(strict_types=1);

namespace App\Api\Middleware {
    final class AuthMiddleware
    {
        public static function require(): array
        {
            return ['id' => 5, 'role' => $GLOBALS['probeRole']];
        }
    }
}

namespace Tests\Fixtures {
    /** Serves php://input from a string; the CLI has no request body. */
    final class FakeInputStream
    {
        public static string $body = '';
        /** @var resource|null */
        public $context;
        private int $position = 0;

        public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
        {
            return $path === 'php://input';
        }

        public function stream_read(int $count): string
        {
            $chunk = substr(self::$body, $this->position, $count);
            $this->position += strlen($chunk);
            return $chunk;
        }

        public function stream_eof(): bool
        {
            return $this->position >= strlen(self::$body);
        }

        /** @return array<string,mixed> */
        public function stream_stat(): array
        {
            return [];
        }
    }
}

namespace {
    use App\Api\Controllers\BudgetRequestController;
    use App\Api\Responses\ApiResponse;
    use App\Core\Database;
    use App\Dtos\BudgetRequestItemDto;
    use App\Dtos\CreateBudgetRequestDto;
    use App\Services\BudgetRequestService;
    use Tests\Fixtures\FakeInputStream;
    use Tests\Support\BudgetRequestSchema;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    $scenario = json_decode((string) base64_decode($argv[1] ?? '', true), true, 512, JSON_THROW_ON_ERROR);
    $GLOBALS['probeRole'] = $scenario['role'] ?? 'admin';

    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    Database::setInstance($db);
    $db->exec(
        "CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
         CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER, name_th TEXT);
         CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, is_active INTEGER DEFAULT 1);
         CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT);
         CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
         CREATE TABLE user_access_grants (
            id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER,
            scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER DEFAULT 1
         );"
    );
    BudgetRequestSchema::create($db);

    if (isset($scenario['ceiling'])) {
        $db->prepare('INSERT INTO budget_allocations (fiscal_year, organization_id, allocated_received) VALUES (2569, 1, ?)')
            ->execute([$scenario['ceiling']]);
    }

    if (isset($scenario['seed'])) {
        (new BudgetRequestService())->create(
            5,
            new CreateBudgetRequestDto($scenario['seed']['title'], 2569, $scenario['seed']['org_id'] ?? null, [
                new BudgetRequestItemDto('Item A', '1', '100'),
            ], $scenario['seed']['idempotency_key'] ?? null),
            'admin',
        );
    }

    if (!empty($scenario['ceiling_unreadable'])) {
        $db->exec('DROP TABLE budget_allocations');
    }

    if (!empty($scenario['items_unwritable'])) {
        $db->exec('DROP TABLE budget_request_items');
    }

    register_shutdown_function(static function () use ($db): void {
        $rows = $db->query('SELECT id, request_title, revision, idempotency_key, total_amount, org_id FROM budget_requests ORDER BY id')
            ->fetchAll(\PDO::FETCH_ASSOC);
        echo "\nRESULT=" . json_encode(
            ['status' => ApiResponse::$lastStatus, 'body' => ApiResponse::$lastBody, 'rows' => $rows],
            JSON_UNESCAPED_UNICODE,
        );
    });

    FakeInputStream::$body = (string) $scenario['body'];
    stream_wrapper_unregister('php');
    stream_wrapper_register('php', FakeInputStream::class);

    $controller = new BudgetRequestController();
    if ($scenario['action'] === 'create') {
        $controller->create();
    } else {
        $controller->update((string) ($scenario['id'] ?? '1'));
    }
}
