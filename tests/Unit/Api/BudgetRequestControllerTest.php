<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;

final class BudgetRequestControllerTest extends TestCase
{
    private const STALE_REVISION_MESSAGE = 'ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว กรุณาโหลดข้อมูลล่าสุดแล้วบันทึกอีกครั้ง';
    private const KEY_REUSED_MESSAGE = 'รหัสป้องกันการส่งซ้ำนี้ถูกใช้กับคำขออื่นที่มีข้อมูลต่างกันแล้ว กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
    private const CEILING_EXCEEDED_MESSAGE = 'ยอดคำขอเกินวงเงินงบประมาณที่ได้รับจัดสรร กรุณาปรับลดจำนวนเงินแล้วลองอีกครั้ง';
    private const CEILING_UNAVAILABLE_MESSAGE = 'ไม่สามารถตรวจสอบวงเงินงบประมาณได้ในขณะนี้ กรุณาลองใหม่อีกครั้งภายหลัง';
    private const CREATE_DENIED_MESSAGE = 'ไม่มีสิทธิ์สร้างคำขอในหน่วยงานนี้';
    private const NOT_CREATED_MESSAGE = 'ไม่สามารถสร้างคำขอได้';
    private const NOT_UPDATED_MESSAGE = 'ไม่สามารถแก้ไขคำขอได้ อาจเป็นเพราะสถานะไม่อนุญาต';

