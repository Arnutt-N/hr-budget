<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/** The disbursement KPI settings of one fiscal year, as the settings page sends them. */
final class SaveDisbursementKpiDto
{
    use RequestHelpers;

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;
    private const QUARTERS = 4;

    /**
     * @param list<string> $spending cumulative percent at the end of each quarter, two decimals
     * @param list<string> $disbursement the same for money paid out
     * @param array<string,string> $errors field => Thai message
     */
    private function __construct(
        public readonly int $fiscalYear,
        public readonly array $spending,
        public readonly array $disbursement,
        public readonly bool $deductActReturned,
        private readonly array $errors,
    ) {}

    public static function fromRequest(): self
    {
        return self::fromArray(self::jsonBody());
    }

    /** @param array<string,mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $errors = [];
        $year = is_int($raw['fiscal_year'] ?? null) ? $raw['fiscal_year'] : 0;
        if ($year < self::FY_MIN || $year > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        $targets = [];
        foreach (['spending' => 'การใช้จ่าย', 'disbursement' => 'การเบิกจ่าย'] as $field => $label) {
            $targets[$field] = self::quarters($raw[$field] ?? null);
            if ($targets[$field] === []) {
                $errors[$field] = "เป้าหมาย{$label}ต้องมีครบ 4 ไตรมาส เป็นร้อยละ 0-100 และไตรมาสหลังต้องสูงกว่าไตรมาสก่อน";
            }
        }

        $deduct = $raw['deduct_act_returned'] ?? null;
        if (!is_bool($deduct)) {
            $errors['deduct_act_returned'] = 'ค่าการหักเงินคืนตาม พ.ร.บ. ไม่ถูกต้อง';
        }

        return new self($year, $targets['spending'], $targets['disbursement'], $deduct === true, $errors);
    }

    /** @return array<string,string> field => Thai message (empty = valid) */
    public function validate(): array
    {
        return $this->errors;
    }

    /**
     * The targets are cumulative, and two of them mark the ends of a scoring scale, so
     * equal or falling values would leave a scale without a width.
     *
     * @return list<string> empty when invalid
     */
    private static function quarters(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) !== self::QUARTERS) {
            return [];
        }
        $out = [];
        $previous = '0';
        foreach ($raw as $value) {
            if (!is_int($value) && !is_float($value)) {
                return [];
            }
            if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', (string) $value) !== 1) {
                return [];
            }
            $percent = bcadd((string) $value, '0', 2);
            if (bccomp($percent, $previous, 2) <= 0 || bccomp($percent, '100', 2) > 0) {
                return [];
            }
            $out[] = $previous = $percent;
        }

        return $out;
    }
}
