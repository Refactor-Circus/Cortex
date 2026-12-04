<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for concrete agent overrides.
 *
 * Overrides have no owner, so each ability asks the matching
 * `cortex.concrete-agents.*` ability globally (`CortexAbilities`), from the
 * role store or else the application's Gate; guests are denied. Creating an
 * override is editing the concrete agent, so `create` asks
 * `cortex.concrete-agents.update`. Point `cortex.policies` at your own class
 * to decide differently.
 */
class ConcreteAgentOverridePolicy extends Policy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.view');
    }

    public function create(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.update');
    }

    public function view(?Authenticatable $user, ConcreteAgentOverrideModel $override): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.view');
    }

    public function update(?Authenticatable $user, ConcreteAgentOverrideModel $override): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.update');
    }

    public function delete(?Authenticatable $user, ConcreteAgentOverrideModel $override): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.delete');
    }

    /**
     * Running a concrete agent calls its provider and tools. Checked against
     * the agent's override, or an unsaved one when it has none.
     */
    public function run(?Authenticatable $user, ConcreteAgentOverrideModel $override): bool
    {
        return $this->allowsAbility($user, 'cortex.concrete-agents.run');
    }
}
