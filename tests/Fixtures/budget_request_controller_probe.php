<?php

declare(strict_types=1);

/**
 * Drives BudgetRequestController in its own process, because its actions take
 * no $exit flag and ApiResponse::error() calls exit(). Same shape as
 * vault_endpoint_probe.php; the real service and repositories run on SQLite.
 *
 * argv[1] is base64(json): {action: create|update, body: <raw request body>,
 * seed?: {title, idempotency_key?, org_id?}, ceiling?: <amount for org 1, 2569>,
 * ceiling_unreadable?: bool}. A seed request (id 1, revision 1, one item of
 * 100) is created through the service before the action runs. The last stdout line is
 * RESULT=<json> with the response status/body and the request rows left behind.
 */

namespace App\Api\Middleware {
    final class AuthMiddleware
    {
        public static function require(): array
        {
            return ['id' => 5, 'role' => 'admin'];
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

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    $scenario = json_decode((string) base64_decode($argv[1] ?? '', true), true, 512, JSON_THROW_ON_ERROR);

    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    Database::setInstance($db);
    $db->exec(
        "CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
         CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER, name_th TEXT);
         CREATE TABLE budget_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, request_title TEXT, request_status TEXT,
            current_level INTEGER, total_amount TEXT DEFAULT '0.00', created_by INTEGER, org_id INTEGER,
            revision INTEGER NOT NULL DEFAULT 0, idempotency_key TEXT, content_hash TEXT,
            approved_at TEXT, rejected_at TEXT, rejected_reason TEXT
         );
         CREATE UNIQUE INDEX uidx_budget_requests_idem
            ON budget_requests (created_by, idempotency_key) WHERE idempotency_key IS NOT NULL;
         CREATE TABLE budget_request_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT, budget_request_id INTEGER,
            category_item_id INTEGER, item_name TEXT, quantity TEXT, unit_price TEXT, amount TEXT, remark TEXT
         );
         CREATE TABLE budget_allocations (
            id INTEGER PRIMARY KEY AUTOINCREMENT, fiscal_year INTEGER, organization_id INTEGER,
            allocated_received TEXT DEFAULT '0.00', transfer_in TEXT DEFAULT '0.00', transfer_out TEXT DEFAULT '0.00',
            status TEXT DEFAULT 'active', deleted_at TEXT
         );
         CREATE TABLE budget_request_approvals (
            id INTEGER PRIMARY KEY, budget_request_id INTEGER, action TEXT,
            level INTEGER, user_id INTEGER, note TEXT, created_at TEXT
         );"
    );

    // ceiling: seeds one 2569 allocation for org 1 with that amount.
    // ceiling_unreadable: drops the table AFTER the seed request is stored, so the ceiling cannot be read.
    if (isset($scenario['ceiling'])) {
        $db->prepare('INSERT INTO budget_allocations (fiscal_year, organization_id, allocated_received) VALUES (2569, 1, ?)')
            ->execute([$scenario['ceiling']]);
    }

    if (isset($scenario['seed'])) {
        (new BudgetRequestService())->create(
            5,
            new CreateBudgetRequestDto($scenario['seed']['title'], 2569, $scenario['seed']['org_id'] ?? null, [
                new BudgetRequestItemDto('Item A', '1', '100'),
            ]),
            'admin',
            $scenario['seed']['idempotency_key'] ?? null,
        );
    }

    if (!empty($scenario['ceiling_unreadable'])) {
        $db->exec('DROP TABLE budget_allocations');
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
        $controller->update('1');
    }
}
