<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

/** The ceiling lock was asked for inside a transaction, where it could not be the first statement. */
final class NestedCeilingLockException extends \LogicException
{
    public function __construct()
    {
        parent::__construct('the budget ceiling lock must open its own transaction');
    }
}
