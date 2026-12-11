<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Model;
use App\Repositories\ExpenseStructureRepository;

/**
 * ตัวคำนวณงบบุคลากร — อัตรากำลัง *ผลิต* ยอดลง budget_line_items (source='computed')
 * ตามสูตร PRPs/2026-08-09_personnel-budget-schema-design.md §สูตร
 *
 * แกนหน่วยงานของ budget_line_items = department_id (= organizations.id, org_type department)
 * คีย์เดิมของแถว computed = (fiscal_year, department_id, expense_item_id, source='computed')
 */
final class PersonnelBudgetService
{
    /** ei 2 = เงินเดือน (อัตราเดิม) — คนครองอัตรา */
    private const EI_SALARY_EXISTING = 2;
    /** ei 3 = เงินเดือน (อัตราใหม่) — อัตราว่างที่บรรจุกลางปี */
    private const EI_SALARY_NEW = 3;

    /**
     * คำนวณงบบุคลากรของปีงบ
     *
     * @param int  $fiscalYearId fiscal_years.id
     * @param bool $dryRun       true = คืนผลอย่างเดียว ไม่เขียน budget_line_items
     * @param bool $confirmEmpty true = ยอมให้การรันแบบไม่ dry ที่ได้ศูนย์แถว ลบแถว computed เดิมทั้งหมด
     *
     * @return array{lines: array<string,float>, written?: int, requires_confirmation?: bool}
     *         lines key = "expense_item_id:organization_id"
     */
    public function compute(int $fiscalYearId, bool $dryRun = false, bool $confirmEmpty = false): array
    {
        $fy = Database::queryOne("SELECT * FROM fiscal_years WHERE id = ?", [$fiscalYearId]);
        if ($fy === null) {
            return ['lines' => []];
        }

        $policy = Database::queryOne(
            "SELECT * FROM personnel_budget_policies WHERE fiscal_year_id = ? AND deleted_at IS NULL",
            [$fiscalYearId]
        );
        $referenceDate = $policy['reference_date'] ?? date('Y-m-d');
        $calcMode = $policy['calc_mode'] ?? 'prorate';
        $vacancyRule = $policy['vacancy_rule'] ?? null;

        $rounds = $this->fetchIncludedRounds($fiscalYearId);
        $incrementPct = $this->fetchIncrementPolicies($fiscalYearId);
        $progress = $this->fetchProgressByOrg($rounds);
        $scales = $this->fetchScales($referenceDate);
        $allowanceTypes = $this->fetchAllowanceTypes();
        $ratesByType = $this->fetchRates();

        // lines["ei:org"] = ยอดรวม
        $lines = [];

        $versions = $this->fetchEffectiveVersions($referenceDate);
        $entitlementsByPosition = $this->fetchEntitlements($referenceDate);
        $vacancyEligible = $this->fetchVacancyEligiblePositions($fiscalYearId, $vacancyRule);
        foreach ($versions as $v) {
            // อัตราว่าง: นับเฉพาะ vacant_funded ที่ผ่านเกณฑ์สรรหาของปีนั้น
            if ($v['occupancy'] !== 'occupied') {
                if ($v['occupancy'] !== 'vacant_funded' || !isset($vacancyEligible[(int) $v['position_id']])) {
                    continue;
                }
            }

            $months = $calcMode === 'snapshot' ? 12 : (int) $v['months_counted'];
            $ei = $this->salaryExpenseItemId((string) ($v['employee_category'] ?? 'civil_servant'), $v['occupancy'] === 'occupied');

            $salary = $this->projectedSalary($v, $rounds, $progress, $incrementPct, $scales);
            $lines = $this->addLine($lines, $ei, (int) $v['organization_id'], $salary * $months);

            // สิทธิ์เงินเพิ่มของตำแหน่งนี้ (แกนบัญชี: expense_type=1 เท่านั้น · นโยบายอัตราว่าง)
            foreach ($entitlementsByPosition[(int) $v['position_id']] ?? [] as $typeId) {
                $type = $allowanceTypes[$typeId] ?? null;
                if ($type === null || !(int) $type['is_active']) {
                    continue;
                }
                if (($type['scope'] ?? 'position') !== 'position'
                    || ($type['rate_kind'] ?? 'exact') !== 'exact'
                    || ($type['budget_basis'] ?? 'establishment') !== 'establishment') {
                    continue;
                }
                if ($v['occupancy'] !== 'occupied' && !(int) $type['vacant_eligible']) {
                    continue;
                }
                if ($type['expense_item_id'] === null) {
                    continue; // ไม่มีสะพาน = ไม่รู้จะลงรายการไหน
                }

                $rate = $this->rate($typeId, $v, $allowanceTypes, $ratesByType, $referenceDate, $entitlementsByPosition);
                $lines = $this->addLine(
                    $lines,
                    (int) $type['expense_item_id'],
                    (int) $v['organization_id'],
                    $rate * $months
                );
            }
        }

        if ($dryRun) {
            return ['lines' => $lines];
        }

        // A non-dry run with no computed lines would wipe every existing
        // computed row for the year. Refuse unless the caller explicitly
        // confirms the wipe.
        if ($lines === [] && !$confirmEmpty) {
            return ['lines' => [], 'written' => 0, 'requires_confirmation' => true];
        }

        $written = $this->writeLines($lines, (int) $fy['year']);
        return ['lines' => $lines, 'written' => $written];
    }

