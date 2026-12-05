<?php

declare(strict_types=1);

namespace App\Services;

final class VaultAccessPolicy
{
    public function __construct(private readonly AccessScopeResolver $resolver = new AccessScopeResolver()) {}

    /** @param array<string,mixed> $user */
    public function allows(array $user, string $permission): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }

        return $this->resolver->resolveForPermission((int) ($user['id'] ?? 0), $permission)['hasAll'];
    }
}
