<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Thrown when the allocated ceiling cannot be read (database error). The write
 * must not proceed unchecked, so callers fail closed. Maps to HTTP 503.
 */
final class BudgetCeilingUnavailableException extends \RuntimeException
{
}
