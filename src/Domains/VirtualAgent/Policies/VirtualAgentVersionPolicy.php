<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Prompt versions belong to their virtual agent, so each check defers to it
 * through the Gate: reading a version needs `view` on the agent, adding one
 * needs `update` and publishing one `update` too. For an owned agent the
 * Gate is asked the owner-aware abilities instead (`viewOwned`,
 * `updateOwned`, `publishOwned`, D-020), so a host agent policy without them
 * refuses the versions of every owned agent. Versions are immutable, so
 * nothing changes or deletes one.
 */
class VirtualAgentVersionPolicy extends Policy
{
    public function viewAny(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsOnAgent($user, $agent, 'view', 'viewOwned');
    }

    public function view(?Authenticatable $user, VirtualAgentVersionModel $version): bool
    {
        return $this->allowsOnAgent($user, $version->virtualAgent, 'view', 'viewOwned');
    }

    public function create(?Authenticatable $user, VirtualAgentModel $agent): bool
    {
        return $this->allowsOnAgent($user, $agent, 'update', 'updateOwned');
    }

    public function publish(?Authenticatable $user, VirtualAgentVersionModel $version): bool
    {
        return $this->allowsOnAgent($user, $version->virtualAgent, 'update', 'publishOwned');
    }

    /**
     * Ask the Gate about the agent: `$ability` without an owner,
     * `$ownedAbility` with one.
     */
    private function allowsOnAgent(?Authenticatable $user, VirtualAgentModel $agent, string $ability, string $ownedAbility): bool
    {
        return $this->allowsOn($user, $agent->owner_type === null ? $ability : $ownedAbility, $agent);
    }
}
