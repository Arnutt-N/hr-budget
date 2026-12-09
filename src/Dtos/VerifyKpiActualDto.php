<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Dtos\Concerns\RequestHelpers;

/**
 * PUT /api/v1/kpi/actuals/{id}/verify payload: {verified: bool,
 * verification_notes?: string}. verified=false clears the verification
 * fields on the row.
 */
final class VerifyKpiActualDto
{
    use RequestHelpers;

    public function __construct(
        public readonly ?bool $verified,
        public readonly ?string $verificationNotes = null,
    ) {}

    /** @return array<string,string> */
    public function validate(): array
    {
        if ($this->verified === null) {
            return ['verified' => 'กรุณาระบุสถานะการตรวจสอบ (true/false)'];
        }

        return [];
    }

    public static function fromRequest(): self
    {
        $raw = self::jsonBody();

        return new self(
            verified: filter_var($raw['verified'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            verificationNotes: self::nullableString($raw['verification_notes'] ?? null),
        );
    }
}
