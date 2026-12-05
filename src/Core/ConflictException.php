<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Thrown when an optimistic-lock write loses a race: the stored revision no
 * longer matches the one the caller seeded its edit from. Callers map this to
 * an HTTP 409 so the UI can keep the draft and offer a reload.
 */
final class ConflictException extends \RuntimeException
{
}
