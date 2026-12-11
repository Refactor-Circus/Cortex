<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Keystone\Actions\Action;

final class ShowVirtualServerVersionAction extends Action
{
    protected function handle(VirtualServerModel $server, int $version): VirtualServerVersionModel
    {
        VirtualServerVersionShowingActionEvent::dispatch($server, $version);

        $result = $this->perform($server, $version);

        VirtualServerVersionShownActionEvent::dispatch($server, $result);

        return $result;
    }

    /**
     * One of the server's own versions by number; another server's is not
     * found (404).
     */
    private function perform(VirtualServerModel $server, int $version): VirtualServerVersionModel
    {
        /** @var VirtualServerVersionModel */
        return $server->versions()->where('version', $version)->firstOrFail();
    }
}
