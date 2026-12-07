<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Thrown when an optimistic-lock write loses a race.
 */
final class ConflictException extends \RuntimeException
{
}
