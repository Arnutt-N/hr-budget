<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Query input for the snapshot read endpoints. Mirrors AnalyticsQueryDto:
 * readonly props, fromQueryString() reads $_GET, validate() returns a field =>
 * Thai-message map.
 *
 * The org scope is NOT taken from here; it comes from AccessScopeResolver so a
 * client cannot widen its own visibility.
 *
 * ponytail: no `scope`/`org_id` yet. /latest always serves the org_total grain,
 * and a validated-but-inert input is a false affordance. Add them together with
 * the activity_item read that consumes them (PR 1B breakdown reads).
 */
final class BudgetSnapshotQueryDto
{
    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    public function __construct(
        public readonly int $fiscalYear,
        public readonly ?string $asOfDate = null,
    ) {}

    /** @param array{current?: int}|null $fiscalYearConfig */
    public static function fromQueryString(?array $fiscalYearConfig = null): self
    {
        $yearParam = $_GET['fiscal_year'] ?? null;
        if ($yearParam !== null && ctype_digit((string) $yearParam)) {
            $fiscalYear = (int) $yearParam;
        } else {
            $fiscalYearConfig ??= (require __DIR__ . '/../../config/app.php')['fiscal_year'] ?? [];
            $fiscalYear = (int) ($fiscalYearConfig['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
        }

        $asOfDate = $_GET['as_of_date'] ?? null;
        $asOfDate = is_string($asOfDate) ? trim($asOfDate) : null;
        if ($asOfDate === '') {
            $asOfDate = null;
        }

        return new self(fiscalYear: $fiscalYear, asOfDate: $asOfDate);
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        if ($this->asOfDate !== null && !$this->isValidDate($this->asOfDate)) {
            $errors['as_of_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
        }

        return $errors;
    }

    private function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }
}
