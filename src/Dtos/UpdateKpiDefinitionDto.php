<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * PUT /api/v1/kpi/definitions/{id} payload. A PUT replaces the full
 * definition, so the required set is identical to create; only the class
 * name differs at the call site.
 */
final class UpdateKpiDefinitionDto extends CreateKpiDefinitionDto
{
}
