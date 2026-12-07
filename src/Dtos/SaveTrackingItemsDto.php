<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Upsert the monthly tracking amounts for a disbursement record.
 *
 * Each item carries an expense_item_id and five decimal amounts kept as
 * numeric strings (avoids float drift; mirrors BudgetRequestItemDto).
 */
final class SaveTrackingItemsDto
{
    /**
     * @param TrackingItemDto[] $items
     * @param int $revision Optimistic-lock revision the client seeded from;
     *                      -1 when the request omitted it or sent a non-integer
     *                      (validated as missing).
     * @param array<string,string> $rawErrors Parse errors keyed by the client's
     *                      original item position (e.g. "items.3"), raised for
     *                      malformed rows and duplicate expense_item_ids.
     */
    public function __construct(
        public readonly array $items,
        public readonly int $revision = -1,
        private readonly array $rawErrors = [],
    ) {}

    /** @return array<string,string> */
    public function validate(): array
    {
        $errors = $this->rawErrors;

        if ($this->revision < 0) {
            $errors['revision'] = 'ไม่พบเวอร์ชันข้อมูล กรุณาโหลดหน้าใหม่แล้วบันทึกอีกครั้ง';
            return $errors;
        }

        if ($this->items === [] && $errors === []) {
            $errors['items'] = 'กรุณาระบุรายการอย่างน้อย 1 รายการ';
            return $errors;
        }

        foreach ($this->items as $index => $item) {
            foreach ($item->validate() as $field => $message) {
                $errors["items.{$index}.{$field}"] = $message;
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
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];
        $items = [];
        $rawErrors = [];
        $seenIds = [];
        foreach ($rawItems as $position => $rawItem) {
            if (!is_array($rawItem)) {
                // A malformed row must fail the whole request, not be dropped:
                // silently reindexing the rest would save a partial write (M2).
                $rawErrors["items.{$position}"] = 'รูปแบบรายการไม่ถูกต้อง';
                continue;
            }

            $item = TrackingItemDto::fromArray($rawItem);
            if (isset($seenIds[$item->expenseItemId])) {
                $rawErrors["items.{$position}.expense_item_id"] = 'รายการซ้ำในคำขอ (ตรงกับรายการก่อนหน้า)';
                continue;
            }
            $seenIds[$item->expenseItemId] = true;
            $items[] = $item;
        }

        // Integer revision only: a fractional/boolean string must be treated
        // as missing, never truncated into a valid revision (M2).
        $revision = -1;
        if (isset($raw['revision'])
            && (is_int($raw['revision'])
                || (is_string($raw['revision']) && preg_match('/^\d+$/', $raw['revision']) === 1))
        ) {
            $revision = (int) $raw['revision'];
        }

        return new self(items: $items, revision: $revision, rawErrors: $rawErrors);
    }
}
