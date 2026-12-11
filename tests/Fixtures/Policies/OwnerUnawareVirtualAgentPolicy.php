<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;

/**
 * A host's own virtual agent policy written for v3.0.2: it lets every
 * signed-in user do anything, knows nothing of owners and so has none of the
 * owner-aware abilities (`viewAnyOwned`, `createOwned`, `viewOwned`, ...).
 * It extends nothing, as a host's policy need not.
 */
final class OwnerUnawareVirtualAgentPolicy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $user !== null;
    }

    public function create(?Authenticatable $user): bool
    {
        return $user !== null;
    }

    public function view(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $user !== null;
    }

    public function update(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $user !== null;
    }

    public function delete(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $user !== null;
    }

    public function run(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $user !== null;
    }
}
