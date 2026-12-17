<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class StaleRevisionException extends BudgetRequestException
{
    public function __construct()
    {
        parent::__construct(
            409,
            'ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว กรุณาโหลดข้อมูลล่าสุดแล้วบันทึกอีกครั้ง',
            'stale budget request revision',
        );
    }
}
