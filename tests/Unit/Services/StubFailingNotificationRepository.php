<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Repositories\NotificationRepository;

/**
 * NotificationRepository stub: delivery throws for the chosen users and
 * records every attempt, so one failing recipient is observable without a
 * real mail/queue backend (F4).
 */
final class StubFailingNotificationRepository extends NotificationRepository
{
    /** @var list<int> */
    public array $delivered = [];

    /** @var list<int> */
    public array $failed = [];

    /** @param list<int> $failUserIds */
    public function __construct(private readonly array $failUserIds = [])
    {
    }

    public function insert(array $data): int
    {
        $userId = (int) ($data['user_id'] ?? 0);
        if (in_array($userId, $this->failUserIds, true)) {
            $this->failed[] = $userId;
            throw new \RuntimeException('notification delivery failed');
        }
        $this->delivered[] = $userId;

        return Database::insert('notifications', $data);
    }
}