    /** @return array<int,array> key = allowance_type_id */
    private function fetchAllowanceTypes(): array
    {
        $types = [];
        foreach (Database::query("SELECT * FROM allowance_types WHERE deleted_at IS NULL") as $t) {
            $types[(int) $t['id']] = $t;
        }
        return $types;
    }

    /** @return array<int,array[]> key = allowance_type_id, เรียงใหม่สุดก่อน */
    private function fetchRates(): array
    {
        $rates = [];
        foreach (
            Database::query(
                "SELECT * FROM allowance_rates WHERE deleted_at IS NULL ORDER BY effective_from DESC"
            ) as $r
        ) {
            $rates[(int) $r['allowance_type_id']][] = $r;
        }
        return $rates;
    }

    /** @return array<int,array[]> key = round id */
    private function fetchIncludedRounds(int $fiscalYearId): array
    {
        $rounds = [];
        foreach (
            Database::query(
                "SELECT * FROM salary_raise_rounds
                 WHERE fiscal_year_id = ? AND include_in_budget = 1 AND deleted_at IS NULL",
                [$fiscalYearId]
            ) as $r
        ) {
            $rounds[(int) $r['id']] = $r;
        }
        return $rounds;
    }

    /** @return array<string,float> key = employee_category */
    private function fetchIncrementPolicies(int $fiscalYearId): array
    {
        $policies = [];
        foreach (
            Database::query(
                "SELECT * FROM salary_increment_policies WHERE fiscal_year_id = ? AND deleted_at IS NULL",
                [$fiscalYearId]
            ) as $p
        ) {
            $policies[$p['employee_category']] = (float) $p['max_percent'];
        }
        return $policies;
    }

    /** @return array<int,array<int,bool>> key = round_id => [organization_id => true] */
    private function fetchProgressByOrg(array $rounds): array
    {
        if ($rounds === []) {
            return [];
        }
        $completed = [];
        $ids = implode(',', array_map('intval', array_keys($rounds)));
        foreach (
            Database::query(
                "SELECT DISTINCT round_id, organization_id FROM salary_raise_progress
                 WHERE round_id IN ($ids) AND status = 'completed' AND deleted_at IS NULL"
            ) as $row
        ) {
            $completed[(int) $row['round_id']][(int) $row['organization_id']] = true;
        }
        return $completed;
    }

    /**
     * @return array<string,float> key = "category|level" → max_amount
     *
     * Only scales in effect at the policy reference date count, newest first,
     * so a historical revision cannot overwrite the current ceiling or land
     * in arbitrary table-scan order.
     */
    private function fetchScales(string $referenceDate): array
    {
        $scales = [];
        foreach (
            Database::query(
                "SELECT * FROM salary_scales
                 WHERE deleted_at IS NULL
                   AND effective_from <= ?
                   AND (effective_to IS NULL OR effective_to >= ?)
                 ORDER BY effective_from DESC, id DESC",
                [$referenceDate, $referenceDate]
            ) as $s
        ) {
            $key = $s['employee_category'] . '|' . $s['level_code'];
            if (!isset($scales[$key])) {
                $scales[$key] = (float) $s['max_amount'];
            }
        }
        return $scales;
    }

