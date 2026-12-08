<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Repositories\BudgetSnapshotRepository;

/**
 * JSON batch import of cumulative (YTD) snapshot rows.
 *
 * Amounts stay numeric strings end to end (decimal(15,2) fidelity, same
 * MAX_INTEGER_DIGITS guard as TrackingItemDto). fiscal_month and grain_key are
 * derived here, never trusted from the client.
 */
final class ImportBudgetSnapshotDto
{
    public const VALID_SCOPES = ['org_total', 'activity_item'];

    private const MAX_INTEGER_DIGITS = 13;
    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    /**
     * @param array<int,array<string,mixed>> $rows normalized rows (see fromArray)
     * @param array<string,string> $rawErrors field => Thai message
     */
    public function __construct(
        public readonly array $rows,
        public readonly bool $dryRun = true,
        private readonly array $rawErrors = [],
    ) {}

    /** @return array<string,string> field => Thai message (empty = valid) */
    public function validate(): array
    {
        $errors = $this->rawErrors;

        foreach ($this->rows as $index => $row) {
            foreach ($this->validateRow($row) as $field => $message) {
                $errors["rows.{$index}.{$field}"] = $message;
            }
        }

        if ($this->rows === [] && $errors === []) {
            $errors['rows'] = 'กรุณาระบุรายการอย่างน้อย 1 รายการ';
        }

        return $errors;
    }

    public static function fromRequest(): self
    {
        $body = file_get_contents('php://input');
        $raw = [];
        if ($body !== false && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }

        return self::fromArray($raw);
    }

