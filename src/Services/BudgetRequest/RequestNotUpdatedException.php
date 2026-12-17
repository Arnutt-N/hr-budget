<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

/** The request is missing, out of the caller's reach, no longer editable, or its write failed. */
final class RequestNotUpdatedException extends BudgetRequestException
{
    public function __construct(?\Throwable $cause = null)
    {
        parent::__construct(422, 'ไม่สามารถแก้ไขคำขอได้ อาจเป็นเพราะสถานะไม่อนุญาต', 'budget request not updated', $cause);
    }
}
