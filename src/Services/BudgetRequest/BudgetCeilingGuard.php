<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

use App\Core\Database;

/**
 * Keeps the live requests of a (fiscal year, organization) bucket within what the bucket
 * received plus transfers in, minus transfers out.
 */
final class BudgetCeilingGuard
{
    /**
     * Runs $write in a new transaction whose first statement locks the organization's
     * allocation rows. InnoDB's default REPEATABLE READ fixes the snapshot at the first
     * plain SELECT, and a locking read pins none, so a writer that waited here reads the
     * previous writer's commit afterwards. Inside an outer transaction the lock could not
     * be that first statement, so it refuses.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function withLock(int $orgId, callable $write): mixed
    {
        if (Database::inTransaction()) {
            throw new NestedCeilingLockException();
        }

        return Database::transaction(function () use ($orgId, $write): mixed {
            $this->lock($orgId);

            return $write();
        });
    }

    /**
     * Refuses a request whose total, added to the other live requests of its bucket,
     * would pass the ceiling. $requestId names a stored request to leave out of that sum,
     * so an edit can be checked after its own row was written. A bucket with nothing
     * received or transferred has no ceiling configured.
     *
     * @throws BudgetCeilingExceededException
     * @throws BudgetCeilingUnavailableException
     */
    public function assertFits(int $fiscalYear, int $orgId, string $requestTotal, int $requestId = 0): void
    {
        try {
            $alloc = Database::queryOne(
                "SELECT COUNT(*) AS cnt,
                        COALESCE(SUM(allocated_received), 0) AS rec,
                        COALESCE(SUM(transfer_in), 0) AS tin,
                        COALESCE(SUM(transfer_out), 0) AS tout
                 FROM budget_allocations
                 WHERE fiscal_year = ? AND organization_id = ? AND status = 'active' AND deleted_at IS NULL
                   AND (allocated_received <> 0 OR transfer_in <> 0 OR transfer_out <> 0)",
                [$fiscalYear, $orgId]
            );
        } catch (\Throwable $e) {
            throw self::unavailable($e);
        }
        if ($alloc === null || (int) ($alloc['cnt'] ?? 0) === 0) {
            return;
        }
        $ceiling = bcsub(bcadd((string) $alloc['rec'], (string) $alloc['tin'], 2), (string) $alloc['tout'], 2);
        if (bccomp($ceiling, '0', 2) <= 0) {
            if (bccomp($requestTotal, '0', 2) > 0) {
                throw new BudgetCeilingExceededException();
            }
            return;
        }

        try {
            $others = Database::queryOne(
                "SELECT COALESCE(SUM(total_amount), 0) AS committed FROM budget_requests
                 WHERE fiscal_year = ? AND org_id = ? AND request_status IN ('draft','saved','pending','approved')
                   AND id <> ?",
                [$fiscalYear, $orgId, $requestId]
            );
        } catch (\Throwable $e) {
            throw self::unavailable($e);
        }
        if (bccomp(bcadd((string) ($others['committed'] ?? '0'), $requestTotal, 2), $ceiling, 2) > 0) {
            throw new BudgetCeilingExceededException();
        }
    }

    /**
     * Locks allocation rows, not a range of budget_requests: gap locks do not conflict
     * with each other, so two writers could both pass a range lock and then deadlock on
     * their inserts.
     *
     * Keyed on organization_id alone, on purpose. budget_allocations has no
     * (fiscal_year, organization_id) index, so that pair makes MySQL intersect the two
     * single-column indexes and lock the rows of both, in two passes. Writers on crossing
     * buckets then take each other's rows in opposite order and deadlock (measured: 1690
     * deadlocks in 12000 transactions, lock-deadlock-stress-g.fy-org.txt). The
     * organization index alone is one pass in id order over rows no other organization
     * shares, so different organizations never wait on each other and the same one only
     * queues (0 in 12000). The price is that one org's fiscal years share a lock.
     */
    private function lock(int $orgId): void
    {
        try {
            Database::query('SELECT id FROM budget_allocations WHERE organization_id = ?' . Database::forUpdate(), [$orgId]);
        } catch (\Throwable $e) {
            throw self::unavailable($e);
        }
    }

    private static function unavailable(\Throwable $cause): BudgetCeilingUnavailableException
    {
        error_log("[BudgetCeilingGuard] cannot read the budget ceiling: {$cause->getMessage()}");

        return new BudgetCeilingUnavailableException($cause);
    }
}
