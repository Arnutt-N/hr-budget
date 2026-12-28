<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Shared query input for the PR 3A read endpoints: a fiscal year that defaults
 * to config('app').fiscal_year.current (same rule as AnalyticsQueryDto) plus an
 * optional org_id kept as a raw string so a malformed value is a 422 instead of
 * being silently dropped.
 *
 * $yearKey lets the MTEF endpoints read base_fiscal_year with the same
 * validation and default behaviour; the validation message follows the key.
 *
 * Org scope itself is NOT taken from here; services resolve it through
 * AccessScopeResolver so a client cannot widen its own visibility.
 */
final class FiscalOrgQueryDto
{
    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    public function __construct(
        public readonly int $fiscalYear,
        public readonly ?string $orgIdParam = null,
        public readonly string $yearKey = 'fiscal_year',
        public readonly ?string $orgIdsParam = null,
        public readonly bool $exactOrgs = false,
    ) {}

    /** @param array{current?: int}|null $fiscalYearConfig */
    public static function fromQueryString(string $yearKey = 'fiscal_year', ?array $fiscalYearConfig = null): self
    {
        $yearParam = $_GET[$yearKey] ?? null;
        if ($yearParam !== null && ctype_digit((string) $yearParam)) {
            $fiscalYear = (int) $yearParam;
        } else {
            $fiscalYearConfig ??= (require __DIR__ . '/../../config/app.php')['fiscal_year'] ?? [];
            $fiscalYear = (int) ($fiscalYearConfig['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
        }

        return new self(
            fiscalYear: $fiscalYear,
            orgIdParam: self::queryString('org_id'),
            yearKey: $yearKey,
            orgIdsParam: self::queryString('org_ids'),
            exactOrgs: ($_GET['exact_orgs'] ?? null) === '1',
        );
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors[$this->yearKey] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        $parsed = OrgIdsParser::parse($this->orgIdsParam, $this->orgIdParam);
        if (!$parsed['ok']) {
            $errors[$parsed['field'] ?? 'org_ids'] = $parsed['error'] ?? 'รหัสหน่วยงานไม่ถูกต้อง';
        }

        return $errors;
    }

    /** Safe only after validate() returned no errors. */
    public function orgId(): ?int
    {
        $ids = $this->orgIds();
        if ($ids === null || count($ids) !== 1) {
            return null;
        }

        return $ids[0];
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

    private static function queryString(string $key): ?string
    {
        $value = $_GET[$key] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
