<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

final class RequestNotCreatedException extends BudgetRequestException
{
    public function __construct(\Throwable $cause)
    {
        parent::__construct(500, 'ไม่สามารถสร้างคำขอได้', 'budget request not created', $cause);
    }
}
