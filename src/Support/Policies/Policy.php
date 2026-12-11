<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * Shared checks for the bundled policies.
 *
 * Each policy is registered from `cortex.policies`, so an application swaps
 * one by pointing its model at another class there.
 *
 * Most Cortex records have no owner: prompts, agents and overrides are
 * shared configuration. The bundled policies therefore ask the named abilities in
 * `Support\Authorization\CortexAbilities` (`cortex.virtual-agents.view`, ...)
 * globally, through Keystone's `Permissions`: a role store answers them when
 * one is installed, otherwise the application's Gate does, so an ability it
 * never defines is denied. Guests are denied. A version follows its parent
 * through the shared runtime's `allowsOn()`.
 *
 * A record that may belong to an owner (a redirect domain, a virtual agent)
 * asks `allowsForOwner()` (`AllowsForOwner`): the ability globally without
 * an owner, and in the owner's scope or as someone the owner's own policy
 * lets act on it with one.
 *
 * With `cortex.authorization.enabled` off, every signed-in user passes every
 * ability of the bundled policies (and of policies extending them) before
 * any of them is asked; guests are still refused.
 */
abstract class Policy extends KeystonePolicy
{
    use AllowsForOwner;

    /**
     * Let every signed-in user in while Cortex's authorization is off, and
     * leave the decision to the ability otherwise.
     */
    public function before(?Authenticatable $user): ?bool
    {
        if ($user === null || app(PackageRegistry::class)->get('cortex')->authorizes()) {
            return null;
        }

        return true;
    }
}
