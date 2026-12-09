<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * Create/update payload for a KPI definition (kpi_definitions, migrations
 * 050 + 104). UpdateKpiDefinitionDto extends this class: PUT replaces the
 * full definition, so both carry the same required set.
 *
 * Optional keys default to the schema defaults from 050/104. Validation
 * returns a field => Thai-message map, empty = valid.
 */
class CreateKpiDefinitionDto
{
    use RequestHelpers;

    public const METRIC_TYPES = [
        'disbursement_pct', 'approval_count', 'processing_time', 'project_count',
        'activity_completed', 'percentage', 'amount', 'count', 'days', 'ratio', 'custom',
    ];

    public const TARGET_TYPES = ['fixed', 'cumulative', 'average', 'minimum', 'maximum'];

    public const KPI_LEVELS = ['ministry_goal', 'agency_goal', 'output_project', 'activity'];

    public const INDICATOR_CATEGORIES = ['quantity', 'quality'];

    private const FY_MIN = 2500;
    private const FY_MAX = 2600;

    final public function __construct(
        public readonly int $kpiSourceId,
        public readonly string $code,
        public readonly string $nameTh,
        public readonly int $fiscalYear,
        public readonly ?string $nameEn = null,
        public readonly ?string $description = null,
        public readonly string $metricType = 'percentage',
        public readonly ?string $calculationMethod = null,
        public readonly ?string $unit = '%',
        public readonly bool $hasTarget = true,
        public readonly string $targetType = 'fixed',
        public readonly ?string $displayFormat = '0.00',
        public readonly ?string $colorGood = '#22c55e',
        public readonly ?string $colorWarning = '#f59e0b',
        public readonly ?string $colorBad = '#ef4444',
        public readonly ?string $icon = null,
        public readonly int $sortOrder = 0,
        public readonly bool $isActive = true,
        public readonly string $kpiLevel = 'activity',
        public readonly string $indicatorCategory = 'quantity',
        public readonly ?string $serviceGoalText = null,
    ) {}

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->kpiSourceId <= 0) {
            $errors['kpi_source_id'] = 'กรุณาระบุแหล่งข้อมูล KPI';
        }
        if ($this->code === '') {
            $errors['code'] = 'กรุณาระบุรหัส KPI';
        } elseif (preg_match('/^[A-Za-z][A-Za-z0-9_]{0,49}$/', $this->code) !== 1) {
            $errors['code'] = 'รหัส KPI ต้องเป็น a-z, A-Z, 0-9, _ และขึ้นต้นด้วยตัวอักษร (≤50)';
        }
        if ($this->nameTh === '') {
            $errors['name_th'] = 'กรุณาระบุชื่อ KPI';
        } elseif (mb_strlen($this->nameTh) > 500) {
            $errors['name_th'] = 'ชื่อ KPI ต้องไม่เกิน 500 ตัวอักษร';
        }
        if ($this->nameEn !== null && mb_strlen($this->nameEn) > 500) {
            $errors['name_en'] = 'ชื่อ KPI (อังกฤษ) ต้องไม่เกิน 500 ตัวอักษร';
        }
        if ($this->fiscalYear < self::FY_MIN || $this->fiscalYear > self::FY_MAX) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }
        if (!in_array($this->metricType, self::METRIC_TYPES, true)) {
            $errors['metric_type'] = 'ประเภท Metric ไม่ถูกต้อง';
        }
        if (!in_array($this->targetType, self::TARGET_TYPES, true)) {
            $errors['target_type'] = 'ประเภทเป้าหมายไม่ถูกต้อง';
        }
        if (!in_array($this->kpiLevel, self::KPI_LEVELS, true)) {
            $errors['kpi_level'] = 'ระดับตัวชี้วัดไม่ถูกต้อง';
        }
        if (!in_array($this->indicatorCategory, self::INDICATOR_CATEGORIES, true)) {
            $errors['indicator_category'] = 'หมวดตัวชี้วัดไม่ถูกต้อง';
        }
        if ($this->unit !== null && mb_strlen($this->unit) > 50) {
            $errors['unit'] = 'หน่วยวัดต้องไม่เกิน 50 ตัวอักษร';
        }
        if ($this->serviceGoalText !== null && mb_strlen($this->serviceGoalText) > 500) {
            $errors['service_goal_text'] = 'เป้าหมายการให้บริการต้องไม่เกิน 500 ตัวอักษร';
        }
        foreach (['color_good' => $this->colorGood, 'color_warning' => $this->colorWarning, 'color_bad' => $this->colorBad] as $field => $color) {
            if ($color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
                $errors[$field] = 'รหัสสีต้องอยู่ในรูปแบบ #RRGGBB';
            }
        }

        return $errors;
    }

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();

        return new static(
            kpiSourceId: (int) ($raw['kpi_source_id'] ?? 0),
            code: trim((string) ($raw['code'] ?? '')),
            nameTh: trim((string) ($raw['name_th'] ?? '')),
            fiscalYear: (int) ($raw['fiscal_year'] ?? 0),
            nameEn: self::nullableString($raw['name_en'] ?? null),
            description: self::nullableString($raw['description'] ?? null),
            metricType: (string) ($raw['metric_type'] ?? 'percentage'),
            calculationMethod: self::nullableString($raw['calculation_method'] ?? null),
            unit: self::nullableString($raw['unit'] ?? '%'),
            hasTarget: self::boolValue($raw['has_target'] ?? true),
            targetType: (string) ($raw['target_type'] ?? 'fixed'),
            displayFormat: self::nullableString($raw['display_format'] ?? '0.00'),
            colorGood: self::nullableString($raw['color_good'] ?? null),
            colorWarning: self::nullableString($raw['color_warning'] ?? null),
            colorBad: self::nullableString($raw['color_bad'] ?? null),
            icon: self::nullableString($raw['icon'] ?? null),
            sortOrder: (int) ($raw['sort_order'] ?? 0),
            isActive: self::boolValue($raw['is_active'] ?? true),
            kpiLevel: (string) ($raw['kpi_level'] ?? 'activity'),
            indicatorCategory: (string) ($raw['indicator_category'] ?? 'quantity'),
            serviceGoalText: self::nullableString($raw['service_goal_text'] ?? null),
        );
    }

    private static function boolValue(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }
}
