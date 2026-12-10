<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Update payload for a quarterly spending plan. PUT replaces the row, so the
 * shape and validation are exactly the create DTO's; this subclass exists so
 * the controller names the intent and a future partial-update rule has a home.
 */
final class UpdateQuarterlyPlanDto extends CreateQuarterlyPlanDto
{
}
