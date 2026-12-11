<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Actions\Action;

final class ShowVirtualServerAction extends Action
{
    protected function handle(VirtualServerModel $server): VirtualServerModel
    {
        VirtualServerShowingActionEvent::dispatch($server);

        $result = $this->perform($server);

        VirtualServerShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(VirtualServerModel $server): VirtualServerModel
    {
        return $server->load(['publishedVersion', 'virtualAgents']);
    }
}
