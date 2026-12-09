<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for tool description overrides.
 *
 * Overrides have no owner, so each ability asks the matching
 * `cortex.tools.*` ability globally (`CortexAbilities`), from the role store
 * or else the application's Gate; guests are denied. Creating an override is
 * editing the tool's description, so `create` asks `cortex.tools.update`.
 * Point `cortex.policies` at your own class to decide differently.
 */
class ToolDescriptionPolicy extends Policy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.tools.view');
    }

    public function create(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.tools.update');
    }

    public function view(?Authenticatable $user, ToolDescriptionModel $description): bool
    {
        return $this->allowsAbility($user, 'cortex.tools.view');
    }

    public function update(?Authenticatable $user, ToolDescriptionModel $description): bool
    {
        return $this->allowsAbility($user, 'cortex.tools.update');
    }

    public function delete(?Authenticatable $user, ToolDescriptionModel $description): bool
    {
        return $this->allowsAbility($user, 'cortex.tools.delete');
    }
}
