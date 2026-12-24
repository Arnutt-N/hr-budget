<?php

declare(strict_types=1);

namespace App\Services;

/** A write that would break the organization tree. The message is user-facing Thai. */
final class OrganizationRuleException extends \DomainException
{
}
