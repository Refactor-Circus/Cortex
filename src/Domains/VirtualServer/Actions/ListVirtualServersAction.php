<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersListingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ListVirtualServersAction extends Action
{
    /**
     * A page of the owner's virtual servers, or of the unowned ones without
     * an owner, or of every owner's and the unowned ones with `allOwners`
     * (optionally of one owner type). Ordered by slug, then by `owner_key`:
     * slugs repeat across owners, so the tiebreaker keeps pages stable.
     *
     * @return LengthAwarePaginator<int, VirtualServerModel>
     */
    protected function handle(ListVirtualServersData $filters = new ListVirtualServersData, ?Model $owner = null): LengthAwarePaginator
    {
        VirtualServersListingActionEvent::dispatch($filters);

        try {
            $result = $this->perform($filters, $owner);
        } catch (Throwable $exception) {
            VirtualServersListingFailedActionEvent::dispatch($exception, $filters);

            throw $exception;
        }

        VirtualServersListedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * @return LengthAwarePaginator<int, VirtualServerModel>
     */
    private function perform(ListVirtualServersData $filters, ?Model $owner): LengthAwarePaginator
    {
        return $this->scoped(VirtualServerModel::query(), $filters, $owner)
            ->with(['publishedVersion', 'virtualAgents'])
            ->orderBy('slug')
            ->orderBy('owner_key')
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);
    }

    /**
     * @param  Builder<VirtualServerModel>  $query
     * @return Builder<VirtualServerModel>
     */
    private function scoped(Builder $query, ListVirtualServersData $filters, ?Model $owner): Builder
    {
        if (! $filters->allOwners) {
            return $query->ownedBy($owner);
        }

        if ($filters->ownerType === null) {
            return $query;
        }

        // Servers store their owner's morph class: a class name given for an
        // aliased model is read as its alias.
        $class = Owners::modelClass($filters->ownerType);

        return $query->where($query->qualifyColumn('owner_type'), $class === null ? $filters->ownerType : (new $class)->getMorphClass());
    }
}
