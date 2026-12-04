<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support\Policies;

use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * Shared checks for the bundled policies.
 *
 * Each policy is registered from `cortex.policies`, so an application swaps
 * one by pointing its model at another class there.
 *
 * Cortex records have no owner: prompts, agents and overrides are shared
 * configuration. The bundled policies therefore ask the named abilities in
 * `Support\Authorization\CortexAbilities` (`cortex.virtual-agents.view`, ...)
 * globally, through Keystone's `Permissions`: a role store answers them when
 * one is installed, otherwise the application's Gate does, so an ability it
 * never defines is denied. Guests are denied. A version follows its parent
 * through the shared runtime's `allowsOn()`.
 */
abstract class Policy extends KeystonePolicy
{
    //
}
