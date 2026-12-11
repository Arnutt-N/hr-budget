<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * Create payload for a quarterly spending plan (budget_quarterly_plans,
 * migration 110).
 *
 * The row rule (checked here, matching the DTO/Service split in AGENTS.md):
 *   q1..q4 are non-negative amount strings with at most 2 decimals;
 *   when total_amount is supplied it must equal q1+q2+q3+q4 within 0.05 baht,
 *   otherwise the total is computed from the quarters.
 *
 * PUT is a full replacement of the same shape, so create and update
 * share this DTO.
 */
class CreateQuarterlyPlanDto
{
    use RequestHelpers;

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    /** Reconciliation tolerance, in baht. */
    private const TOLERANCE = '0.05';

    public function __construct(
        public readonly int $fiscalYear,
        public readonly int $organizationId,
        public readonly int $planId,
        public readonly ?int $projectId = null,
        public readonly ?int $activityId = null,
        public readonly ?int $expenseTypeId = null,
        public readonly string $q1Amount = '0',
        public readonly string $q2Amount = '0',
        public readonly string $q3Amount = '0',
        public readonly string $q4Amount = '0',
        public readonly ?string $totalAmount = null,
        public readonly ?string $sourceDocRef = null,
    ) {}

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();

        return new self(
            fiscalYear: (int) ($raw['fiscal_year'] ?? 0),
            organizationId: (int) ($raw['organization_id'] ?? 0),
            planId: (int) ($raw['plan_id'] ?? 0),
            projectId: self::positiveInt($raw['project_id'] ?? null),
            activityId: self::positiveInt($raw['activity_id'] ?? null),
            expenseTypeId: self::positiveInt($raw['expense_type_id'] ?? null),
            q1Amount: self::amountString($raw['q1_amount'] ?? 0),
            q2Amount: self::amountString($raw['q2_amount'] ?? 0),
            q3Amount: self::amountString($raw['q3_amount'] ?? 0),
            q4Amount: self::amountString($raw['q4_amount'] ?? 0),
            totalAmount: self::nullableScalarString($raw['total_amount'] ?? null),
            sourceDocRef: self::nullableString($raw['source_doc_ref'] ?? null),
        );
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }
        if ($this->organizationId <= 0) {
            $errors['organization_id'] = 'กรุณาระบุหน่วยงาน';
        }
        if ($this->planId <= 0) {
            $errors['plan_id'] = 'กรุณาระบุแผนงาน';
        }

        foreach ($this->quarterAmounts() as $key => $amount) {
            if (!self::isAmount($amount)) {
                $errors[$key] = 'จำนวนเงินต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง';
            }
        }

        if ($this->totalAmount !== null) {
            if (!self::isAmount($this->totalAmount)) {
                $errors['total_amount'] = 'จำนวนเงินรวมต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป ทศนิยมไม่เกิน 2 ตำแหน่ง';
            } elseif (bccomp($this->differenceFromQuarterSum(), self::TOLERANCE, 2) > 0) {
                $errors['total_amount'] = 'ยอดรวมต้องเท่ากับผลรวมไตรมาส 1 ถึง 4 (อนุโลม 0.05 บาท)';
            }
        } elseif (!isset($errors['q1_amount'], $errors['q2_amount'], $errors['q3_amount'], $errors['q4_amount'])
            && bccomp($this->quarterSum(), '9999999999999.99', 2) > 0) {
            $errors['total_amount'] = 'ผลรวมไตรมาส 1 ถึง 4 เกินขอบเขตที่ระบบรองรับ';
        }

        if ($this->sourceDocRef !== null && mb_strlen($this->sourceDocRef) > 100) {
            $errors['source_doc_ref'] = 'เลขอ้างอิงเอกสารต้องไม่เกิน 100 ตัวอักษร';
        }

        return $errors;
    }

    /**
     * Row total: the supplied total_amount when given (already validated to
     * match the quarters), else the computed q1+q2+q3+q4, scale 2.
     */
    public function totalAmountValue(): string
    {
        if ($this->totalAmount !== null && self::isAmount($this->totalAmount)) {
            return bcadd($this->totalAmount, '0', 2);
        }

        return $this->quarterSum();
    }

    /** @return array{q1_amount:string,q2_amount:string,q3_amount:string,q4_amount:string} */
    public function quarterAmounts(): array
    {
        return [
            'q1_amount' => $this->q1Amount,
            'q2_amount' => $this->q2Amount,
            'q3_amount' => $this->q3Amount,
            'q4_amount' => $this->q4Amount,
        ];
    }

    /** @return array<string,string> field => raw amount */
    public function quarterData(): array
    {
        return [
            'q1_amount' => self::scale($this->q1Amount),
            'q2_amount' => self::scale($this->q2Amount),
            'q3_amount' => self::scale($this->q3Amount),
            'q4_amount' => self::scale($this->q4Amount),
            'total_amount' => $this->totalAmountValue(),
        ];
    }

    private function quarterSum(): string
    {
        $sum = '0.00';
        foreach ($this->quarterAmounts() as $amount) {
            $sum = bcadd($sum, self::scale($amount), 2);
        }

        return $sum;
    }

    private function differenceFromQuarterSum(): string
    {
        $diff = bcsub(self::scale((string) $this->totalAmount), $this->quarterSum(), 2);

        return bccomp($diff, '0', 2) < 0 ? bcsub('0', $diff, 2) : $diff;
    }

    /**
     * DECIMAL(15,2) quarter/total amounts: at most 13 integer digits and
     * 2 decimals. No sign, no exponent (1e30 is rejected).
     */
    private static function isAmount(string $value): bool
    {
        return preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) === 1;
    }

    private static function scale(string $value): string
    {
        return self::isAmount($value) ? bcadd($value, '0', 2) : '0.00';
    }

    private static function amountString(mixed $value): string
    {
        $string = self::nullableScalarString($value);

        return $string ?? '0';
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