    /**
     * @param array<string,mixed> $scenario
     * @return array{status: ?int, body: ?array<string,mixed>, rows: list<array<string,mixed>>}
     */
    private function probe(array $scenario): array
    {
        $script = dirname(__DIR__, 2) . '/Fixtures/budget_request_controller_probe.php';
        $payload = base64_encode(json_encode($scenario, JSON_THROW_ON_ERROR));

        $process = proc_open([PHP_BINARY, $script, $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process, 'probe process must start');
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $lines = explode("\n", rtrim($stdout));
        $last = (string) end($lines);
        $this->assertStringStartsWith('RESULT=', $last, "probe printed no result.\nstdout: {$stdout}\nstderr: {$stderr}");

        return json_decode(substr($last, strlen('RESULT=')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    private function createBody(string $title = 'Same', array $extra = []): array
    {
        return array_merge([
            'request_title' => $title,
            'fiscal_year' => 2569,
            'items' => [['item_name' => 'Item A', 'quantity' => '1', 'unit_price' => '100']],
        ], $extra);
    }

    /**
     * @param array<string,mixed> $body
     * @param array<string,mixed> $extra
     * @return array{status: ?int, body: ?array<string,mixed>, rows: list<array<string,mixed>>}
     */
    private function post(array $body, array $extra = []): array
    {
        return $this->probe(['action' => 'create', 'body' => json_encode($body)] + $extra);
    }

    /**
     * @param array<string,mixed> $extra
     * @param array<string,mixed> $seed
     * @return array{status: ?int, body: ?array<string,mixed>, rows: list<array<string,mixed>>}
     */
    private function put(string $rawBody, array $extra = [], array $seed = []): array
    {
        return $this->probe([
            'action' => 'update',
            'body' => $rawBody,
            'seed' => ['title' => 'Seeded'] + $seed,
        ] + $extra);
    }

    /** @test */
    public function create_replay_with_same_key_and_content_returns_the_same_request(): void
    {
        $result = $this->post(
            $this->createBody('Same', ['idempotency_key' => 'tab-1']),
            ['seed' => ['title' => 'Same', 'idempotency_key' => 'tab-1']],
        );

        $this->assertSame(201, $result['status']);
        $this->assertSame(1, (int) $result['body']['data']['id'], 'replay must hand back the original request ID');
        $this->assertCount(1, $result['rows'], 'replay must not insert a second request');
    }

    /** @test */
    public function create_reusing_a_key_with_different_content_is_409(): void
    {
        $result = $this->post(
            $this->createBody('Other', ['idempotency_key' => 'tab-1']),
            ['seed' => ['title' => 'Same', 'idempotency_key' => 'tab-1']],
        );

        $this->assertSame(409, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertSame(self::KEY_REUSED_MESSAGE, $result['body']['error']);
        $this->assertCount(1, $result['rows']);
    }

    /** @test */
    public function create_outside_the_callers_reach_is_403_and_writes_nothing(): void
    {
        $result = $this->post($this->createBody('Denied', ['org_id' => 1]), ['role' => 'staff']);

        $this->assertSame(403, $result['status']);
        $this->assertSame(self::CREATE_DENIED_MESSAGE, $result['body']['error']);
        $this->assertCount(0, $result['rows']);
    }

    /** @test */
    public function create_whose_write_fails_is_500_and_writes_nothing(): void
    {
        $result = $this->post($this->createBody(), ['items_unwritable' => true]);

        $this->assertSame(500, $result['status']);
        $this->assertSame(self::NOT_CREATED_MESSAGE, $result['body']['error']);
        $this->assertCount(0, $result['rows'], 'the half-written request must be rolled back');
    }

    /** @test */
    public function create_rejects_an_invalid_idempotency_key_with_422(): void
    {
        $result = $this->post($this->createBody('Same', ['idempotency_key' => 123]));

        $this->assertSame(422, $result['status']);
        $this->assertArrayHasKey('idempotency_key', $result['body']['details']);
        $this->assertCount(0, $result['rows'], 'a rejected key must not create a request');
    }

    /** @return array<string,mixed> */
    private function bigBody(): array
    {
        return $this->createBody('Big', [
            'org_id' => 1,
            'items' => [['item_name' => 'Item A', 'quantity' => '1', 'unit_price' => '40000']],
        ]);
    }

    /** @test */
    public function create_over_the_ceiling_is_422_with_a_thai_message_and_writes_nothing(): void
    {
        $result = $this->post($this->bigBody(), ['ceiling' => '30000.00']);

        $this->assertSame(422, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertSame(self::CEILING_EXCEEDED_MESSAGE, $result['body']['error']);
        $this->assertCount(0, $result['rows'], 'a request over the ceiling must not be stored');
    }

    /** @test */
    public function create_under_the_ceiling_is_201(): void
    {
        $result = $this->post($this->bigBody(), ['ceiling' => '50000.00']);

        $this->assertSame(201, $result['status']);
        $this->assertCount(1, $result['rows']);
    }

    /** @test */
    public function create_with_an_unreadable_ceiling_is_503_with_a_thai_message_and_writes_nothing(): void
    {
        $result = $this->post($this->bigBody(), ['ceiling_unreadable' => true]);

        $this->assertSame(503, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertSame(self::CEILING_UNAVAILABLE_MESSAGE, $result['body']['error']);
        $this->assertCount(0, $result['rows'], 'the write must not go through unchecked');
    }

    private function raiseTo(string $unitPrice): string
    {
        return '{"revision":1,"items":[{"item_name":"Item A","quantity":"1","unit_price":"' . $unitPrice . '"}]}';
    }

    /** @test */
    public function update_over_the_ceiling_is_422_with_a_thai_message_and_changes_nothing(): void
    {
        $result = $this->put($this->raiseTo('200'), ['ceiling' => '150.00'], ['org_id' => 1]);

        $this->assertSame(422, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertSame(self::CEILING_EXCEEDED_MESSAGE, $result['body']['error']);
        $this->assertSame(1, (int) $result['rows'][0]['revision'], 'the refused edit must not bump the revision');
        $this->assertSame('100.00', $result['rows'][0]['total_amount']);
    }

    /** @test */
    public function update_up_to_the_ceiling_is_200(): void
    {
        $result = $this->put($this->raiseTo('150'), ['ceiling' => '150.00'], ['org_id' => 1]);

        $this->assertSame(200, $result['status']);
        $this->assertSame('150.00', $result['rows'][0]['total_amount']);
        $this->assertSame(2, (int) $result['rows'][0]['revision']);
    }

    /** @test */
    public function update_with_an_unreadable_ceiling_is_503_with_a_thai_message_and_changes_nothing(): void
    {
        $result = $this->put($this->raiseTo('200'), ['ceiling_unreadable' => true], ['org_id' => 1]);

        $this->assertSame(503, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertSame(self::CEILING_UNAVAILABLE_MESSAGE, $result['body']['error']);
        $this->assertSame(1, (int) $result['rows'][0]['revision']);
        $this->assertSame('100.00', $result['rows'][0]['total_amount']);
    }

    /** @test */
    public function update_with_a_stale_revision_is_409_and_leaves_the_request_intact(): void
    {
        $result = $this->put('{"request_title":"Stale tab","revision":5}');

        $this->assertSame(409, $result['status']);
        $this->assertSame(self::STALE_REVISION_MESSAGE, $result['body']['error']);
        $this->assertSame('Seeded', $result['rows'][0]['request_title']);
        $this->assertSame(1, (int) $result['rows'][0]['revision']);
    }

    /** @test */
    public function update_with_nothing_to_change_and_a_stale_revision_is_409(): void
    {
        $result = $this->put('{"revision":5}');

        $this->assertSame(409, $result['status']);
        $this->assertSame(self::STALE_REVISION_MESSAGE, $result['body']['error']);
        $this->assertSame(1, (int) $result['rows'][0]['revision']);
    }

    /** @test */
    public function update_of_a_missing_request_is_422(): void
    {
        $result = $this->put('{"request_title":"Ghost","revision":1}', ['id' => '99']);

        $this->assertSame(422, $result['status']);
        $this->assertSame(self::NOT_UPDATED_MESSAGE, $result['body']['error']);
        $this->assertSame('Seeded', $result['rows'][0]['request_title']);
    }

    /** @test */
    public function update_whose_write_fails_is_422_and_changes_nothing(): void
    {
        $result = $this->put($this->raiseTo('200'), ['items_unwritable' => true]);

        $this->assertSame(422, $result['status']);
        $this->assertSame(self::NOT_UPDATED_MESSAGE, $result['body']['error']);
        $this->assertSame(1, (int) $result['rows'][0]['revision']);
        $this->assertSame('100.00', $result['rows'][0]['total_amount']);
    }

    /** @test */
    public function update_with_an_empty_body_is_422_on_revision(): void
    {
        $result = $this->put('{}');

        $this->assertSame(422, $result['status']);
        $this->assertArrayHasKey('revision', $result['body']['details']);
    }

    /** @test */
    public function update_that_changes_a_field_without_a_revision_is_422_on_revision(): void
    {
        $result = $this->put('{"request_title":"No revision"}');

        $this->assertSame(422, $result['status']);
        $this->assertArrayHasKey('revision', $result['body']['details']);
        $this->assertSame('Seeded', $result['rows'][0]['request_title']);
    }

    /** @test */
    public function update_with_the_matching_revision_bumps_it_exactly_once(): void
    {
        $result = $this->put('{"request_title":"Saved","revision":"1"}');

        $this->assertSame(200, $result['status']);
        $this->assertSame('Saved', $result['rows'][0]['request_title']);
        $this->assertSame(2, (int) $result['rows'][0]['revision'], 'revision moves from 1 to 2, once');
        $this->assertSame(2, (int) $result['body']['data']['revision'], 'the response carries the new revision');
    }
}
