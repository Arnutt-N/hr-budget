<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Thrown when a new budget request would push the committed total of its
 * (fiscal year, organization) over the allocated ceiling. Maps to HTTP 422.
 */
final class BudgetCeilingExceededException extends \RuntimeException
{
}
