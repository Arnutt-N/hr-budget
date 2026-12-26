<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/** The capital-spending settings of one fiscal year, as the settings page sends them. */
final class SaveCapitalItemsDto
{
    use RequestHelpers;

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;
    private const MAX_ITEMS = 500;
    private const NAME_MAX_LENGTH = 255;

    /**
     * @param list<array{organization_id:int,expense_type_id:int,line_name:string}> $items
     * @param array<string,string> $errors field => Thai message
     */
    private function __construct(
        public readonly int $fiscalYear,
        /** Two decimals, or null when the plan book figure is not known. */
        public readonly ?string $planCapital,
        public readonly array $items,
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

        $capital = $raw['plan_capital'] ?? null;
        // A bool is scalar too, and true would be saved as one baht.
        if ($capital !== null && (!is_scalar($capital) || is_bool($capital) || preg_match('/^\d{1,13}(\.\d{1,2})?$/', (string) $capital) !== 1)) {
            $errors['plan_capital'] = 'ยอดรายจ่ายลงทุนตามเล่มแผนต้องเป็นตัวเลขที่ไม่ติดลบ';
            $capital = null;
        }

        $rawItems = $raw['items'] ?? null;
        if (!is_array($rawItems) || !array_is_list($rawItems) || count($rawItems) > self::MAX_ITEMS) {
            $errors['items'] = 'รูปแบบรายการไม่ถูกต้อง';
            $rawItems = [];
        }
        $items = [];
        foreach ($rawItems as $rawItem) {
            $item = self::item($rawItem);
            if ($item === null) {
                $errors['items'] = 'รูปแบบรายการไม่ถูกต้อง';
                continue;
            }
            $items[] = $item;
        }

        return new self($year, $capital === null ? null : bcadd((string) $capital, '0', 2), $items, $errors);
    }

    /** @return array<string,string> field => Thai message (empty = valid) */
    public function validate(): array
    {
        return $this->errors;
    }

    /** @return array{organization_id:int,expense_type_id:int,line_name:string}|null */
    private static function item(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $organizationId = $raw['organization_id'] ?? null;
        $typeId = $raw['expense_type_id'] ?? null;
        $name = is_string($raw['line_name'] ?? null) ? trim($raw['line_name']) : '';
        if (!is_int($organizationId) || $organizationId <= 0 || !is_int($typeId) || $typeId <= 0
            || $name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            return null;
        }

        return ['organization_id' => $organizationId, 'expense_type_id' => $typeId, 'line_name' => $name];
    }
}
