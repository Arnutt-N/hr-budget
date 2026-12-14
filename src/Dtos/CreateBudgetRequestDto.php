<?php

declare(strict_types=1);

namespace App\Dtos;

final class CreateBudgetRequestDto
{
    /** Same bytes as the ascii_bin column, so two keys match only when every byte does. */
    private const IDEMPOTENCY_KEY_PATTERN = '/^[A-Za-z0-9._:-]{1,191}\z/';
    private const IDEMPOTENCY_KEY_ERROR = 'idempotency_key ต้องยาว 1-191 ตัวอักษร และใช้ได้เฉพาะ A-Z a-z 0-9 . _ : -';

    /**
     * @param BudgetRequestItemDto[] $items
     */
    public function __construct(
        public readonly string $requestTitle,
        public readonly int $fiscalYear,
        public readonly ?int $orgId,
        public readonly array $items,
        public readonly ?string $idempotencyKey = null,
    ) {}

    /**
     * @return array<string,string>
     */
    public function validate(): array
    {
        $errors = [];

        if ($this->idempotencyKey !== null && preg_match(self::IDEMPOTENCY_KEY_PATTERN, $this->idempotencyKey) !== 1) {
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

    /** @param array<string,mixed> $raw */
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
        $keyRaw = $raw['idempotency_key'] ?? null;

        return new self(
            requestTitle: is_scalar($titleRaw) ? trim((string) $titleRaw) : '',
            fiscalYear: is_scalar($raw['fiscal_year'] ?? null) ? (int) $raw['fiscal_year'] : 0,
            orgId: is_scalar($orgIdRaw) ? (int) $orgIdRaw : null,
            items: $items,
            // A non-string key becomes '' so validate() rejects it like any malformed key.
            idempotencyKey: $keyRaw === null ? null : (is_string($keyRaw) ? $keyRaw : ''),
        );
    }
}
