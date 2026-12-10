<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Data access for multi_year_commitments and its per-year schedules
 * (migration 109). Soft delete is deleted_at; every read filters it out.
 *
 * SQL stays portable between MySQL 8 and the SQLite unit harness: plain
 * WHERE/IN fragments, no window functions.
 */
final class CommitmentRepository
{
    /**
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function list(
        int $fiscalYear,
        ?int $organizationId,
        ?string $status,
        ?string $budgetSource,
        ?int $provinceId,
        ?array $scopeFilter = null,
    ): array {
        $sql = "SELECT c.*, o.name_th AS org_name, p.name_th AS plan_name
                  FROM multi_year_commitments c
                  JOIN organizations o ON o.id = c.organization_id
             LEFT JOIN plans p ON p.id = c.plan_id
                 WHERE c.deleted_at IS NULL AND c.fiscal_year = ?";
        $params = [$fiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND c.organization_id = ?';
            $params[] = $organizationId;
        }
        if ($status !== null) {
            $sql .= ' AND c.commitment_status = ?';
            $params[] = $status;
        }
        if ($budgetSource !== null) {
            $sql .= ' AND c.budget_source = ?';
            $params[] = $budgetSource;
        }
        if ($provinceId !== null) {
            $sql .= ' AND c.province_id = ?';
            $params[] = $provinceId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' ORDER BY c.fiscal_year DESC, c.id DESC';

        return Database::query($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return Database::queryOne(
            "SELECT c.*, o.name_th AS org_name, p.name_th AS plan_name
               FROM multi_year_commitments c
               JOIN organizations o ON o.id = c.organization_id
          LEFT JOIN plans p ON p.id = c.plan_id
              WHERE c.id = ? AND c.deleted_at IS NULL",
            [$id]
        );
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        return Database::insert('multi_year_commitments', $data);
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        if ($data !== []) {
            Database::update('multi_year_commitments', $data, 'id = ?', [$id]);
        }
    }

    public function softDelete(int $id): void
    {
        Database::update('multi_year_commitments', [
            'deleted_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function schedules(int $commitmentId): array
    {
        return Database::query(
            'SELECT id, commitment_id, schedule_fiscal_year, schedule_type, amount
               FROM multi_year_commitment_schedules
              WHERE commitment_id = ?
              ORDER BY schedule_fiscal_year, id',
            [$commitmentId]
        );
    }

    /**
     * Replace the schedule rows of one commitment. The caller wraps this in a
     * transaction together with the parent write.
     *
     * @param list<array{schedule_fiscal_year:int,schedule_type:string,amount:string}> $schedules
     */
    public function replaceSchedules(int $commitmentId, array $schedules): void
    {
        Database::delete('multi_year_commitment_schedules', 'commitment_id = ?', [$commitmentId]);
        foreach ($schedules as $schedule) {
            Database::insert('multi_year_commitment_schedules', [
                'commitment_id' => $commitmentId,
                'schedule_fiscal_year' => (int) $schedule['schedule_fiscal_year'],
                'schedule_type' => (string) $schedule['schedule_type'],
                'amount' => (string) $schedule['amount'],
            ]);
        }
    }

    /**
     * Commitment burden per schedule fiscal year and type, excluding soft-
     * deleted parents.
     *
     * @param array{sql:string,params:list<int>}|null $scopeFilter
     * @return array<int,array<string,mixed>>
     */
    public function summary(int $fiscalYear, ?int $organizationId, ?array $scopeFilter = null): array
    {
        $sql = "SELECT s.schedule_fiscal_year,
                       s.schedule_type,
                       COUNT(DISTINCT c.id) AS commitment_count,
                       COALESCE(SUM(s.amount), 0) AS total_amount
                  FROM multi_year_commitment_schedules s
                  JOIN multi_year_commitments c ON c.id = s.commitment_id
                 WHERE c.deleted_at IS NULL AND c.fiscal_year = ?";
        $params = [$fiscalYear];
        if ($organizationId !== null) {
            $sql .= ' AND c.organization_id = ?';
            $params[] = $organizationId;
        }
        if ($scopeFilter !== null && $scopeFilter['sql'] !== '1=1') {
            $sql .= " AND {$scopeFilter['sql']}";
            foreach ($scopeFilter['params'] as $param) {
                $params[] = $param;
            }
        }
        $sql .= ' GROUP BY s.schedule_fiscal_year, s.schedule_type
                  ORDER BY s.schedule_fiscal_year, s.schedule_type';

        return Database::query($sql, $params);
    }

    public function organizationExists(int $id): bool
    {
        return Database::queryOne('SELECT id FROM organizations WHERE id = ?', [$id]) !== null;
    }
    /** F4: FK existence probes so a bad id reads as 422, not a 500 from the FK. */
    public function referencesExist(?int $planId, ?int $projectId, ?int $activityId, ?int $expenseTypeId): bool
    {
        return $this->existsIn('plans', $planId)
            && $this->existsIn('projects', $projectId)
            && $this->existsIn('activities', $activityId)
            && $this->existsIn('expense_types', $expenseTypeId);
    }

    private function existsIn(string $table, ?int $id): bool
    {
        return $id === null || Database::queryOne("SELECT id FROM {$table} WHERE id = ?", [$id]) !== null;
    }
}