    /** @param array<string,mixed> $raw decoded request body */
    public static function fromArray(array $raw): self
    {
        $rawRows = is_array($raw['rows'] ?? null) ? $raw['rows'] : [];
        $rows = [];
        $rawErrors = [];

        $seenGrains = [];
        foreach ($rawRows as $index => $rawRow) {
            if (!is_array($rawRow)) {
                $rawErrors["rows.{$index}"] = 'รูปแบบรายการไม่ถูกต้อง';
                continue;
            }
            $row = self::normalize($rawRow);
            // Two rows with the same grain key collapse into one at upsert,
            // silently dropping the first payload. Reject it here instead.
            $grain = (string) $row['grain_key'];
            if (isset($seenGrains[$grain])) {
                $rawErrors['rows.duplicates'] = 'มีรายการซ้ำกันเองในชุดนำเข้า (หน่วยงานและวันที่เดียวกัน)';
                continue;
            }
            $seenGrains[$grain] = true;
            $rows[] = $row;
        }

        // A real write needs an explicit dry_run=false.
        $dryRun = !(
            array_key_exists('dry_run', $raw)
            && filter_var($raw['dry_run'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false
        );

        return new self(rows: $rows, dryRun: $dryRun, rawErrors: $rawErrors);
    }

    /**
     * @param array<string,mixed> $rawRow
     * @return array<string,mixed>
     */
    private static function normalize(array $rawRow): array
    {
        $scope = trim((string) ($rawRow['snapshot_scope'] ?? 'org_total'));
        if ($scope === '') {
            $scope = 'org_total';
        }
        $snapshotDate = trim((string) ($rawRow['snapshot_date'] ?? ''));
        $organizationId = self::intOrNull($rawRow['organization_id'] ?? null);
        $fiscalYear = self::intOrNull($rawRow['fiscal_year'] ?? null);

        $row = [
            'organization_id' => $organizationId,
            'fiscal_year' => $fiscalYear ?? 0,
            'snapshot_scope' => $scope,
            'snapshot_date' => $snapshotDate,
            // Derived from the date, never read from the client.
            'fiscal_month' => self::monthOf($snapshotDate),
            'plan_id' => self::intOrNull($rawRow['plan_id'] ?? null),
            'project_id' => self::intOrNull($rawRow['project_id'] ?? null),
            'activity_id' => self::intOrNull($rawRow['activity_id'] ?? null),
            'expense_type_id' => self::intOrNull($rawRow['expense_type_id'] ?? null),
            'expense_item_id' => self::intOrNull($rawRow['expense_item_id'] ?? null),
            'allocated_pba' => self::coerce($rawRow['allocated_pba'] ?? null),
            'allocated_received' => self::coerce($rawRow['allocated_received'] ?? null),
            'transfer' => self::coerce($rawRow['transfer'] ?? null),
            'disbursed' => self::coerce($rawRow['disbursed'] ?? null),
            'pending' => self::coerce($rawRow['pending'] ?? null),
            'po_commitment' => self::coerce($rawRow['po_commitment'] ?? null),
            'remaining' => self::coerce($rawRow['remaining'] ?? null),
            'net_budget' => self::coerce($rawRow['net_budget'] ?? null),
        ];

        $row['grain_key'] = BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'],
            (string) $row['snapshot_scope'],
            $row['organization_id'],
            (string) $row['snapshot_date'],
            null,
            $row['plan_id'],
            $row['project_id'],
            $row['activity_id'],
            $row['expense_type_id'],
            $row['expense_item_id'],
        );

        return $row;
    }

    /** @param array<string,mixed> $row @return array<string,string> */
    private function validateRow(array $row): array
    {
        $errors = [];

        if ((int) $row['organization_id'] <= 0) {
            $errors['organization_id'] = 'รหัสหน่วยงานไม่ถูกต้อง';
        }

        $fiscalYear = (int) $row['fiscal_year'];
        if ($fiscalYear < self::FY_MIN || $fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        if (!in_array((string) $row['snapshot_scope'], self::VALID_SCOPES, true)) {
            $errors['snapshot_scope'] = 'ระดับข้อมูลไม่ถูกต้อง';
        }

        if (!self::isValidDate((string) $row['snapshot_date'])) {
            $errors['snapshot_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
        } elseif (self::fiscalYearOfDate((string) $row['snapshot_date']) !== $fiscalYear) {
            // The date decides which year's series the row lands in; a
            // mislabelled fiscal_year would put a May row inside the wrong
            // year's deltas.
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ตรงกับวันที่ปิดงวด (ต้องตรงกับปีงบไทย ต.ค.–ก.ย.)';
        }

        // An org_total row is the whole organization's figure; carrying a
        // plan/activity/expense dimension would land a second row on the same
        // org+date and be summed into the headline. Dimensions belong to
        // activity_item rows only.
        if ((string) $row['snapshot_scope'] === 'org_total') {
            foreach (['plan_id', 'project_id', 'activity_id', 'expense_type_id', 'expense_item_id'] as $dim) {
                if ($row[$dim] !== null) {
                    $errors[$dim] = 'แถวระดับหน่วยงานต้องไม่ระบุรหัสแผน/โครงการ/กิจกรรม/หมวดรายจ่าย';
                }
            }
        }

        // Columns that are inherently signed in the source PDF: a transfer can
        // be a negative movement and remaining goes negative when spending
        // exceeds the net budget (ก.ย. 68: transfer -2,905,649.94, remaining
        // -3,992,461.02). The rest are stocks that cannot be negative.
        $signedFields = ['transfer', 'net_budget', 'remaining'];

        foreach ([
            'allocated_pba', 'allocated_received', 'transfer', 'disbursed',
            'pending', 'po_commitment', 'remaining', 'net_budget',
        ] as $field) {
            $value = (string) $row[$field];
            $pattern = in_array($field, $signedFields, true)
                ? '/^-?\d+(\.\d{1,2})?$/'
                : '/^\d+(\.\d{1,2})?$/';
            if (preg_match($pattern, $value) !== 1) {
                $errors[$field] = in_array($field, $signedFields, true)
                    ? 'ยอดต้องเป็นตัวเลข'
                    : 'ยอดต้องเป็นตัวเลขที่ไม่ติดลบ';
                continue;
            }
            if (strlen(explode('.', ltrim($value, '-'), 2)[0]) > self::MAX_INTEGER_DIGITS) {
                $errors[$field] = 'ยอดมีจำนวนหลักมากเกินกว่าที่ระบบรองรับ';
            }
        }

        return $errors;
    }

    private static function coerce(mixed $value): string
    {
        if ($value === null) {
            return '0';
        }
        $str = trim((string) $value);

        return $str === '' ? '0' : $str;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        $str = trim((string) $value);

        return preg_match('/^\d+$/', $str) === 1 ? (int) $str : null;
    }

    private static function monthOf(string $date): ?int
    {
        if (preg_match('/^\d{4}-(\d{2})-\d{2}$/', $date, $m) !== 1) {
            return null;
        }
        $month = (int) $m[1];

        return $month >= 1 && $month <= 12 ? $month : null;
    }

    private static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }

    /**
     * Thai fiscal year for a Gregorian date: October starts the next FY.
     * 2024-10-31 → 2568, 2025-09-30 → 2568, 2025-10-01 → 2569.
     */
    private static function fiscalYearOfDate(string $date): int
    {
        [$year, $month] = array_map('intval', explode('-', $date));
        $buddhistYear = $year + 543;

        return $month >= 10 ? $buddhistYear + 1 : $buddhistYear;
    }
}
