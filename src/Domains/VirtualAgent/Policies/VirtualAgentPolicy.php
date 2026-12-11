<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for virtual agents.
 *
 * Agents without an owner keep the v3.0.2 abilities (`viewAny`, `create`,
 * `view`, `update`, `delete`, `run`; publishing a version asks `update`):
 * each asks the matching `cortex.virtual-agents.*` ability globally
 * (`CortexAbilities`), from the role store or else the application's Gate;
 * guests are denied. Asked about an owned agent, they still answer by the
 * global ability alone, so a caller that forgets the owner fails closed.
 *
 * An owned agent is asked through the owner-aware abilities instead (D-014,
 * D-020), with the hybrid owner rule (`allowsForOwner()`, D-003):
 *
 * - `viewAnyOwned($user, $owner)`, `viewOwned` and `runOwned`: the
 *   `.view` / `.run` ability in the owner's scope, or `view` on the owner by
 *   the owner's own policy;
 * - `createOwned($user, $owner)`, `updateOwned`, `deleteOwned` and
 *   `publishOwned`: the `.create` / `.update` / `.delete` ability in the
 *   owner's scope (`.update` for publishing), or `update` on the owner.
 *
 * A global grant of the ability counts in every owner's scope (D-015).
 * Guests are refused, and so is everyone for an agent whose owner row is gone
 * or whose `owner_type` no longer names a model. Asked about an agent without
 * an owner, the per-agent owner-aware abilities answer as their v3.0.2
 * counterparts.
 *
 * Point `cortex.policies` at your own class to decide differently. The Gate
 * refuses an ability your class does not have, so a policy without the
 * owner-aware abilities refuses every owned agent.
 */
class VirtualAgentPolicy extends Policy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.view');
    }

    public function create(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.create');
    }

    public function view(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.view');
    }

    public function update(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.update');
    }

    public function delete(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.delete');
    }

    /**
     * Running an agent calls its provider and tools.
     */
    public function run(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsAbility($user, 'cortex.virtual-agents.run');
    }

    /**
     * Listing the agents of one owner.
     */
    public function viewAnyOwned(?Authenticatable $user, Model $owner): bool
    {
        return $this->allowsForOwner($user, 'cortex.virtual-agents.view', $owner, 'view');
    }

    /**
     * Creating an agent for one owner.
     */
    public function createOwned(?Authenticatable $user, Model $owner): bool
    {
        return $this->allowsForOwner($user, 'cortex.virtual-agents.create', $owner, 'update');
    }

    public function viewOwned(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        if ($agent->owner_type === null) {
            return $this->view($user, $agent);
        }

        return $this->allowsForAgentOwner($user, 'cortex.virtual-agents.view', $agent, 'view');
    }

    public function runOwned(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        if ($agent->owner_type === null) {
            return $this->run($user, $agent);
        }

        return $this->allowsForAgentOwner($user, 'cortex.virtual-agents.run', $agent, 'view');
    }

    public function updateOwned(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        if ($agent->owner_type === null) {
            return $this->update($user, $agent);
        }

        return $this->allowsForAgentOwner($user, 'cortex.virtual-agents.update', $agent, 'update');
    }

    public function deleteOwned(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        if ($agent->owner_type === null) {
            return $this->delete($user, $agent);
        }

        return $this->allowsForAgentOwner($user, 'cortex.virtual-agents.delete', $agent, 'update');
    }

    /**
     * Publishing one of the agent's prompt versions.
     */
    public function publishOwned(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        if ($agent->owner_type === null) {
            return $this->update($user, $agent);
        }

        return $this->allowsForAgentOwner($user, 'cortex.virtual-agents.update', $agent, 'update');
    }

    /**
     * The hybrid owner rule for an owned agent, refused for everyone when
     * its owner type no longer names a model or its owner row is gone.
     */
    private function allowsForAgentOwner(?Authenticatable $user, string $ability, VirtualAgentModel $agent, string $ownerAbility): bool
    {
        if ($agent->owner_type === null || Owners::modelClass($agent->owner_type) === null) {
            return false;
        }

        $owner = $agent->owner;

        return $owner !== null && $this->allowsForOwner($user, $ability, $owner, $ownerAbility);
    }
}