    /** @return array[] เวอร์ชันที่มีผล ณ referenceDate ของอัตราที่ยัง active+approved */
    private function fetchEffectiveVersions(string $referenceDate): array
    {
        // ใช้ ? แทน named param — MySQL native prepares (EMULATE_PREPARES=false)
        // ห้ามใช้ named param ซ้ำใน query เดียวกัน (HY093)
        return Database::query(
            "SELECT pv.*, p.employee_category
             FROM position_versions pv
             JOIN positions p ON p.id = pv.position_id AND p.deleted_at IS NULL
             WHERE pv.deleted_at IS NULL
               AND pv.effective_from <= ?
               AND (pv.effective_to IS NULL OR pv.effective_to >= ?)
               AND pv.lifecycle = 'active'
               AND pv.approval_status = 'approved'",
            [$referenceDate, $referenceDate]
        );
    }

    /**
     * projected_salary ตามสูตร: หน่วยเสร็จ=actual · ไม่เสร็จ=ประมาณ x% เพดานขั้นสูง
     * (อัตราว่างไม่มีคนให้เลื่อน — ใช้ฐานเดิม)
     */
    private function projectedSalary(
        array $v,
        array $rounds,
        array $progress,
        array $incrementPct,
        array $scales
    ): float {
        $base = (float) $v['base_salary'];

        if ($rounds === [] || $v['occupancy'] !== 'occupied') {
            return $base;
        }

        $orgId = (int) $v['organization_id'];
        $uncompletedRounds = 0;
        foreach ($rounds as $roundId => $_round) {
            if (!isset($progress[(int) $roundId][$orgId])) {
                $uncompletedRounds++;
            }
        }
        if ($uncompletedRounds === 0) {
            return $base; // actual — หน่วยนี้เลื่อนเสร็จแล้วทุกรอบ
        }

        $pct = $incrementPct[$v['employee_category']] ?? 0.0;
        $projected = $base;
        for ($i = 0; $i < $uncompletedRounds; $i++) {
            $projected *= (1 + $pct / 100);
        }

        $key = $v['employee_category'] . '|' . $v['level_code'];
        if ($v['level_code'] !== null && isset($scales[$key])) {
            $projected = min($projected, $scales[$key]); // เพดานขั้นสูง
        }

        return round($projected, 2);
    }

    /** @return array<int,int[]> key = position_id → รายการ allowance_type_id ที่มีสิทธิ์ ณ referenceDate */
    private function fetchEntitlements(string $referenceDate): array
    {
        $byPosition = [];
        foreach (
            Database::query(
                "SELECT DISTINCT position_id, allowance_type_id FROM position_allowances
                 WHERE deleted_at IS NULL
                   AND effective_from <= ?
                   AND (effective_to IS NULL OR effective_to >= ?)",
                [$referenceDate, $referenceDate]
            ) as $row
        ) {
            $byPosition[(int) $row['position_id']][] = (int) $row['allowance_type_id'];
        }
        return $byPosition;
    }

    /**
     * rate(a, p) ตามสูตร §สูตร:
     *   ไม่มีแถวอัตรา = 0 (ไม่มีสิทธิ์)
     *   derived → ค่าของ type ต้นทางในตำแหน่งเดียวกัน · ต้นทาง 0/ไม่มี → fallback → 0
     *   percent → base_salary × percent · ไม่งั้น → amount
     * (กราฟ derived ไร้วงจรถูกบังคับตอนบันทึกแล้ว — ที่นี่กันชั้น depth กันลูปข้อมูลเสีย)
     */
    private function rate(
        int $typeId,
        array $version,
        array $allowanceTypes,
        array $ratesByType,
        string $referenceDate,
        array $entitlementsByPosition = [],
        int $depth = 0
    ): float {
        if ($depth > 5) {
            return 0.0; // กันวงวนข้อมูลเสีย
        }

        $rate = $this->matchRate($typeId, $version, $ratesByType, $referenceDate);
        if ($rate === null) {
            return 0.0;
        }

        if ($rate['derives_from_type_id'] !== null) {
            $parentId = (int) $rate['derives_from_type_id'];
            $parentType = $allowanceTypes[$parentId] ?? null;
            $posEntitlements = $entitlementsByPosition[(int) $version['position_id']] ?? [];
            if ($parentType !== null && (int) ($parentType['is_active'] ?? 0) === 1 && in_array($parentId, $posEntitlements, true)) {
                $x = $this->rate($parentId, $version, $allowanceTypes, $ratesByType, $referenceDate, $entitlementsByPosition, $depth + 1);
                if ($x > 0) {
                    return $x;
                }
            }
            return $rate['fallback_amount'] !== null ? (float) $rate['fallback_amount'] : 0.0;
        }

        if ($rate['percent'] !== null) {
            return round((float) $version['base_salary'] * (float) $rate['percent'] / 100, 2);
        }

        return $rate['amount'] !== null ? (float) $rate['amount'] : 0.0;
    }

