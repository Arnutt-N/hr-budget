<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Data access for the KPI module (migrations 050/051/104).
 *
 * All SQL stays portable between MySQL 8 and the SQLite unit harness; the
 * multi-owner visibility rule is expressed with EXISTS subqueries on
 * kpi_target_organizations instead of a JOIN so a target with several owners
 * still produces one row.
 *
 * Multi-owner source of truth is kpi_target_organizations. The legacy
 * kpi_targets.organization_id column is written by KpiService for backward
 * compatibility only; reads never rely on it.
 */
final class KpiRepository
{
    use ReferencesExistence;

    /** @return array<int,array<string,mixed>> */
    public function sources(): array
    {
        return Database::query(
            "SELECT id, code, name_th, name_en, description, is_system, sort_order, is_active
               FROM kpi_sources
              WHERE is_active = 1
              ORDER BY sort_order, id"
        );
    }

    public function sourceExists(int $id): bool
    {
        return Database::queryOne(
            'SELECT id FROM kpi_sources WHERE id = ? AND is_active = 1',
            [$id]
        ) !== null;
    }

    /** @return array<int,array<string,mixed>> */
    public function definitions(?int $fiscalYear, ?string $kpiLevel, ?int $kpiSourceId): array
    {
        $sql = "SELECT kd.*, ks.code AS source_code, ks.name_th AS source_name
                  FROM kpi_definitions kd
                  JOIN kpi_sources ks ON ks.id = kd.kpi_source_id
                 WHERE kd.deleted_at IS NULL";
        $params = [];
        if ($fiscalYear !== null) {
            $sql .= ' AND kd.fiscal_year = ?';
            $params[] = $fiscalYear;
        }
        if ($kpiLevel !== null) {
            $sql .= ' AND kd.kpi_level = ?';
            $params[] = $kpiLevel;
        }
        if ($kpiSourceId !== null) {
            $sql .= ' AND kd.kpi_source_id = ?';
            $params[] = $kpiSourceId;
        }
        $sql .= ' ORDER BY ks.sort_order, kd.sort_order, kd.id';

        return Database::query($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function findDefinition(int $id): ?array
    {
        return Database::queryOne(
            "SELECT kd.*, ks.code AS source_code, ks.name_th AS source_name
               FROM kpi_definitions kd
               JOIN kpi_sources ks ON ks.id = kd.kpi_source_id
              WHERE kd.id = ? AND kd.deleted_at IS NULL",
            [$id]
        );
    }

    public function definitionExists(int $id): bool
    {
        return Database::queryOne(
            'SELECT id FROM kpi_definitions WHERE id = ? AND deleted_at IS NULL',
            [$id]
        ) !== null;
    }

    /**
     * The 050 unique key (kpi_source_id, code, fiscal_year) also covers
     * soft-deleted rows, so a duplicate check must not filter deleted_at.
     */
    public function definitionCodeExists(int $sourceId, string $code, int $fiscalYear, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM kpi_definitions WHERE kpi_source_id = ? AND code = ? AND fiscal_year = ? AND deleted_at IS NULL';
        $params = [$sourceId, $code, $fiscalYear];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }

        return Database::queryOne($sql . ' LIMIT 1', $params) !== null;
    }

    /** @param array<string,mixed> $data */
    public function createDefinition(array $data): int
    {
        return Database::insert('kpi_definitions', $data);
    }

    /** @param array<string,mixed> $data */
    public function updateDefinition(int $id, array $data): void
    {
        if ($data !== []) {
            Database::update('kpi_definitions', $data, 'id = ?', [$id]);
        }
    }

    public function softDeleteDefinition(int $id, ?int $userId): void
    {
        Database::update('kpi_definitions', [
            'deleted_at' => date('Y-m-d H:i:s'),
            'is_active' => 0,
            'updated_by' => $userId,
        ], 'id = ?', [$id]);
    }

    /**
     * Targets joined with their definition, limited to the caller's visible
     * owners (null = unrestricted).
     *
     * @param array{fiscal_year?:int,kpi_definition_id?:int,kpi_level?:string,period_type?:string,period_value?:int,org_id?:int} $filters
     * @param list<int>|null $visibleOrgIds null = unrestricted
     * @return array<int,array<string,mixed>>
     */
    public function targets(array $filters, ?array $visibleOrgIds): array
    {
        $sql = "SELECT kt.*,
                       kd.code AS kpi_code,
                       kd.name_th AS kpi_name_th,
                       kd.name_en AS kpi_name_en,
                       kd.metric_type,
                       kd.unit,
                       kd.kpi_level,
                       kd.indicator_category,
                       kd.service_goal_text,
                       kd.display_format,
                       kd.color_good,
                       kd.color_warning,
                       kd.color_bad,
                       kd.has_target,
                       kd.kpi_source_id
                  FROM kpi_targets kt
                  JOIN kpi_definitions kd ON kd.id = kt.kpi_definition_id
                 WHERE kd.deleted_at IS NULL";
        $params = [];

        if (isset($filters['fiscal_year'])) {
            $sql .= ' AND kt.fiscal_year = ?';
            $params[] = $filters['fiscal_year'];
        }
        if (isset($filters['kpi_definition_id'])) {
            $sql .= ' AND kt.kpi_definition_id = ?';
            $params[] = $filters['kpi_definition_id'];
        }
        if (isset($filters['kpi_level'])) {
            $sql .= ' AND kd.kpi_level = ?';
            $params[] = $filters['kpi_level'];
        }
        if (isset($filters['period_type'])) {
            $sql .= ' AND kt.period_type = ?';
            $params[] = $filters['period_type'];
        }
        if (isset($filters['period_value'])) {
            $sql .= ' AND kt.period_value = ?';
            $params[] = $filters['period_value'];
        }
        if (isset($filters['org_id'])) {
            // M1: an explicit org filter matches OWNED targets only. The
            // visibility clause below already ORs in global targets for
            // unfiltered lists; applying ownerMatchSql here would leak
            // owner-less globals into a specific-org listing.
            $sql .= ' AND EXISTS (SELECT 1 FROM kpi_target_organizations ktof'
                . ' WHERE ktof.kpi_target_id = kt.id AND ktof.organization_id = ?)';
            $params[] = $filters['org_id'];
        }

        [$visibility, $visibilityParams] = $this->visibilitySql($visibleOrgIds, 'kt');
        if ($visibility !== '') {
            $sql .= ' AND ' . $visibility;
            $params = array_merge($params, $visibilityParams);
        }
        $sql .= ' ORDER BY kt.fiscal_year DESC, kd.sort_order, kt.id';

        return Database::query($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function findTarget(int $id): ?array
    {
        return Database::queryOne(
            "SELECT kt.*,
                    kd.code AS kpi_code,
                    kd.name_th AS kpi_name_th,
                    kd.name_en AS kpi_name_en,
                    kd.metric_type,
                    kd.unit,
                    kd.kpi_level,
                    kd.indicator_category,
                    kd.service_goal_text,
                    kd.color_good,
                    kd.color_warning,
                    kd.color_bad
               FROM kpi_targets kt
               JOIN kpi_definitions kd ON kd.id = kt.kpi_definition_id
              WHERE kt.id = ?
                AND kd.deleted_at IS NULL",
            [$id]
        );
    }

    /** @return list<int> */
    public function ownerOrganizationIds(int $targetId): array
    {
        $rows = Database::query(
            'SELECT organization_id FROM kpi_target_organizations WHERE kpi_target_id = ? ORDER BY id',
            [$targetId]
        );

        return array_map(static fn (array $row): int => (int) $row['organization_id'], $rows);
    }

    /**
     * Owner rows grouped by target id, organizations joined for display.
     *
     * @param list<int> $targetIds
     * @return array<int,list<array<string,mixed>>>
     */
    public function ownersForTargets(array $targetIds): array
    {
        $targetIds = $this->positiveIds($targetIds);
        if ($targetIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $rows = Database::query(
            "SELECT kto.kpi_target_id,
                    kto.organization_id,
                    kto.ownership_role,
                    kto.sub_target_value,
                    kto.sub_target_note,
                    o.name_th AS org_name
               FROM kpi_target_organizations kto
               JOIN organizations o ON o.id = kto.organization_id
              WHERE kto.kpi_target_id IN ({$placeholders})
              ORDER BY kto.kpi_target_id,
                       CASE WHEN kto.ownership_role = 'lead' THEN 0 ELSE 1 END,
                       kto.organization_id",
            $targetIds
        );

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['kpi_target_id']][] = $row;
        }

        return $grouped;
    }

    public function targetHasOwnerRows(int $targetId): bool
    {
        return Database::queryOne(
            'SELECT id FROM kpi_target_organizations WHERE kpi_target_id = ? LIMIT 1',
            [$targetId]
        ) !== null;
    }

    /** @param array<string,mixed> $data */
    public function createTarget(array $data): int
    {
        return Database::insert('kpi_targets', $data);
    }

    /** @param array<string,mixed> $data */
    public function updateTarget(int $id, array $data): void
    {
        if ($data !== []) {
            Database::update('kpi_targets', $data, 'id = ?', [$id]);
        }
    }

    public function deleteTarget(int $id): void
    {
        // Explicit child deletes keep the SQLite harness equal to MySQL's
        // ON DELETE CASCADE and remove actuals before their parent.
        Database::delete('kpi_actuals', 'kpi_target_id = ?', [$id]);
        Database::delete('kpi_target_organizations', 'kpi_target_id = ?', [$id]);
        Database::delete('kpi_targets', 'id = ?', [$id]);
    }

    /**
     * Replace the owner rows of one target. Caller wraps this in a
     * transaction together with the target write.
     *
     * @param list<array{organization_id:int,ownership_role:string,sub_target_value:?string,sub_target_note:?string}> $owners
     */
    public function replaceTargetOrganizations(int $targetId, array $owners): void
    {
        Database::delete('kpi_target_organizations', 'kpi_target_id = ?', [$targetId]);
        foreach ($owners as $owner) {
            Database::insert('kpi_target_organizations', [
                'kpi_target_id' => $targetId,
                'organization_id' => (int) $owner['organization_id'],
                'ownership_role' => (string) $owner['ownership_role'],
                'sub_target_value' => $owner['sub_target_value'],
                'sub_target_note' => $owner['sub_target_note'],
            ]);
        }
    }

    /**
     * Actuals joined with their target/definition, limited to visible
     * targets (null = unrestricted).
     *
     * @param array{kpi_target_id?:int,fiscal_year?:int} $filters
     * @param list<int>|null $visibleOrgIds null = unrestricted
     * @return array<int,array<string,mixed>>
     */
    public function actuals(array $filters, ?array $visibleOrgIds): array
    {
        $sql = "SELECT ka.*,
                       kt.fiscal_year,
                       kt.period_type,
                       kt.period_value,
                       kt.target_value,
                       kd.code AS kpi_code,
                       kd.name_th AS kpi_name_th
                  FROM kpi_actuals ka
                  JOIN kpi_targets kt ON kt.id = ka.kpi_target_id
                  JOIN kpi_definitions kd ON kd.id = kt.kpi_definition_id
                 WHERE kd.deleted_at IS NULL";
        $params = [];
        if (isset($filters['kpi_target_id'])) {
            $sql .= ' AND ka.kpi_target_id = ?';
            $params[] = $filters['kpi_target_id'];
        }
        if (isset($filters['fiscal_year'])) {
            $sql .= ' AND kt.fiscal_year = ?';
            $params[] = $filters['fiscal_year'];
        }
        [$visibility, $visibilityParams] = $this->visibilitySql($visibleOrgIds, 'kt');
        if ($visibility !== '') {
            $sql .= ' AND ' . $visibility;
            $params = array_merge($params, $visibilityParams);
        }
        $sql .= ' ORDER BY ka.recorded_date DESC, ka.id DESC';

        return Database::query($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function findActual(int $id): ?array
    {
        return Database::queryOne(
            'SELECT ka.*, kt.kpi_definition_id, kt.fiscal_year
               FROM kpi_actuals ka
               JOIN kpi_targets kt ON kt.id = ka.kpi_target_id
               JOIN kpi_definitions kd ON kd.id = kt.kpi_definition_id
              WHERE ka.id = ?
                AND kd.deleted_at IS NULL',
            [$id]
        );
    }

    /** @param array<string,mixed> $data */
    public function createActual(array $data): int
    {
        return Database::insert('kpi_actuals', $data);
    }

    /** @param array<string,mixed> $data */
    public function updateActualVerification(int $id, array $data): void
    {
        Database::update('kpi_actuals', $data, 'id = ?', [$id]);
    }

    /**
     * Latest actual per target (recorded_date desc, id desc as tiebreak).
     *
     * @param list<int> $targetIds
     * @return array<int,array<string,mixed>>
     */
    public function latestActualsForTargets(array $targetIds): array
    {
        $targetIds = $this->positiveIds($targetIds);
        if ($targetIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $rows = Database::query(
            "SELECT * FROM (
                SELECT a.*,
                       ROW_NUMBER() OVER (PARTITION BY a.kpi_target_id ORDER BY a.recorded_date DESC, a.id DESC) AS rn
                FROM kpi_actuals a
                WHERE a.kpi_target_id IN ({$placeholders})
            ) ranked
            WHERE ranked.rn = 1",
            $targetIds
        );

        $latest = [];
        foreach ($rows as $row) {
            unset($row['rn']);
            $latest[(int) $row['kpi_target_id']] = $row;
        }

        return $latest;
    }

    /**
     * Visibility of one target for a scope: visible when the caller is
     * unrestricted, when the target has no owner rows (global indicator), or
     * when at least one owner is inside the scope.
     *
     * @param list<int>|null $visibleOrgIds
     */
    public function isTargetVisible(int $targetId, ?array $visibleOrgIds): bool
    {
        if ($visibleOrgIds === null) {
            return true;
        }
        $ownerIds = $this->ownerOrganizationIds($targetId);
        if ($ownerIds === []) {
            return true;
        }

        return array_intersect($ownerIds, $visibleOrgIds) !== [];
    }

    /**
     * SQL predicate: target has an owner among $orgIds, or has no owner rows
     * at all (global indicator). Callers append exactly one bound id per
     * entry in $orgIds.
     *
     * @param list<int> $orgIds
     */
    private function ownerMatchSql(string $alias, array $orgIds): string
    {
        $placeholders = implode(',', array_fill(0, count($orgIds), '?'));

        return "((EXISTS (SELECT 1 FROM kpi_target_organizations ktog
                           WHERE ktog.kpi_target_id = {$alias}.id
                             AND ktog.organization_id IN ({$placeholders})))
                 OR NOT EXISTS (SELECT 1 FROM kpi_target_organizations ktng
                                 WHERE ktng.kpi_target_id = {$alias}.id))";
    }

    /**
     * @param list<int>|null $visibleOrgIds
     * @return array{0:string,1:list<int>}
     */
    private function visibilitySql(?array $visibleOrgIds, string $alias): array
    {
        $orgIds = $visibleOrgIds === null ? [] : $this->positiveIds($visibleOrgIds);
        if ($visibleOrgIds !== null && $orgIds === []) {
            return ["NOT EXISTS (SELECT 1 FROM kpi_target_organizations ktn WHERE ktn.kpi_target_id = {$alias}.id)", []];
        }
        if ($visibleOrgIds === null) {
            return ['', []];
        }

        return [$this->ownerMatchSql($alias, $orgIds), $orgIds];
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function positiveIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
    }
}
