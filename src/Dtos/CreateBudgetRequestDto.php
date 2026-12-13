<?php

declare(strict_types=1);

namespace App\Dtos;

final class CreateBudgetRequestDto
{
    private const IDEMPOTENCY_KEY_MAX_LENGTH = 191;
    private const IDEMPOTENCY_KEY_ERROR = 'idempotency_key ต้องเป็นข้อความที่ไม่ว่างและยาวไม่เกิน ' . self::IDEMPOTENCY_KEY_MAX_LENGTH . ' ตัวอักษร';

    /**
     * @param BudgetRequestItemDto[] $items
     * @param array<string,string> $rawErrors parse-time errors (key sent as a non-string)
     */
    public function __construct(
        public readonly string $requestTitle,
        public readonly int $fiscalYear,
        public readonly ?int $orgId,
        public readonly array $items,
        public readonly ?string $idempotencyKey = null,
        private readonly array $rawErrors = [],
    ) {}

    /**
     * @return array<string,string>
     */
    public function validate(): array
    {
        $errors = $this->rawErrors;

        if ($this->idempotencyKey !== null
            && ($this->idempotencyKey === '' || mb_strlen($this->idempotencyKey) > self::IDEMPOTENCY_KEY_MAX_LENGTH)
        ) {
            $errors['idempotency_key'] = self::IDEMPOTENCY_KEY_ERROR;
        }

        if ($this->requestTitle === '') {
            $errors['request_title'] = 'กรุณาระบุชื่อคำขอ';
        } elseif (mb_strlen($this->requestTitle) > 255) {
            $errors['request_title'] = 'ชื่อคำขอต้องไม่เกิน 255 ตัวอักษร';
        }

        if ($this->fiscalYear < 2400 || $this->fiscalYear > 2700) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        if (count($this->items) === 0) {
            $errors['items'] = 'ต้องมีรายการอย่างน้อย 1 รายการ';
        }

        foreach ($this->items as $i => $item) {
            $itemErrors = $item->validate();
            foreach ($itemErrors as $field => $msg) {
                $errors["items[{$i}][{$field}]"] = $msg;
            }
        }

        return $errors;
    }

    public static function fromRequest(): self
    {
        $raw = [];
        $body = file_get_contents('php://input');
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
        $items = [];
        $rawItems = $raw['items'] ?? [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $itemRaw) {
                if (is_array($itemRaw)) {
                    $items[] = BudgetRequestItemDto::fromArray($itemRaw);
                }
            }
        }

        $orgIdRaw = $raw['org_id'] ?? null;
        $titleRaw = $raw['request_title'] ?? '';
        // null counts as absent; any other non-string is a 422, never coerced.
        $keyRaw = $raw['idempotency_key'] ?? null;
        $keyMalformed = $keyRaw !== null && !is_string($keyRaw);

        return new self(
            requestTitle: is_scalar($titleRaw) ? trim((string) $titleRaw) : '',
            fiscalYear: is_scalar($raw['fiscal_year'] ?? null) ? (int) $raw['fiscal_year'] : 0,
            orgId: is_scalar($orgIdRaw) ? (int) $orgIdRaw : null,
            items: $items,
            idempotencyKey: is_string($keyRaw) ? $keyRaw : null,
            rawErrors: $keyMalformed ? ['idempotency_key' => self::IDEMPOTENCY_KEY_ERROR] : [],
        );
    }
}
