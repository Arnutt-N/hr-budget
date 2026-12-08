<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Query input for the snapshot read endpoints. Mirrors AnalyticsQueryDto:
 * readonly props, fromQueryString() reads $_GET, validate() returns a field =>
 * Thai-message map.
 *
 * The org scope is NOT taken from here; it comes from AccessScopeResolver so a
 * client cannot widen its own visibility. `scope` is whitelisted because it
 * reaches a SQL predicate.
 */
final class BudgetSnapshotQueryDto
{
    public const VALID_SCOPES = ['org_total', 'activity_item'];

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    public function __construct(
        public readonly int $fiscalYear,
        public readonly ?string $asOfDate = null,
        public readonly string $scope = 'org_total',
        public readonly ?int $orgId = null,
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

        $scope = trim((string) ($_GET['scope'] ?? 'org_total'));
        if ($scope === '') {
            $scope = 'org_total';
        }

        $orgId = null;
        $orgParam = $_GET['org_id'] ?? null;
        if ($orgParam !== null && ctype_digit((string) $orgParam) && (int) $orgParam > 0) {
            $orgId = (int) $orgParam;
        }

        return new self(fiscalYear: $fiscalYear, asOfDate: $asOfDate, scope: $scope, orgId: $orgId);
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

        if (!in_array($this->scope, self::VALID_SCOPES, true)) {
            $errors['scope'] = 'ระดับข้อมูลไม่ถูกต้อง';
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
