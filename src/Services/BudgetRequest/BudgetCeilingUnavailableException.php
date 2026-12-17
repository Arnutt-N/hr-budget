<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class BudgetCeilingUnavailableException extends BudgetRequestException
{
    public function __construct(\Throwable $cause)
    {
        parent::__construct(
            503,
            'ไม่สามารถตรวจสอบวงเงินงบประมาณได้ในขณะนี้ กรุณาลองใหม่อีกครั้งภายหลัง',
            'budget ceiling cannot be read',
            $cause,
        );
    }
}
