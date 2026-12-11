<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;

/**
 * The owner scope of a list of virtual agents (the list, search, the
 * runnable agents): one owner's agents, the unowned ones without an owner,
 * or every owner's and the unowned ones together (`all_owners`, D-011),
 * optionally of one owner type alone.
 */
trait ScopesVirtualAgentsToOwners
{
    /**
     * @param  Builder<VirtualAgentModel>  $query
     * @return Builder<VirtualAgentModel>
     */
    private function scopeToOwners(Builder $query, ?Model $owner, bool $allOwners, ?string $ownerType): Builder
    {
        if (! $allOwners) {
            return $query->ownedBy($owner);
        }

        if ($ownerType === null) {
            return $query;
        }

        // Agents store their owner's morph class: a class name given for an
        // aliased model is read as its alias.
        $class = Owners::modelClass($ownerType);

        return $query->where($query->qualifyColumn('owner_type'), $class === null ? $ownerType : (new $class)->getMorphClass());
    }

    /**
     * The owner pair of a listed agent, for an owned one only.
     *
     * @return array{owner_type?: string, owner_id?: string}
     */
    private function ownerReference(VirtualAgentModel $agent): array
    {
        if ($agent->owner_type === null || $agent->owner_id === null) {
            return [];
        }

        return ['owner_type' => $agent->owner_type, 'owner_id' => $agent->owner_id];
    }
}
