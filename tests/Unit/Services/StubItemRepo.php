<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Repositories\BudgetRequestItemRepository;

class StubItemRepo extends BudgetRequestItemRepository
{
    public array $insertedItems = [];
    public bool $replaceUnsafeCalled = false;

    public function findByRequestId(int $requestId): array { return []; }
    public function insert(array $data): int { $this->insertedItems[] = $data; return 1; }
    public function replaceItems(int $requestId, array $itemRows): void { }
    public function replaceItemsUnsafe(int $requestId, array $itemRows): void { $this->replaceUnsafeCalled = true; }
    public function deleteByRequestId(int $requestId): bool { return true; }
    public function delete(int $id): bool { return true; }
}
