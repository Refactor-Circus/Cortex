<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Instruction versions belong to their virtual server, so each check defers
 * to it through the Gate: reading a version needs `view` on the server,
 * adding or publishing one needs `update`. For an owned server the Gate is
 * asked the owner-aware abilities instead (`viewOwned`, `updateOwned`), so a
 * host server policy without them refuses the versions of every owned
 * server. Versions are immutable, so nothing changes or deletes one.
 */
class VirtualServerVersionPolicy extends Policy
{
    public function viewAny(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsOnServer($user, $server, 'view', 'viewOwned');
    }

    public function view(?Authenticatable $user, VirtualServerVersionModel $version): bool
    {
        return $this->allowsOnServer($user, $version->virtualServer, 'view', 'viewOwned');
    }

    public function create(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsOnServer($user, $server, 'update', 'updateOwned');
    }

    public function publish(?Authenticatable $user, VirtualServerVersionModel $version): bool
    {
        return $this->allowsOnServer($user, $version->virtualServer, 'update', 'updateOwned');
    }

    /**
     * Ask the Gate about the server: `$ability` without an owner,
     * `$ownedAbility` with one.
     */
    private function allowsOnServer(?Authenticatable $user, ?VirtualServerModel $server, string $ability, string $ownedAbility): bool
    {
        if ($server === null) {
            return false;
        }

        return $this->allowsOn($user, $server->owner_type === null ? $ability : $ownedAbility, $server);
    }
}
