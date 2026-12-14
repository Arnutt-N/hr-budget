<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use PHPUnit\Framework\TestCase;
use App\Dtos\BudgetRequestItemDto;
use App\Dtos\CreateBudgetRequestDto;
use App\Dtos\UpdateBudgetRequestDto;
use App\Dtos\ApprovalActionDto;
use App\Dtos\BudgetRequestListQueryDto;

class BudgetRequestDtoTest extends TestCase
{
    // --- BudgetRequestItemDto ---

    /** @test */
    public function item_amount_is_quantity_times_unit_price(): void
    {
        $item = new BudgetRequestItemDto('Paper', '10', '25.50');
        $this->assertSame('255.00', $item->amount());
    }

    /** @test */
    public function item_validate_empty_name_fails(): void
    {
        $item = new BudgetRequestItemDto('', '1', '100');
        $errors = $item->validate();
        $this->assertArrayHasKey('item_name', $errors);
    }

    /** @test */
    public function item_validate_negative_quantity_fails(): void
    {
        $item = new BudgetRequestItemDto('Test', '-1', '100');
        $errors = $item->validate();
        $this->assertArrayHasKey('quantity', $errors);
    }

    /** @test */
    public function item_validate_valid_passes(): void
    {
        $item = new BudgetRequestItemDto('Test item', '5', '100.00');
        $this->assertEmpty($item->validate());
    }

    /** @test */
    public function item_validate_name_exceeds_255_fails(): void
    {
        $item = new BudgetRequestItemDto(str_repeat('x', 256), '1', '100');
        $errors = $item->validate();
        $this->assertArrayHasKey('item_name', $errors);
    }

    /** @test */
    public function item_validate_remark_exceeds_1000_fails(): void
    {
        $item = new BudgetRequestItemDto('Test', '1', '100', str_repeat('x', 1001));
        $errors = $item->validate();
        $this->assertArrayHasKey('remark', $errors);
    }

    /** @test */
    public function item_from_array_parses_correctly(): void
    {
        $item = BudgetRequestItemDto::fromArray([
            'item_name' => '  Pens  ',
            'quantity' => '3',
            'unit_price' => '50',
            'remark' => 'Blue ink',
        ]);
        $this->assertSame('Pens', $item->itemName);
        $this->assertSame('3', $item->quantity);
        $this->assertSame('50', $item->unitPrice);
        $this->assertSame('Blue ink', $item->remark);
    }

    /** @test */
    public function item_from_array_non_scalar_fields_do_not_crash(): void
    {
        // JSON array/object values must fail validation, not throw
        // "Array to string conversion" (which the error handler makes a 500).
        $item = BudgetRequestItemDto::fromArray([
            'item_name' => ['Pens'],
            'quantity' => ['3'],
            'unit_price' => ['50'],
            'remark' => ['Blue'],
            'category_item_id' => ['x'],
        ]);

        $errors = $item->validate();
        $this->assertArrayHasKey('item_name', $errors);
        $this->assertArrayHasKey('quantity', $errors);
        $this->assertArrayHasKey('unit_price', $errors);
    }

    // --- ApprovalActionDto ---

    /** @test */
    public function approve_with_no_note_is_valid(): void
    {
        $dto = new ApprovalActionDto(null);
        $this->assertEmpty($dto->validate('approve'));
    }

    /** @test */
    public function reject_without_note_is_invalid(): void
    {
        $dto = new ApprovalActionDto(null);
        $errors = $dto->validate('reject');
        $this->assertArrayHasKey('note', $errors);
    }

    /** @test */
    public function reject_with_note_is_valid(): void
    {
        $dto = new ApprovalActionDto('Missing documentation');
        $this->assertEmpty($dto->validate('reject'));
    }

    /** @test */
    public function approve_note_exceeds_2000_fails(): void
    {
        $dto = new ApprovalActionDto(str_repeat('x', 2001));
        $errors = $dto->validate('approve');
        $this->assertArrayHasKey('note', $errors);
    }

    // --- BudgetRequestListQueryDto ---

    /** @test */
    public function list_query_offset_calculation(): void
    {
        $dto = new BudgetRequestListQueryDto(page: 3, perPage: 20);
        $this->assertSame(40, $dto->offset());
    }

    /** @test */
    public function list_query_invalid_status_fails(): void
    {
        $dto = new BudgetRequestListQueryDto(status: 'unknown');
        $errors = $dto->validate();
        $this->assertArrayHasKey('status', $errors);
    }

    /** @test */
    public function list_query_valid_status_passes(): void
    {
        $dto = new BudgetRequestListQueryDto(status: 'pending');
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function list_query_to_filters_excludes_nulls(): void
    {
        $dto = new BudgetRequestListQueryDto(status: 'draft');
        $filters = $dto->toFilters();
        $this->assertSame(['status' => 'draft'], $filters);
    }

    // --- CreateBudgetRequestDto ---

    /** @test */
    public function create_dto_empty_items_fails(): void
    {
        $dto = new CreateBudgetRequestDto('Test', 2569, null, []);
        $errors = $dto->validate();
        $this->assertArrayHasKey('items', $errors);
    }

    /** @test */
    public function create_dto_valid_passes(): void
    {
        $items = [new BudgetRequestItemDto('Item A', '2', '100')];
        $dto = new CreateBudgetRequestDto('Test Request', 2569, null, $items);
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function create_dto_title_exceeds_255_fails(): void
    {
        $items = [new BudgetRequestItemDto('Item A', '2', '100')];
        $dto = new CreateBudgetRequestDto(str_repeat('x', 256), 2569, null, $items);
        $errors = $dto->validate();
        $this->assertArrayHasKey('request_title', $errors);
    }

    /** @test */
    public function create_dto_without_key_has_null_key_and_is_valid(): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload());

        $this->assertNull($dto->idempotencyKey);
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function create_dto_from_array_parses_the_idempotency_key(): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload(['idempotency_key' => 'tab-1']));

