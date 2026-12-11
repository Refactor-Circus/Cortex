<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;

/**
 * A host's own virtual server policy that knows nothing of owners: it lets
 * every signed-in user do anything, and has none of the owner-aware
 * abilities (`viewAnyOwned`, `createOwned`, `viewOwned`, `updateOwned`,
 * `deleteOwned`, `connectOwned`). It extends nothing, as a host's policy
 * need not.
 */
final class OwnerUnawareVirtualServerPolicy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $user !== null;
    }

    public function create(?Authenticatable $user): bool
    {
        return $user !== null;
    }

    public function view(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $user !== null;
    }

    public function update(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $user !== null;
    }

    public function delete(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $user !== null;
    }

    public function connect(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $user !== null;
    }
}
