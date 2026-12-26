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
    public const VALID_SCOPES = ['org_total', 'activity_item', 'transfer_recipient', 'expense_type', 'report_line'];
    public const VALID_CHANNELS = ['allocate', 'on_behalf'];
    private const DIMENSIONS = ['plan_id', 'project_id', 'activity_id', 'expense_type_id', 'expense_item_id'];
    private const NOTE_MAX_LENGTH = 500;
    private const LINE_MAX_LENGTH = 255;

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
        /** PR-03: client file sha256 echoed by the dialog; preview binds to it. */
        public readonly string $contentHash = '',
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

        // A real write needs an explicit dry_run=false. A non-scalar value
        // (nested JSON) is not an explicit false, so it stays a dry run.
        $dryRunValue = $raw['dry_run'] ?? null;
        $dryRun = !(
            array_key_exists('dry_run', $raw)
            && is_scalar($dryRunValue)
            && filter_var($dryRunValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false
        );

        $contentHashRaw = $raw['content_hash'] ?? '';
        $contentHash = is_string($contentHashRaw)
            ? strtolower(trim($contentHashRaw))
            : '';

        return new self(
            rows: $rows,
            dryRun: $dryRun,
            rawErrors: $rawErrors,
            contentHash: $contentHash,
        );
    }

    /**
     * @param array<string,mixed> $rawRow
     * @return array<string,mixed>
     */
    private static function normalize(array $rawRow): array
    {
        $scopeRaw = $rawRow['snapshot_scope'] ?? 'org_total';
        $scope = is_scalar($scopeRaw) ? trim((string) $scopeRaw) : '__invalid__';
        if ($scope === '') {
            $scope = 'org_total';
        }
        $snapshotDateRaw = $rawRow['snapshot_date'] ?? '';
        $snapshotDate = is_scalar($snapshotDateRaw) ? trim((string) $snapshotDateRaw) : '__invalid__';
        $organizationId = self::intOrNull($rawRow['organization_id'] ?? null);
        $fiscalYear = self::intOrNull($rawRow['fiscal_year'] ?? null);

        $row = [
            'organization_id' => $organizationId,
            'fiscal_year' => $fiscalYear ?? 0,
            'snapshot_scope' => $scope,
            'snapshot_date' => $snapshotDate,
            // Derived from the date, never read from the client.
            'fiscal_month' => BudgetSnapshotRepository::monthOf($snapshotDate),
            'plan_id' => self::intOrNull($rawRow['plan_id'] ?? null),
            'project_id' => self::intOrNull($rawRow['project_id'] ?? null),
            'activity_id' => self::intOrNull($rawRow['activity_id'] ?? null),
            'expense_type_id' => self::intOrNull($rawRow['expense_type_id'] ?? null),
            'expense_item_id' => self::intOrNull($rawRow['expense_item_id'] ?? null),
            'allocated_pba' => self::coerce($rawRow['allocated_pba'] ?? null),
            'allocated_received' => self::coerce($rawRow['allocated_received'] ?? null),
            'act_returned' => self::coerce($rawRow['act_returned'] ?? null),
            'transfer' => self::coerce($rawRow['transfer'] ?? null),
            'disbursed' => self::coerce($rawRow['disbursed'] ?? null),
            'pending' => self::coerce($rawRow['pending'] ?? null),
            'po_commitment' => self::coerce($rawRow['po_commitment'] ?? null),
            'remaining' => self::coerce($rawRow['remaining'] ?? null),
            'net_budget' => self::coerce($rawRow['net_budget'] ?? null),
            'holder_organization_id' => self::intOrNull($rawRow['holder_organization_id'] ?? null),
            'transfer_channel' => self::textOrNull($rawRow['transfer_channel'] ?? null),
            'line_name' => self::textOrNull($rawRow['line_name'] ?? null),
            'line_group' => self::textOrNull($rawRow['line_group'] ?? null),
        ];
        // Why a figure differs from the printed one; kept in the batch manifest only.
        $note = self::textOrNull($rawRow['note'] ?? null);
        if ($note !== null) {
            $row['note'] = $note;
        }

        $grainProjectId = ($scope === 'activity_item' && $row['activity_id'] !== null) ? null : $row['project_id'];
        $row['grain_key'] = BudgetSnapshotRepository::grainKey(
            (int) $row['fiscal_year'],
            (string) $row['snapshot_scope'],
            $row['organization_id'],
            (string) $row['snapshot_date'],
            null,
            $row['plan_id'],
            $grainProjectId,
            $row['activity_id'],
            $row['expense_type_id'],
            $row['expense_item_id'],
            $row['holder_organization_id'],
            $row['transfer_channel'],
            $row['line_name'],
        );

        return $row;
    }

    /** @param array<string,mixed> $row @return array<string,string> */
    private function validateRow(array $row): array
    {
        $isRecipient = (string) $row['snapshot_scope'] === 'transfer_recipient';
        $errors = $this->validateTransfer($row, $isRecipient);

        // Only a transfer may leave the receiving unit out: some reports do not name it.
        $mayOmitUnit = $isRecipient && $row['organization_id'] === null;
        if (!$mayOmitUnit && (int) $row['organization_id'] <= 0) {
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

        // Dimension ids must be positive when supplied (intOrNull sentinel).
        foreach (self::DIMENSIONS as $dim) {
            if ($row[$dim] !== null && (int) $row[$dim] <= 0) {
                $errors[$dim] = 'รหัสแผน/โครงการ/กิจกรรม/หมวดรายจ่ายไม่ถูกต้อง';
            }
        }

        // An org_total or transfer_recipient row is the whole organization's figure; carrying a
        // plan/activity/expense dimension would land a second row on the same
        // org+date and be summed into the headline. Dimensions belong to
        // activity_item rows only; an expense_type or report_line row carries just its type.
        $scope = (string) $row['snapshot_scope'];
        if ($scope !== 'activity_item') {
            $hasType = in_array($scope, ['expense_type', 'report_line'], true);
            foreach (self::DIMENSIONS as $dim) {
                if ($row[$dim] !== null && !($hasType && $dim === 'expense_type_id')) {
                    $errors[$dim] = 'แถวระดับหน่วยงานต้องไม่ระบุรหัสแผน/โครงการ/กิจกรรม/หมวดรายจ่าย';
                }
            }
            if ($scope === 'expense_type' && $row['expense_type_id'] === null) {
                $errors['expense_type_id'] = 'แถวแยกประเภทงบต้องระบุรหัสประเภทงบ';
            }
        }
        $errors += self::validateLine($row, $scope === 'report_line');

        // Columns that are inherently signed in the source PDF: a transfer can
        // be a negative movement and remaining goes negative when spending
        // exceeds the net budget (ก.ย. 68: transfer -2,905,649.94, remaining
        // -3,992,461.02). Money returned under the act is always a minus. The rest
        // are stocks that cannot be negative.
        $signedFields = ['act_returned', 'transfer', 'net_budget', 'remaining'];

        foreach ([
            'allocated_pba', 'allocated_received', 'act_returned', 'transfer', 'disbursed',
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

    /**
     * The fields that say whose money was moved, and how.
     *
     * @param array<string,mixed> $row
     * @return array<string,string>
     */
    private function validateTransfer(array $row, bool $isRecipient): array
    {
        $errors = [];
        if (isset($row['note']) && mb_strlen((string) $row['note']) > self::NOTE_MAX_LENGTH) {
            $errors['note'] = 'หมายเหตุยาวเกินไป';
        }

        if (!$isRecipient) {
            foreach (['holder_organization_id', 'transfer_channel'] as $field) {
                if ($row[$field] !== null) {
                    $errors[$field] = 'ระบุได้เฉพาะแถวผู้รับโอน';
                }
            }

            return $errors;
        }

        if ((int) $row['holder_organization_id'] <= 0) {
            $errors['holder_organization_id'] = 'แถวผู้รับโอนต้องระบุหน่วยเจ้าของงบ';
        } elseif ($row['holder_organization_id'] === $row['organization_id']) {
            $errors['holder_organization_id'] = 'หน่วยเจ้าของงบต้องไม่ใช่หน่วยเดียวกับผู้รับโอน';
        }
        if (!in_array($row['transfer_channel'], self::VALID_CHANNELS, true)) {
            $errors['transfer_channel'] = 'วิธีโอนไม่ถูกต้อง';
        }
        // The act budget stays with its owner; a second copy would double the totals.
        foreach (['allocated_pba', 'allocated_received', 'act_returned'] as $field) {
            if (is_numeric($row[$field]) && (float) $row[$field] !== 0.0) {
                $errors[$field] = 'แถวผู้รับโอนต้องไม่มีงบตาม พ.ร.บ. หรืองบที่ได้รับจัดสรร';
            }
        }

        return $errors;
    }

    /**
     * The name of a report line; no other row has one.
     *
     * @param array<string,mixed> $row
     * @return array<string,string>
     */
    private static function validateLine(array $row, bool $isLine): array
    {
        $errors = [];
        foreach (['line_name', 'line_group'] as $field) {
            if (!$isLine && $row[$field] !== null) {
                $errors[$field] = 'ระบุได้เฉพาะแถวรายการของรายงาน';
            } elseif (mb_strlen((string) $row[$field]) > self::LINE_MAX_LENGTH) {
                $errors[$field] = 'ชื่อรายการยาวเกินไป';
            }
        }
        if ($isLine && $row['line_name'] === null) {
            $errors['line_name'] = 'แถวรายการของรายงานต้องระบุชื่อรายการ';
        }

        return $errors;
    }

    private static function textOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_scalar($value)) {
            return '__invalid__';
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function coerce(mixed $value): string
    {
        if ($value === null) {
            return '0';
        }
        if (!is_scalar($value)) {
            // Nested JSON must fail validateRow(), not crash on (string).
            return '__invalid__';
        }
        $str = trim((string) $value);

        return $str === '' ? '0' : $str;
    }

    /**
     * Dimension ids: only a positive integer (or its digit-string form) is
     * accepted. Anything else — "abc", 0, negatives, floats, arrays —
     * becomes the -1 sentinel so validateRow() reports the field instead
     * of silently coercing it to null and changing the grain key.
     */
    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value > 0 ? $value : -1;
        }
        if (!is_string($value)) {
            return -1;
        }
        $str = trim($value);
        if ($str === '') {
            return null;
        }

        return preg_match('/^\d+$/', $str) === 1 && (int) $str > 0 ? (int) $str : -1;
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
