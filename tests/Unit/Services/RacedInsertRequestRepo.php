<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

/** A same-key request commits while ours is inserting: the UNIQUE index refuses ours. */
class RacedInsertRequestRepo extends StubRequestRepo
{
    public int $insertAttempts = 0;

    /** @param array{id:int,content_hash:?string}|null $winner */
    public function __construct(private readonly ?array $winner)
    {
        parent::__construct([]);
    }

    public function findByIdempotencyKey(int $userId, string $key): ?array
    {
        return $this->insertAttempts > 0 ? $this->winner : null;
    }

    public function insert(array $data): int
    {
        $this->insertAttempts++;
        $message = "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-k' for key 'budget_requests.uq_budget_requests_creator_idem'";
        $e = new \PDOException($message);
        $e->errorInfo = ['23000', 1062, "Duplicate entry '5-k' for key 'budget_requests.uq_budget_requests_creator_idem'"];
        throw $e;
    }
}
