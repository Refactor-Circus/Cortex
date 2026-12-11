<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionsListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionsListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Keystone\Actions\Action;

final class ListVirtualServerVersionsAction extends Action
{
    /**
     * A page of the server's versions, newest first.
     *
     * @return LengthAwarePaginator<int, VirtualServerVersionModel>
     */
    protected function handle(VirtualServerModel $server, ListVirtualServerVersionsData $filters = new ListVirtualServerVersionsData): LengthAwarePaginator
    {
        VirtualServerVersionsListingActionEvent::dispatch($server, $filters);

        $result = $this->perform($server, $filters);

        VirtualServerVersionsListedActionEvent::dispatch($server, $result);

        return $result;
    }

    /**
     * @return LengthAwarePaginator<int, VirtualServerVersionModel>
     */
    private function perform(VirtualServerModel $server, ListVirtualServerVersionsData $filters): LengthAwarePaginator
    {
        return $server->versions()
            ->orderByDesc('version')
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);
    }
}
