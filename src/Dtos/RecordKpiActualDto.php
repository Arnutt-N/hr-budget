<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * POST /api/v1/kpi/actuals payload. achievement_rate, variance and status
 * are never taken from the client; KpiService derives them from the target.
 */
final class RecordKpiActualDto
{
    use RequestHelpers;

    /** @param array<string,mixed>|null $supportingData */
    public function __construct(
        public readonly int $kpiTargetId,
        public readonly string $actualValue,
        public readonly string $recordedDate,
        public readonly ?array $supportingData = null,
        public readonly ?string $sourceReference = null,
        public readonly ?string $remarks = null,
    ) {}

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = [];

        if ($this->kpiTargetId <= 0) {
            $errors['kpi_target_id'] = 'กรุณาระบุเป้าหมาย KPI';
        }
        if (!is_numeric($this->actualValue)) {
            $errors['actual_value'] = 'ค่าผลการดำเนินงานต้องเป็นตัวเลข';
        }
        if (!self::isValidDate($this->recordedDate)) {
            $errors['recorded_date'] = 'รูปแบบวันที่ต้องเป็น YYYY-MM-DD';
        }
        if ($this->sourceReference !== null && mb_strlen($this->sourceReference) > 255) {
            $errors['source_reference'] = 'แหล่งอ้างอิงต้องไม่เกิน 255 ตัวอักษร';
        }

        return $errors;
    }

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();
        $supportingData = $raw['supporting_data'] ?? null;

        return new self(
            kpiTargetId: (int) ($raw['kpi_target_id'] ?? 0),
            actualValue: is_scalar($raw['actual_value'] ?? null) ? trim((string) $raw['actual_value']) : '',
            recordedDate: is_scalar($raw['recorded_date'] ?? null) ? trim((string) $raw['recorded_date']) : '',
            supportingData: is_array($supportingData) ? $supportingData : null,
            sourceReference: self::nullableString($raw['source_reference'] ?? null),
            remarks: self::nullableString($raw['remarks'] ?? null),
        );
    }
}
