<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class BudgetCeilingExceededException extends BudgetRequestException
{
    public function __construct()
    {
        parent::__construct(
            422,
            'ยอดคำขอเกินวงเงินงบประมาณที่ได้รับจัดสรร กรุณาปรับลดจำนวนเงินแล้วลองอีกครั้ง',
            'budget ceiling exceeded',
        );
    }
}
