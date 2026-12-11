<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * Create/update payload for a KPI target plus its multi-owner rows
 * (kpi_targets + kpi_target_organizations, migrations 050/051/104).
 *
 * `organizations` is the normalized owner list:
 *   list<array{organization_id:int, ownership_role:string,
 *              sub_target_value:?string, sub_target_note:?string}>
 * The service validates it against the caller's kpi.manage scope.
 *
 * Period rules mirror the 051 CHECK constraints: yearly -> no period_value,
 * quarterly 1-4, monthly 1-12, weekly 1-52 with both dates.
 */
final class UpsertKpiTargetDto
{
    use RequestHelpers;

    public const PERIOD_TYPES = ['yearly', 'quarterly', 'monthly', 'weekly'];
    public const OWNERSHIP_ROLES = ['lead', 'co_owner'];

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    /**
     * @param list<array{organization_id:int,ownership_role:string,sub_target_value:?string,sub_target_note:?string}> $organizations
     */
    public function __construct(
        public readonly int $kpiDefinitionId,
        public readonly int $fiscalYear,
        public readonly string $targetValue,
        public readonly string $periodType = 'yearly',
        public readonly ?int $periodValue = null,
        public readonly ?string $periodStartDate = null,
        public readonly ?string $periodEndDate = null,
        public readonly ?string $thresholdWarning = null,
        public readonly ?string $thresholdCritical = null,
        public readonly ?int $budgetLineItemId = null,
        public readonly ?int $budgetTypeId = null,
        public readonly ?int $planId = null,
        public readonly ?int $projectId = null,
        public readonly ?int $activityId = null,
        public readonly ?string $notes = null,
        public readonly bool $isActive = true,
        public readonly array $organizations = [],
        public readonly bool $organizationsInvalid = false,
    ) {}

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->organizationsInvalid) {
            $errors['organization_ids'] = 'กรุณาระบุ organization_ids เป็นรายการ (array)';
        }
        if ($this->kpiDefinitionId <= 0) {
            $errors['kpi_definition_id'] = 'กรุณาระบุตัวชี้วัด KPI';
        }
        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }
        if (!$this->isNonNegativeNumber($this->targetValue)) {
            $errors['target_value'] = 'ค่าเป้าหมายต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป';
        }
        if ($this->thresholdWarning !== null && !$this->isNonNegativeNumber($this->thresholdWarning)) {
            $errors['threshold_warning'] = 'ขีดเตือนต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป';
        }
        if ($this->thresholdCritical !== null && !$this->isNonNegativeNumber($this->thresholdCritical)) {
            $errors['threshold_critical'] = 'ขีดวิกฤตต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป';
        }
        if ($this->notes !== null && mb_strlen($this->notes) > 65535) {
            $errors['notes'] = 'หมายเหตุยาวเกินไป';
        }

        $errors += $this->periodErrors();
        $errors += $this->organizationErrors();

        return $errors;
    }

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();

        $organizations = [];
        $organizationsInvalid = !array_key_exists('organization_ids', $raw) || !is_array($raw['organization_ids']);
        $rawOrganizations = $raw['organization_ids'] ?? [];
        if (!$organizationsInvalid && is_array($rawOrganizations)) {
            foreach ($rawOrganizations as $row) {
                if (!is_array($row)) {
                    $organizations[] = $row;
                    continue;
                }
                $organizations[] = [
                    'organization_id' => isset($row['organization_id']) && is_numeric($row['organization_id'])
                        ? (int) $row['organization_id']
                        : 0,
                    'ownership_role' => is_scalar($row['ownership_role'] ?? null) ? (string) $row['ownership_role'] : '',
                    'sub_target_value' => self::nullableScalarString($row['sub_target_value'] ?? null),
                    'sub_target_note' => self::nullableString($row['sub_target_note'] ?? null),
                ];
            }
        }

        return new self(
            kpiDefinitionId: (int) ($raw['kpi_definition_id'] ?? 0),
            fiscalYear: (int) ($raw['fiscal_year'] ?? 0),
            targetValue: self::nullableScalarString($raw['target_value'] ?? null) ?? '',
            periodType: is_scalar($raw['period_type'] ?? null) ? (string) $raw['period_type'] : '',
            periodValue: isset($raw['period_value']) && is_numeric($raw['period_value']) ? (int) $raw['period_value'] : null,
            periodStartDate: self::nullableString($raw['period_start_date'] ?? null),
            periodEndDate: self::nullableString($raw['period_end_date'] ?? null),
            thresholdWarning: self::nullableScalarString($raw['threshold_warning'] ?? null),
            thresholdCritical: self::nullableScalarString($raw['threshold_critical'] ?? null),
            budgetLineItemId: self::positiveInt($raw['budget_line_item_id'] ?? null),
            budgetTypeId: self::positiveInt($raw['budget_type_id'] ?? null),
            planId: self::positiveInt($raw['plan_id'] ?? null),
            projectId: self::positiveInt($raw['project_id'] ?? null),
            activityId: self::positiveInt($raw['activity_id'] ?? null),
            notes: self::nullableString($raw['notes'] ?? null),
            isActive: filter_var($raw['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            organizations: $organizations,
            organizationsInvalid: $organizationsInvalid,
        );
    }

    /** @return array<string,string> */
    private function periodErrors(): array
    {
        $errors = [];
        if (!in_array($this->periodType, self::PERIOD_TYPES, true)) {
            return ['period_type' => 'ประเภทช่วงเวลาไม่ถูกต้อง'];
        }

        $value = $this->periodValue;
        switch ($this->periodType) {
            case 'yearly':
                if ($value !== null) {
                    $errors['period_value'] = 'เป้าหมายรายปีต้องไม่ระบุ period_value';
                }
                break;
            case 'quarterly':
                if ($value === null || $value < 1 || $value > 4) {
                    $errors['period_value'] = 'ไตรมาสต้องอยู่ระหว่าง 1 ถึง 4';
                }
                break;
            case 'monthly':
                if ($value === null || $value < 1 || $value > 12) {
                    $errors['period_value'] = 'เดือนต้องอยู่ระหว่าง 1 ถึง 12';
                }
                break;
            case 'weekly':
                if ($value === null || $value < 1 || $value > 52) {
                    $errors['period_value'] = 'สัปดาห์ต้องอยู่ระหว่าง 1 ถึง 52';
                }
                if ($this->periodStartDate === null || $this->periodEndDate === null) {
                    $errors['period_start_date'] = 'เป้าหมายรายสัปดาห์ต้องระบุวันที่เริ่มและสิ้นสุด';
                }
                break;
        }

        $errors += $this->periodDateErrors();

        return $errors;
    }

    /**
     * Any supplied period date must be a real calendar date for every
     * period type (not only weekly), and start must not be after end.
     *
     * @return array<string,string>
     */
    private function periodDateErrors(): array
    {
        $errors = [];
        $startValid = true;
        $endValid = true;

        if ($this->periodStartDate !== null && !self::isValidDate($this->periodStartDate)) {
            $errors['period_start_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
            $startValid = false;
        }
        if ($this->periodEndDate !== null && !self::isValidDate($this->periodEndDate)) {
            $errors['period_end_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
            $endValid = false;
        }
        if ($startValid && $endValid
            && $this->periodStartDate !== null && $this->periodEndDate !== null
            && strcmp($this->periodStartDate, $this->periodEndDate) > 0) {
            $errors['period_end_date'] = 'วันที่สิ้นสุดช่วงต้องไม่น้อยกว่าวันที่เริ่ม';
        }

        return $errors;
    }

    /** @return array<string,string> */
    private function organizationErrors(): array
    {
        $seen = [];
        foreach ($this->organizations as $row) {
            if (!is_array($row)) {
                return ['organization_ids' => 'รายการหน่วยงานไม่ถูกต้อง'];
            }
            $orgId = (int) ($row['organization_id'] ?? 0);
            if ($orgId <= 0) {
                return ['organization_ids' => 'รหัสหน่วยงานไม่ถูกต้อง'];
            }
            if (isset($seen[$orgId])) {
                return ['organization_ids' => 'มีหน่วยงานซ้ำในรายการ'];
            }
            $seen[$orgId] = true;

            if (!is_scalar($row['ownership_role'] ?? null)
                || !in_array((string) ($row['ownership_role'] ?? ''), self::OWNERSHIP_ROLES, true)) {
                return ['organization_ids' => 'บทบาทหน่วยงานต้องเป็น lead หรือ co_owner'];
            }
            $subTarget = $row['sub_target_value'] ?? null;
            if ($subTarget !== null && (!is_scalar($subTarget) || !$this->isNonNegativeNumber((string) $subTarget))) {
                return ['organization_ids' => 'เป้าหมายย่อยต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป'];
            }
            $note = $row['sub_target_note'] ?? null;
            if ($note !== null && (!is_scalar($note) || mb_strlen((string) $note) > 255)) {
                return ['organization_ids' => 'หมายเหตุเป้าหมายย่อยต้องไม่เกิน 255 ตัวอักษร'];
            }
        }

        return [];
    }

    /**
     * DECIMAL(15,2) cap (13 integer digits, 2 decimals). No sign and no
     * exponent, so "1e30" and "-1" are rejected instead of overflowing.
     */
    private function isNonNegativeNumber(string $value): bool
    {
        return preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) === 1;
    }

    private static function nullableScalarString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_scalar($value)) {
            return '__invalid__';
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
