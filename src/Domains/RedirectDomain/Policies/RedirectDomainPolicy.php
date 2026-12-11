<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\RedirectDomain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for redirect domains.
 *
 * Each ability asks the matching `cortex.redirect-domains.*` ability
 * (`CortexAbilities`), from the role store or else the application's Gate:
 * globally for a domain without an owner, in the owner's scope for one with
 * an owner (an organization, a user). Guests are denied.
 *
 * A domain with an owner is also that owner's to manage: a signed-in user
 * who may `update` the owner, by the owner's own policy, may list, add or
 * remove its domains without the ability. Everyone is refused for a domain
 * whose owner row no longer exists. The rule is the shared owner helper's
 * (`allowsForOwner()`, asked with `update`). The JSON API and the MCP tools
 * both ask this policy, so the rule holds on each of them.
 *
 * Point `RedirectDomainModel` at your own class in `cortex.policies` to
 * decide differently; this one is then not asked at all.
 */
class RedirectDomainPolicy extends Policy
{
    public function viewAny(?Authenticatable $user, ?Model $owner = null): bool
    {
        return $this->allowsForOwner($user, 'cortex.redirect-domains.view', $owner, 'update');
    }

    public function create(?Authenticatable $user, ?Model $owner = null): bool
    {
        return $this->allowsForOwner($user, 'cortex.redirect-domains.create', $owner, 'update');
    }

    public function delete(?Authenticatable $user, RedirectDomainModel $domain): bool
    {
        if ($domain->owner_type === null) {
            return $this->allowsAbility($user, 'cortex.redirect-domains.delete');
        }

        $owner = $domain->owner;

        return $owner !== null && $this->allowsForOwner($user, 'cortex.redirect-domains.delete', $owner, 'update');
    }
}
