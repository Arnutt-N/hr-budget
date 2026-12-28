<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Query input for the Plan-vs-Actual endpoints. Mirrors BudgetSnapshotQueryDto:
 * readonly props, fromQueryString() reads $_GET, validate() returns a
 * field => Thai-message map.
 *
 * org_id/plan_id stay as raw strings so a malformed value is a 422 instead of
 * being silently ignored; orgId()/planId() are only safe after validate()
 * returns no errors. The org scope itself is NOT taken from here; it comes
 * from AccessScopeResolver so a client cannot widen its own visibility.
 */
final class PlanVsActualQueryDto
{
    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    public function __construct(
        public readonly int $fiscalYear,
        public readonly ?string $orgIdParam = null,
        public readonly ?string $planIdParam = null,
        public readonly ?string $asOfDate = null,
        public readonly ?string $orgIdsParam = null,
        public readonly bool $exactOrgs = false,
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

        return new self(
            fiscalYear: $fiscalYear,
            orgIdParam: self::queryString('org_id'),
            planIdParam: self::queryString('plan_id'),
            asOfDate: self::queryString('as_of_date'),
            orgIdsParam: self::queryString('org_ids'),
            exactOrgs: ($_GET['exact_orgs'] ?? null) === '1',
        );
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        $parsedOrgs = OrgIdsParser::parse($this->orgIdsParam, $this->orgIdParam);
        if (!$parsedOrgs['ok']) {
            $errors[$parsedOrgs['field'] ?? 'org_ids'] = $parsedOrgs['error'] ?? 'รหัสหน่วยงานไม่ถูกต้อง';
        }

        if ($this->planIdParam !== null && !$this->isPositiveInt($this->planIdParam)) {
            $errors['plan_id'] = 'รหัสแผนงานไม่ถูกต้อง';
        }

        if ($this->asOfDate !== null && !$this->isValidDate($this->asOfDate)) {
            $errors['as_of_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
        }

        return $errors;
    }

    /**
     * Safe only after validate() returned no errors.
     *
     * @return list<int>|null
     */
    public function orgIds(): ?array
    {
        return OrgIdsParser::parse($this->orgIdsParam, $this->orgIdParam)['ids'];
    }

    /** Safe only after validate() returned no errors. */
    public function orgId(): ?int
    {
        return $this->orgIdParam === null ? null : (int) $this->orgIdParam;
    }

    /** Safe only after validate() returned no errors. */
    public function planId(): ?int
    {
        return $this->planIdParam === null ? null : (int) $this->planIdParam;
    }

    private static function queryString(string $key): ?string
    {
        $value = $_GET[$key] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function isPositiveInt(string $value): bool
    {
        return ctype_digit($value) && (int) $value > 0;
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
