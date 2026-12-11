<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for virtual servers.
 *
 * Servers without an owner are asked `viewAny`, `create`, `view`, `update`,
 * `delete` and `connect` (publishing a version asks `update`): each asks the
 * matching `cortex.virtual-servers.*` ability globally (`CortexAbilities`),
 * from the role store or else the application's Gate; guests are denied.
 * Asked about an owned server, they still answer by the global ability
 * alone, so a caller that forgets the owner fails closed.
 *
 * An owned server is asked through the owner-aware abilities instead, with
 * the hybrid owner rule (`allowsForOwner()`, NEX-11 D-003):
 *
 * - `viewAnyOwned($user, $owner)`, `viewOwned` and `connectOwned`: the
 *   `.view` / `.connect` ability in the owner's scope, or `view` on the
 *   owner by the owner's own policy;
 * - `createOwned($user, $owner)`, `updateOwned` and `deleteOwned`: the
 *   `.create` / `.update` / `.delete` ability in the owner's scope, or
 *   `update` on the owner.
 *
 * A global grant of the ability counts in every owner's scope (NEX-11
 * D-015). Guests are refused, and so is everyone for a server whose owner
 * row is gone or whose `owner_type` no longer names a model. Asked about a
 * server without an owner, the per-server owner-aware abilities answer as
 * their unowned counterparts.
 *
 * Point `cortex.policies` at your own class to decide differently. The Gate
 * refuses an ability your class does not have, so a policy without the
 * owner-aware abilities refuses every owned server (D-102).
 */
class VirtualServerPolicy extends Policy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.view');
    }

    public function create(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.create');
    }

    public function view(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.view');
    }

    public function update(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.update');
    }

    public function delete(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.delete');
    }

    /**
     * Connecting to the server as an MCP client: listing its tools and
     * calling them. Each exposed tool and agent still checks its own rule.
     */
    public function connect(?Authenticatable $user, VirtualServerModel $server): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-servers.connect');
    }

    /**
     * Listing the servers of one owner.
     */
    public function viewAnyOwned(?Authenticatable $user, Model $owner): bool
    {
        return $this->allowsForOwner($user, 'cortex.virtual-servers.view', $owner, 'view');
    }

    /**
     * Creating a server for one owner.
     */
    public function createOwned(?Authenticatable $user, Model $owner): bool
    {
        return $this->allowsForOwner($user, 'cortex.virtual-servers.create', $owner, 'update');
    }

    public function viewOwned(?Authenticatable $user, VirtualServerModel $server): bool
    {
        if ($server->owner_type === null) {
            return $this->view($user, $server);
        }

        return $this->allowsForServerOwner($user, 'cortex.virtual-servers.view', $server, 'view');
    }

    public function updateOwned(?Authenticatable $user, VirtualServerModel $server): bool
    {
        if ($server->owner_type === null) {
            return $this->update($user, $server);
        }

        return $this->allowsForServerOwner($user, 'cortex.virtual-servers.update', $server, 'update');
    }

    public function deleteOwned(?Authenticatable $user, VirtualServerModel $server): bool
    {
        if ($server->owner_type === null) {
            return $this->delete($user, $server);
        }

        return $this->allowsForServerOwner($user, 'cortex.virtual-servers.delete', $server, 'update');
    }

    public function connectOwned(?Authenticatable $user, VirtualServerModel $server): bool
    {
        if ($server->owner_type === null) {
            return $this->connect($user, $server);
        }

        return $this->allowsForServerOwner($user, 'cortex.virtual-servers.connect', $server, 'view');
    }

    /**
     * The hybrid owner rule for an owned server, refused for everyone when
     * its owner type no longer names a model or its owner row is gone.
     */
    private function allowsForServerOwner(?Authenticatable $user, string $ability, VirtualServerModel $server, string $ownerAbility): bool
    {
        if ($server->owner_type === null || Owners::modelClass($server->owner_type) === null) {
            return false;
        }

        $owner = $server->owner;

        return $owner !== null && $this->allowsForOwner($user, $ability, $owner, $ownerAbility);
    }
}
