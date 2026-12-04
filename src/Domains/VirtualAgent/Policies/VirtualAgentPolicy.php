<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for virtual agents.
 *
 * Virtual agents have no owner, so each ability asks the matching
 * `cortex.virtual-agents.*` ability globally (`CortexAbilities`), from the
 * role store or else the application's Gate; guests are denied. Point
 * `cortex.policies` at your own class to decide differently.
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
}
