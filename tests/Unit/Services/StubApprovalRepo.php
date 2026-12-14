<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Repositories\BudgetRequestApprovalRepository;

class StubApprovalRepo extends BudgetRequestApprovalRepository
{
    public array $logs = [];

    public function log(int $requestId, string $action, int $userId, ?string $note = null): int {
        $this->logs[] = ['request_id' => $requestId, 'action' => $action, 'user_id' => $userId, 'note' => $note];
        return count($this->logs);
    }
    public function findByRequestId(int $requestId): array { return []; }
}
