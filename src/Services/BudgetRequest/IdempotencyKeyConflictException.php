<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class IdempotencyKeyConflictException extends BudgetRequestException
{
    public function __construct()
    {
        parent::__construct(
            409,
            'รหัสป้องกันการส่งซ้ำนี้ถูกใช้กับคำขออื่นที่มีข้อมูลต่างกันแล้ว กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง',
            'idempotency key reused with different content',
        );
    }
}