        $this->assertSame('tab-1', $dto->idempotencyKey);
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function create_dto_treats_a_null_key_as_absent(): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload(['idempotency_key' => null]));

        $this->assertNull($dto->idempotencyKey);
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function create_dto_accepts_a_key_of_191_chars(): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload(['idempotency_key' => str_repeat('k', 191)]));

        $this->assertEmpty($dto->validate());
    }

    /**
     * @test
     * @dataProvider invalidIdempotencyKeys
     */
    public function create_dto_rejects_an_invalid_idempotency_key(mixed $key): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload(['idempotency_key' => $key]));

        $this->assertArrayHasKey('idempotency_key', $dto->validate());
    }

    /** @return array<string,array{mixed}> */
    public static function invalidIdempotencyKeys(): array
    {
        return [
            'integer' => [123],
            'boolean' => [true],
            'array' => [['a']],
            'empty string' => [''],
            '192 chars' => [str_repeat('k', 192)],
            '192 multibyte chars' => [str_repeat('ก', 192)],
            'trailing space' => ['Key-1 '],
            'trailing newline' => ["Key-1\n"],
            'inner space' => ['Key 1'],
            'accented letter' => ['kéy-1'],
            'thai letter' => ['คีย์-1'],
        ];
    }

    /** @test */
    public function create_dto_accepts_the_uuid_the_spa_sends(): void
    {
        $dto = CreateBudgetRequestDto::fromArray($this->createPayload(['idempotency_key' => '416bbd14-f1bc-4589-bbf1-43b153d14a67']));

        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function create_dto_constructor_key_over_191_chars_fails(): void
    {
        $dto = new CreateBudgetRequestDto('Test', 2569, null, [new BudgetRequestItemDto('A', '1', '1')], str_repeat('k', 192));

        $this->assertArrayHasKey('idempotency_key', $dto->validate());
    }

    /** @return array<string,mixed> */
    private function createPayload(array $extra = []): array
    {
        return array_merge([
            'request_title' => 'Test',
            'fiscal_year' => 2569,
            'items' => [['item_name' => 'Item A', 'quantity' => '2', 'unit_price' => '100']],
        ], $extra);
    }

    // --- UpdateBudgetRequestDto ---

    /** @test */
    public function update_dto_with_changes_and_no_revision_fails_on_revision(): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['request_title' => 'New']);

        $this->assertNull($dto->revision);
        $this->assertArrayHasKey('revision', $dto->validate());
    }

    /**
     * @test
     * @dataProvider validRevisions
     */
    public function update_dto_parses_int_and_digit_string_revisions(mixed $raw, int $expected): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['request_title' => 'New', 'revision' => $raw]);

        $this->assertSame($expected, $dto->revision);
        $this->assertEmpty($dto->validate());
    }

    /** @return array<string,array{mixed,int}> */
    public static function validRevisions(): array
    {
        return [
            'int' => [3, 3],
            'digit string' => ['3', 3],
            'zero' => [0, 0],
            'zero string' => ['0', 0],
        ];
    }

    /**
     * @test
     * @dataProvider malformedRevisions
     */
    public function update_dto_treats_a_malformed_revision_as_missing(mixed $raw): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['request_title' => 'New', 'revision' => $raw]);

        $this->assertArrayHasKey('revision', $dto->validate(), 'a malformed revision must surface as a 422 on revision');
    }

    /** @return array<string,array{mixed}> */
    public static function malformedRevisions(): array
    {
        return [
            'negative int' => [-2],
            'negative string' => ['-2'],
            'text' => ['abc'],
            'float string' => ['1.5'],
            'float' => [1.5],
            'boolean' => [true],
            'array' => [[1]],
            'null' => [null],
        ];
    }

    /** @test */
    public function update_dto_items_only_change_also_needs_a_revision(): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['items' => [['item_name' => 'A', 'quantity' => '1', 'unit_price' => '1']]]);

        $this->assertArrayHasKey('revision', $dto->validate());
    }

    /** @test */
    public function update_dto_with_changes_and_a_revision_is_valid(): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['request_title' => 'New', 'org_id' => 4, 'revision' => 7]);

        $this->assertSame(7, $dto->revision);
        $this->assertEmpty($dto->validate());
    }

    /** @test */
    public function update_dto_empty_payload_still_needs_a_revision(): void
    {
        $dto = UpdateBudgetRequestDto::fromArray([]);

        $this->assertArrayHasKey('revision', $dto->validate(), 'a no-op PUT must still prove it holds the current revision');
    }

    /** @test */
    public function update_dto_revision_alone_is_valid(): void
    {
        $dto = UpdateBudgetRequestDto::fromArray(['revision' => 2]);

        $this->assertEmpty($dto->validate());
    }
}
