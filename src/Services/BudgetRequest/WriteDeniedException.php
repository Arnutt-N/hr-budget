<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class WriteDeniedException extends BudgetRequestException
{
    public function __construct()
    {
        parent::__construct(403, 'ไม่มีสิทธิ์สร้างคำขอในหน่วยงานนี้', 'no write reach on the organization');
    }
}