    private function matchRate(int $typeId, array $version, array $ratesByType, string $referenceDate): ?array
    {
        $candidates = $ratesByType[$typeId] ?? [];
        $oneDim = null;
        $generic = null;
        foreach ($candidates as $r) {
            if ($r['effective_from'] > $referenceDate) {
                continue;
            }
            if ($r['effective_to'] !== null && $r['effective_to'] < $referenceDate) {
                continue;
            }

            $levelMatch = $r['level_code'] === null || $r['level_code'] === $version['level_code'];
            $lineMatch = $r['line_code'] === null || $r['line_code'] === $version['line_code'];
            if ($levelMatch && $lineMatch) {
                if ($r['level_code'] !== null && $r['line_code'] !== null) {
                    return $r;
                }
                if ($r['level_code'] === null && $r['line_code'] === null) {
                    $generic ??= $r;
                } else {
                    $oneDim ??= $r;
                }
            }
        }
        return $oneDim ?? $generic;
    }

    private function salaryExpenseItemId(string $employeeCategory, bool $occupied): int
    {
        return match ($employeeCategory) {
            'permanent_employee' => $occupied ? 23 : 24,
            'government_employee' => $occupied ? 30 : 31,
            default => $occupied ? self::EI_SALARY_EXISTING : self::EI_SALARY_NEW,
        };
    }

    /** @return array<int,bool> key = position_id ที่ผ่านเกณฑ์ vacancy_rule ของปีงบ (ไม่มีเกณฑ์ = ไม่นับเลย) */
    private function fetchVacancyEligiblePositions(int $fiscalYearId, ?string $vacancyRule): array
    {
        if ($vacancyRule === null) {
            return [];
        }
        $eligible = [];
        foreach (
            Database::query(
                "SELECT DISTINCT position_id FROM vacancy_recruitment
                 WHERE fiscal_year_id = ? AND type = ? AND deleted_at IS NULL",
                [$fiscalYearId, $vacancyRule]
            ) as $row
        ) {
            $eligible[(int) $row['position_id']] = true;
        }
        return $eligible;
    }

    /** @param array<string,float> $lines */
    private function addLine(array $lines, int $expenseItemId, int $organizationId, float $amount): array
    {
        if ($amount == 0.0) {
            return $lines;
        }
        $key = $expenseItemId . ':' . $organizationId;
        $current = number_format($lines[$key] ?? 0.0, 2, '.', '');
        $delta = number_format($amount, 2, '.', '');
        $lines[$key] = (float) bcadd($current, $delta, 2);
        return $lines;
    }

    /** เขียนแถว computed แทนของเดิม (ลบเฉพาะ computed ของปี+แกนเดียวกัน) คืนจำนวนแถวที่เขียน */
    private function writeLines(array $lines, int $fiscalYear): int
    {
        Database::beginTransaction();
        try {
            if (Database::getInstance()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                Database::queryOne(
                    "SELECT id FROM fiscal_years WHERE year = ? FOR UPDATE",
                    [$fiscalYear]
                );
            }

            Database::delete(
                'budget_line_items',
                "fiscal_year = ? AND source = 'computed' AND deleted_at IS NULL",
                [$fiscalYear]
            );

            $written = 0;
            // Resolve the fiscal-code axis once for every line so the rows are
            // visible to FiscalCodeReportService (it joins on expense_type_id).
            $ids = [];
            foreach ($lines as $key => $amount) {
                $ids[] = (int) explode(':', (string) $key)[0];
            }
            $structure = (new ExpenseStructureRepository())->resolveItems($ids);

            foreach ($lines as $key => $amount) {
                [$ei, $org] = explode(':', $key);
                $meta = $structure[(int) $ei] ?? [];
                Database::insert('budget_line_items', [
                    'fiscal_year' => $fiscalYear,
                    'department_id' => (int) $org,
                    'expense_item_id' => (int) $ei,
                    'expense_group_id' => $meta['expense_group_id'] ?? null,
                    'expense_type_id' => $meta['expense_type_id'] ?? null,
                    'source' => 'computed',
                    'allocated_pba' => $amount,
                    'status' => 'active',
                ]);
                $written++;
            }

            Database::commit();
            return $written;
        } catch (\Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }
}
