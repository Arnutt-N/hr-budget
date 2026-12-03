<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccessGrantRepository;
use App\Repositories\UserRepository;

final class UserVisibility
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly AccessGrantRepository $grants = new AccessGrantRepository(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    /** @param array<string,mixed> $actor */
    public function canManage(array $actor, int $targetId, bool $requireExistingGrant = true): bool
    {
        $actorScope = $this->resolver->resolve($actor);
        if ($actorScope['isSuperAdmin']) {
            return true;
        }

        $target = $this->users->findById($targetId);
        if ($target === null || ($target['role'] ?? '') === 'admin') {
            return false;
        }
        if ((int) ($target['id'] ?? 0) === (int) ($actor['id'] ?? 0)) {
            return true;
        }

        $targetGrants = array_values(array_filter(
            $this->grants->findByUser($targetId),
            static fn (array $g): bool => (int) ($g['is_active'] ?? 0) === 1 && (int) ($g['role_is_active'] ?? 0) === 1
        ));
        foreach ($targetGrants as $grant) {
            if ((int) ($grant['role_is_system'] ?? 0) === 1) {
                return false;
            }
        }

        $targetScope = $this->resolver->resolve($target);
        if (array_diff($targetScope['permissions'], $actorScope['permissions']) !== []) {
            return false;
        }

        $manageScope = $this->resolver->resolveForPermission((int) ($actor['id'] ?? 0), 'user.manage');
        if ($manageScope['hasAll']) {
            return true;
        }
        if ($manageScope['orgIds'] === [] || ($requireExistingGrant && $targetGrants === [])) {
            return false;
        }

        foreach ($targetGrants as $grant) {
            if (($grant['scope_type'] ?? '') !== 'organization'
                || !in_array((int) ($grant['scope_ref_id'] ?? 0), $manageScope['orgIds'], true)) {
                return false;
            }
        }
        return true;
    }

    /** @param array<string,mixed> $actor */
    public function resolveManageScope(array $actor): array
    {
        if ($this->resolver->resolve($actor)['isSuperAdmin']) {
            return ['hasAll' => true, 'orgIds' => []];
        }
        return $this->resolver->resolveForPermission((int) ($actor['id'] ?? 0), 'user.manage');
    }
}
