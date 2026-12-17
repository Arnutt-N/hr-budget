<?php

declare(strict_types=1);

namespace App\Services\BudgetRequest;

/** A refused create or update, carrying the HTTP status and Thai message the API answers with. */
abstract class BudgetRequestException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $userMessage,
        string $logMessage,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($logMessage, 0, $previous);
    }
}
