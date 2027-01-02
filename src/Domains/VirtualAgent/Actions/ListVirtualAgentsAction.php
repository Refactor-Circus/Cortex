<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ScopesVirtualAgentsToOwners;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsListingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ListVirtualAgentsAction extends Action
{
    use ScopesVirtualAgentsToOwners;

    /**
     * A page of the owner's virtual agents, or of the unowned ones without
     * an owner, or of every owner's and the unowned ones with `allOwners`.
     * Ordered by slug, then by `owner_key`: slugs repeat across owners, so
     * the tiebreaker keeps pages stable.
     *
     * @return LengthAwarePaginator<int, VirtualAgentModel>
     */
    protected function handle(ListVirtualAgentsData $filters = new ListVirtualAgentsData, ?Model $owner = null): LengthAwarePaginator
    {
        VirtualAgentsListingActionEvent::dispatch($filters);

        try {
            $result = $this->perform($filters, $owner);
        } catch (Throwable $exception) {
            VirtualAgentsListingFailedActionEvent::dispatch($exception, $filters);

            throw $exception;
        }

        VirtualAgentsListedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * @return LengthAwarePaginator<int, VirtualAgentModel>
     */
    private function perform(ListVirtualAgentsData $filters, ?Model $owner): LengthAwarePaginator
    {
        return $this->scopeToOwners(VirtualAgentModel::query(), $owner, $filters->allOwners, $filters->ownerType)
            ->with($filters->summary
                ? ['publishedVersion' => fn (BelongsTo $query): BelongsTo => $query->select(['id', 'version'])]
                : ['publishedVersion', 'subAgents'])
            ->orderBy('slug')
            ->orderBy('owner_key')
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);
    }
}
