<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * The hybrid owner rule every bundled policy of an owned record asks (D-003):
 * without an owner, the named ability globally; with one, the named ability
 * in the owner's scope (a global grant counts in every scope), or the given
 * Gate ability on the owner itself, by the owner's own policy. Guests are
 * refused for an owner.
 *
 * It belongs to no domain: redirect domains ask it with `update`, virtual
 * agents with `view` or `update`, and any policy on Cortex's `Policy` base
 * may ask it too.
 *
 * @phpstan-require-extends KeystonePolicy
 */
trait AllowsForOwner
{
    /**
     * Whether the user may use `$ability` for a record of `$owner`, or of no
     * owner when it is null.
     */
    protected function allowsForOwner(?Authenticatable $user, string $ability, ?Model $owner, string $ownerAbility): bool
    {
        if ($owner === null) {
            return $this->allowsAbility($user, $ability);
        }

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows($ownerAbility, $owner) || $this->allowsAbility($user, $ability, $owner);
    }
}
