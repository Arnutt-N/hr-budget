<?php

declare(strict_types=1);

namespace App\Dtos;

final class UpdateBudgetRequestDto
{
    /**
     * @param BudgetRequestItemDto[]|null $items  null = keep existing; array = replace all
     * @param int $revision  optimistic-lock revision the client loaded; -1 = missing/malformed
     */
    public function __construct(
        public readonly ?string $requestTitle = null,
        public readonly ?int $fiscalYear = null,
        public readonly ?int $orgId = null,
        public readonly ?array $items = null,
        public readonly int $revision = -1,
    ) {}

    /**
     * @return array<string,string>
     */
    public function validate(): array
    {
        $errors = [];

        // A no-op update writes nothing, so it needs no revision to guard.
        if ($this->hasUpdates() && $this->revision < 0) {
            $errors['revision'] = 'ไม่พบเวอร์ชันข้อมูล กรุณาโหลดหน้าใหม่แล้วบันทึกอีกครั้ง';
        }

        if ($this->fiscalYear !== null && ($this->fiscalYear < 2400 || $this->fiscalYear > 2700)) {
            $errors['fiscal_year'] = 'ปีงบประมาณไม่ถูกต้อง';
        }

        if ($this->items !== null && count($this->items) === 0) {
            $errors['items'] = 'ต้องมีรายการอย่างน้อย 1 รายการ';
        }

        if ($this->items !== null) {
            foreach ($this->items as $i => $item) {
                $itemErrors = $item->validate();
                foreach ($itemErrors as $field => $msg) {
                    $errors["items[{$i}][{$field}]"] = $msg;
                }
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
        $items = null;
        if (array_key_exists('items', $raw)) {
            $items = [];
            $rawItems = $raw['items'];
            if (is_array($rawItems)) {
                foreach ($rawItems as $itemRaw) {
                    if (is_array($itemRaw)) {
                        $items[] = BudgetRequestItemDto::fromArray($itemRaw);
                    }
                }
            }
        }

        $titleRaw = $raw['request_title'] ?? null;
        $fiscalYearRaw = $raw['fiscal_year'] ?? null;
        $orgIdRaw = $raw['org_id'] ?? null;

        $revision = -1;
        if (isset($raw['revision'])
            && (is_int($raw['revision'])
                || (is_string($raw['revision']) && preg_match('/^\d+$/', $raw['revision']) === 1))
        ) {
            $revision = (int) $raw['revision'];
        }

        return new self(
            requestTitle: array_key_exists('request_title', $raw)
                ? (is_scalar($titleRaw) ? trim((string) $titleRaw) : '')
                : null,
            fiscalYear: array_key_exists('fiscal_year', $raw)
                ? (is_scalar($fiscalYearRaw) ? (int) $fiscalYearRaw : 0)
                : null,
            orgId: is_scalar($orgIdRaw) ? (int) $orgIdRaw : null,
            items: $items,
            revision: $revision,
        );
    }

    public function hasUpdates(): bool
    {
        return $this->requestTitle !== null
            || $this->fiscalYear !== null
            || $this->orgId !== null
            || $this->items !== null;
    }
}
