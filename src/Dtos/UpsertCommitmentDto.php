<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * Create/update payload for a multi-year commitment plus its per-year
 * schedule rows (multi_year_commitments + multi_year_commitment_schedules,
 * migration 109).
 *
 * `schedules` is the normalized list:
 *   list<array{schedule_fiscal_year:int, schedule_type:string, amount:string}>
 * The service replaces the schedule rows in the same transaction as the
 * parent write, so the unique (commitment_id, schedule_fiscal_year) grain is
 * kept by rejecting duplicate years here.
 */
final class UpsertCommitmentDto
{
    use RequestHelpers;

    public const COMMITMENT_STATUSES = ['ongoing', 'new', 'waitlist'];
    public const BUDGET_SOURCES = ['budgetary', 'non_budgetary'];
    public const SCHEDULE_TYPES = ['prior_allocated', 'current_fy', 'future_committed'];

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    /**
     * @param list<array{schedule_fiscal_year:int,schedule_type:string,amount:string}> $schedules
     */
    public function __construct(
        public readonly int $fiscalYear,
        public readonly int $organizationId,
        public readonly ?int $planId = null,
        public readonly ?int $projectId = null,
        public readonly ?int $activityId = null,
        public readonly ?int $expenseTypeId = null,
        public readonly ?string $itemName = null,
        public readonly string $commitmentStatus = 'ongoing',
        public readonly string $budgetSource = 'budgetary',
        public readonly string $totalCeiling = '0',
        public readonly ?string $quantity = null,
        public readonly ?string $unit = null,
        public readonly ?string $unitPrice = null,
        public readonly ?int $provinceId = null,
        public readonly ?int $districtId = null,
        public readonly ?string $locationDetail = null,
        public readonly ?int $startFiscalYear = null,
        public readonly ?int $endFiscalYear = null,
        public readonly ?string $sourceDocRef = null,
        public readonly ?string $remarks = null,
        public readonly array $schedules = [],
        public readonly bool $schedulesInvalid = false,
    ) {}

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();

        $schedules = [];
        $schedulesInvalid = !array_key_exists('schedules', $raw) || !is_array($raw['schedules']);
        $rawSchedules = $raw['schedules'] ?? [];
        if (!$schedulesInvalid && is_array($rawSchedules)) {
            foreach ($rawSchedules as $row) {
                if (!is_array($row)) {
                    $schedules[] = ['schedule_fiscal_year' => 0, 'schedule_type' => '', 'amount' => '__invalid__'];
                    continue;
                }
                $schedules[] = [
                    'schedule_fiscal_year' => isset($row['schedule_fiscal_year']) && is_numeric($row['schedule_fiscal_year'])
                        ? (int) $row['schedule_fiscal_year']
                        : 0,
                    'schedule_type' => is_scalar($row['schedule_type'] ?? null) ? (string) $row['schedule_type'] : '',
                    'amount' => self::nullableScalarString($row['amount'] ?? null) ?? '0',
                ];
            }
        }

