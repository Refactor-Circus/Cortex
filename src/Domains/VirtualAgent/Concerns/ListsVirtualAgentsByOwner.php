<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Concerns;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;

/**
 * The owner scope an HTTP or MCP request lists virtual agents in (the list,
 * search and the runnable agents), one way on both surfaces:
 *
 * - `all_owners=true` lists every owner's agents and the unowned ones, for
 *   callers holding the global `cortex.virtual-agents.view` ability (D-011,
 *   D-015); `owner_type` alone then filters by owner type, and an `owner_id`
 *   is refused with 422 (`ListVirtualAgentsData::ownerScopeRules()`);
 * - an owner pair lists that owner's agents, for callers passing
 *   `viewAnyOwned` on it (`owner()` answers a malformed pair with 422 and a
 *   missing owner as a refused caller first);
 * - neither lists the unowned agents, for callers passing `viewAny`.
 */
trait ListsVirtualAgentsByOwner
{
    /**
     * The owner the request names, or null for none (`ResolvesOwner`).
     */
    abstract protected function owner(): ?Model;

    /**
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    abstract protected function allows(string $ability, Model|string $subject, array $arguments = []): bool;

    abstract protected function allowsAbility(string $ability): bool;

    /**
     * Whether the input asks for every owner's agents.
     */
    protected function listsAllOwners(): bool
    {
        return filter_var($this->all()['all_owners'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;
    }

    /**
     * The owner whose agents to list: none across owners or without a pair.
     */
    protected function listedOwner(): ?Model
    {
        return $this->listsAllOwners() ? null : $this->owner();
    }

    /**
     * Whether the caller may list the virtual agents in the scope the input
     * names.
     */
    protected function allowsListingVirtualAgents(): bool
    {
        if ($this->listsAllOwners()) {
            return $this->allowsAbility('cortex.virtual-agents.view');
        }

        $owner = $this->owner();

        return $owner === null
            ? $this->allows('viewAny', VirtualAgentModel::class)
            : $this->allows('viewAnyOwned', VirtualAgentModel::class, [$owner]);
    }

    /**
     * Whether the input names an owner scope (an owner or every owner), so
     * only the virtual agents of that scope are asked about.
     */
    protected function scopesVirtualAgentsToOwners(): bool
    {
        return $this->listsAllOwners() || $this->owner() !== null;
    }
}
