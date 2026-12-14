<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Repositories\BudgetRequestRepository;

class StubRequestRepo extends BudgetRequestRepository
{
    public ?array $lastFindById = null;
    public ?int $insertResult = null;
    public ?array $insertCalledWith = null;
    public ?array $lastUpdateData = null;
    public bool $deleteCalled = false;
    public bool $deleteWhereStatusCalled = false;
    private ?array $findByIdReturn;
    private bool $updateWhereStatusResult = true;
    private bool $updateWhereRevisionResult = true;
    private bool $deleteWhereStatusResult = true;
    /** @var array<string,array> "userId:key" -> stored row */
    public array $idempotencyRows = [];

    public function __construct(?array $findByIdReturn = []) {
        $this->findByIdReturn = $findByIdReturn;
    }

    public function setUpdateWhereStatusResult(bool $result): void {
        $this->updateWhereStatusResult = $result;
    }

    public function setUpdateWhereRevisionResult(bool $result): void {
        $this->updateWhereRevisionResult = $result;
    }

    public function setDeleteWhereStatusResult(bool $result): void {
        $this->deleteWhereStatusResult = $result;
    }

    public function findById(int $id): ?array { $this->lastFindById = ['id' => $id]; return $this->findByIdReturn; }
    public function insert(array $data): int {
        $this->insertCalledWith = $data;
        $id = $this->insertResult ?? 1;
        if (!empty($data['idempotency_key'])) {
            $this->idempotencyRows[($data['created_by'] ?? 0) . ':' . $data['idempotency_key']] = ['id' => $id, 'content_hash' => $data['content_hash'] ?? null];
        }
        return $id;
    }
    public function update(int $id, array $data): bool { $this->lastUpdateData = ['id' => $id, 'data' => $data]; return true; }
    public function updateWhereStatus(int $id, string $expectedStatus, array $data): bool {
        $this->lastUpdateData = ['id' => $id, 'expected_status' => $expectedStatus, 'data' => $data];
        return $this->updateWhereStatusResult;
    }
    public function updateWhereRevision(int $id, string $expectedStatus, int $expectedRevision, array $data): bool {
        $this->lastUpdateData = ['id' => $id, 'expected_status' => $expectedStatus, 'expected_revision' => $expectedRevision, 'data' => $data];
        return $this->updateWhereRevisionResult;
    }
    public function findByIdempotencyKey(int $userId, string $key): ?array {
        return $this->idempotencyRows["{$userId}:{$key}"] ?? null;
    }
    public function delete(int $id): bool { $this->deleteCalled = true; return true; }
    public function deleteWhereStatus(int $id, string $expectedStatus): bool {
        $this->deleteWhereStatusCalled = true;
        return $this->deleteWhereStatusResult;
    }
    public function findAll(array $filters, int $limit, int $offset): array { return []; }
    public function count(array $filters): int { return 0; }
}