        return new self(
            fiscalYear: (int) ($raw['fiscal_year'] ?? 0),
            organizationId: (int) ($raw['organization_id'] ?? 0),
            planId: self::positiveInt($raw['plan_id'] ?? null),
            projectId: self::positiveInt($raw['project_id'] ?? null),
            activityId: self::positiveInt($raw['activity_id'] ?? null),
            expenseTypeId: self::positiveInt($raw['expense_type_id'] ?? null),
            itemName: self::nullableString($raw['item_name'] ?? null),
            commitmentStatus: is_scalar($raw['commitment_status'] ?? null) ? (string) $raw['commitment_status'] : '',
            budgetSource: is_scalar($raw['budget_source'] ?? null) ? (string) $raw['budget_source'] : '',
            totalCeiling: self::nullableScalarString($raw['total_ceiling'] ?? null) ?? '0',
            quantity: self::nullableScalarString($raw['quantity'] ?? null),
            unit: self::nullableString($raw['unit'] ?? null),
            unitPrice: self::nullableScalarString($raw['unit_price'] ?? null),
            provinceId: self::positiveInt($raw['province_id'] ?? null),
            districtId: self::positiveInt($raw['district_id'] ?? null),
            locationDetail: self::nullableString($raw['location_detail'] ?? null),
            startFiscalYear: self::positiveInt($raw['start_fiscal_year'] ?? null),
            endFiscalYear: self::positiveInt($raw['end_fiscal_year'] ?? null),
            sourceDocRef: self::nullableString($raw['source_doc_ref'] ?? null),
            remarks: self::nullableString($raw['remarks'] ?? null),
            schedules: $schedules,
            schedulesInvalid: $schedulesInvalid,
        );
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->schedulesInvalid) {
            $errors['schedules'] = 'กรุณาระบุ schedules เป็นรายการ (array)';
        }

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }
        if ($this->organizationId <= 0) {
            $errors['organization_id'] = 'กรุณาระบุหน่วยงาน';
        }
        if ($this->itemName === null || $this->itemName === '') {
            $errors['item_name'] = 'กรุณาระบุชื่อรายการ';
        } elseif (mb_strlen($this->itemName) > 500) {
            $errors['item_name'] = 'ชื่อรายการต้องไม่เกิน 500 ตัวอักษร';
        }
        if (!in_array($this->commitmentStatus, self::COMMITMENT_STATUSES, true)) {
            $errors['commitment_status'] = 'สถานะรายการไม่ถูกต้อง';
        }
        if (!in_array($this->budgetSource, self::BUDGET_SOURCES, true)) {
            $errors['budget_source'] = 'แหล่งเงินไม่ถูกต้อง';
        }
        if (!self::isAmount($this->totalCeiling)) {
            $errors['total_ceiling'] = 'วงเงินทั้งสิ้นต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง';
        }
        if ($this->quantity !== null && !self::isQuantity($this->quantity)) {
            $errors['quantity'] = 'จำนวนต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง';
        }
        if ($this->unitPrice !== null && !self::isAmount($this->unitPrice)) {
            $errors['unit_price'] = 'ราคาต่อหน่วยต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง';
        }
        if ($this->unit !== null && mb_strlen($this->unit) > 50) {
            $errors['unit'] = 'หน่วยต้องไม่เกิน 50 ตัวอักษร';
        }
        if ($this->locationDetail !== null && mb_strlen($this->locationDetail) > 500) {
            $errors['location_detail'] = 'รายละเอียดสถานที่ต้องไม่เกิน 500 ตัวอักษร';
        }
        if ($this->sourceDocRef !== null && mb_strlen($this->sourceDocRef) > 100) {
            $errors['source_doc_ref'] = 'เลขอ้างอิงเอกสารต้องไม่เกิน 100 ตัวอักษร';
        }

        $errors += $this->fiscalYearRangeErrors();
        $scheduleErrors = $this->scheduleErrors();
        $errors += $scheduleErrors;
        if ($scheduleErrors === [] && self::isAmount($this->totalCeiling)) {
            $errors += $this->ceilingErrors();
        }

        return $errors;
    }

    /** @return array<string,string> */
    private function fiscalYearRangeErrors(): array
    {
        $errors = [];

        if ($this->schedulesInvalid) {
            $errors['schedules'] = 'กรุณาระบุ schedules เป็นรายการ (array)';
        }
        foreach (['start_fiscal_year' => $this->startFiscalYear, 'end_fiscal_year' => $this->endFiscalYear] as $key => $year) {
            if ($year !== null && ($year < self::FY_MIN || $year > self::FY_MAX)) {
                $errors[$key] = 'ปีงบประมาณไม่ถูกต้อง';
            }
        }
        if ($this->startFiscalYear !== null && $this->endFiscalYear !== null
            && $this->startFiscalYear > $this->endFiscalYear && !isset($errors['start_fiscal_year']) && !isset($errors['end_fiscal_year'])) {
            $errors['end_fiscal_year'] = 'ปีสิ้นสุดต้องไม่น้อยกว่าปีเริ่มต้น';
        }

        return $errors;
    }

    /** @return array<string,string> */
    private function scheduleErrors(): array
    {
        $seenYears = [];
        foreach ($this->schedules as $schedule) {
            $year = (int) $schedule['schedule_fiscal_year'];
            if ($year < self::FY_MIN || $year > self::FY_MAX) {
                return ['schedules' => 'ปีงบประมาณในรายการผูกพันไม่ถูกต้อง'];
            }
            if (isset($seenYears[$year])) {
                return ['schedules' => 'มีปีงบประมาณซ้ำในรายการผูกพัน'];
            }
            $seenYears[$year] = true;
            if (!in_array($schedule['schedule_type'], self::SCHEDULE_TYPES, true)) {
                return ['schedules' => 'ประเภทงวดผูกพันไม่ถูกต้อง'];
            }
            if (!self::isAmount((string) $schedule['amount'])) {
                return ['schedules' => 'จำนวนเงินในรายการผูกพันต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง'];
            }
        }

        return [];
    }

    /**
     * The ceiling is the envelope the per-year schedules split: their sum
     * may not exceed it (F2). A ceiling of 0 means "not yet split" and any
     * schedule sum is accepted, matching how the ETL aggregate rows carry
     * no ceiling of their own.
     *
     * @return array<string,string>
     */
    private function ceilingErrors(): array
    {
        $ceiling = self::scale($this->totalCeiling);
        $ceilingPositive = bccomp($ceiling, '0', 2);
        if ($ceilingPositive <= 0) {
            return [];
        }

        $sum = '0.00';
        foreach ($this->schedules as $schedule) {
            $sum = bcadd($sum, self::scale((string) $schedule['amount']), 2);
        }

        return bccomp($sum, $ceiling, 2) > 0
            ? ['schedules' => 'ผลรวมงวดผูกพันเกินวงเงินทั้งสิ้น']
            : [];
    }

    /** @return array<string,mixed> */
    public function commitmentData(): array
    {
        return [
            'fiscal_year' => $this->fiscalYear,
            'organization_id' => $this->organizationId,
            'plan_id' => $this->planId,
            'project_id' => $this->projectId,
            'activity_id' => $this->activityId,
            'expense_type_id' => $this->expenseTypeId,
            'item_name' => $this->itemName,
            'commitment_status' => $this->commitmentStatus,
            'budget_source' => $this->budgetSource,
            'total_ceiling' => self::scale($this->totalCeiling),
            'quantity' => $this->quantity === null ? null : self::scale($this->quantity),
            'unit' => $this->unit,
            'unit_price' => $this->unitPrice === null ? null : self::scale($this->unitPrice),
            'province_id' => $this->provinceId,
            'district_id' => $this->districtId,
            'location_detail' => $this->locationDetail,
            'start_fiscal_year' => $this->startFiscalYear,
            'end_fiscal_year' => $this->endFiscalYear,
            'source_doc_ref' => $this->sourceDocRef,
            'remarks' => $this->remarks,
        ];
    }

    /** @return list<array{schedule_fiscal_year:int,schedule_type:string,amount:string}> */
    public function scheduleData(): array
    {
        return array_map(static fn (array $schedule): array => [
            'schedule_fiscal_year' => (int) $schedule['schedule_fiscal_year'],
            'schedule_type' => (string) $schedule['schedule_type'],
            'amount' => self::scale((string) $schedule['amount']),
        ], $this->schedules);
    }

    /**
     * DECIMAL(15,2) money (total_ceiling, unit_price, schedule amounts):
     * at most 13 integer digits and 2 decimals. The regex has no sign and
     * no exponent, so scientific notation (1e30) is rejected too.
     */
    private static function isAmount(string $value): bool
    {
        return preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) === 1;
    }

    /** DECIMAL(12,2) quantity: at most 10 integer digits. */
    private static function isQuantity(string $value): bool
    {
        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) === 1;
    }

    private static function scale(string $value): string
    {
        return self::isAmount($value) ? bcadd($value, '0', 2) : '0.00';
    }

    private static function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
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
}
