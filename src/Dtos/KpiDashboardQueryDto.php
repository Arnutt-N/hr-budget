<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Query input for GET /api/v1/kpi/dashboard. Mirrors PlanVsActualQueryDto:
 * readonly props, fromQueryString() reads $_GET, validate() returns a
 * field => Thai-message map. Raw strings are kept so a malformed value is a
 * 422 instead of being silently dropped; accessors are only safe after
 * validate() returns no errors.
 *
 * The org scope itself is NOT taken from here; KpiService intersects
 * ?org_id= with AccessScopeResolver's kpi.view scope (foreign org = 403).
 */
final class KpiDashboardQueryDto
{
    public const KPI_LEVELS = ['ministry_goal', 'agency_goal', 'output_project', 'activity'];

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    public function __construct(
        public readonly int $fiscalYear,
        public readonly ?string $kpiLevelParam = null,
        public readonly ?string $orgIdParam = null,
        public readonly ?string $quarterParam = null,
    ) {}

    /** @param array{current?: int}|null $fiscalYearConfig */
    public static function fromQueryString(?array $fiscalYearConfig = null): self
    {
        $yearParam = $_GET['fiscal_year'] ?? null;
        if (is_string($yearParam) && ctype_digit($yearParam)) {
            $fiscalYear = (int) $yearParam;
        } else {
            $fiscalYearConfig ??= (require __DIR__ . '/../../config/app.php')['fiscal_year'] ?? [];
            $fiscalYear = (int) ($fiscalYearConfig['current'] ?? throw new \RuntimeException('Missing fiscal year configuration'));
        }

        return new self(
            fiscalYear: $fiscalYear,
            kpiLevelParam: self::queryString('kpi_level'),
            orgIdParam: self::queryString('org_id'),
            quarterParam: self::queryString('quarter'),
        );
    }

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }
        if ($this->kpiLevelParam !== null && !in_array($this->kpiLevelParam, self::KPI_LEVELS, true)) {
            $errors['kpi_level'] = 'ระดับตัวชี้วัดไม่ถูกต้อง';
        }
        if ($this->orgIdParam !== null && (!ctype_digit($this->orgIdParam) || (int) $this->orgIdParam <= 0)) {
            $errors['org_id'] = 'รหัสหน่วยงานไม่ถูกต้อง';
        }
        if ($this->quarterParam !== null && (!ctype_digit($this->quarterParam) || (int) $this->quarterParam < 1 || (int) $this->quarterParam > 4)) {
            $errors['quarter'] = 'ไตรมาสต้องอยู่ระหว่าง 1 ถึง 4';
        }

        return $errors;
    }

    /** Safe only after validate() returned no errors. */
    public function kpiLevel(): ?string
    {
        return $this->kpiLevelParam;
    }

    /** Safe only after validate() returned no errors. */
    public function orgId(): ?int
    {
        return $this->orgIdParam === null ? null : (int) $this->orgIdParam;
    }

    /** Safe only after validate() returned no errors. */
    public function quarter(): ?int
    {
        return $this->quarterParam === null ? null : (int) $this->quarterParam;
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
