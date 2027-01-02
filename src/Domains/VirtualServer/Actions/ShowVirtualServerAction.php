<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowVirtualServerAction extends Action
{
    protected function handle(VirtualServerModel $server): VirtualServerModel
    {
        VirtualServerShowingActionEvent::dispatch($server);

        try {
            $result = $this->perform($server);
        } catch (Throwable $exception) {
            VirtualServerShowingFailedActionEvent::dispatch($exception, $server);

            throw $exception;
        }

        VirtualServerShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(VirtualServerModel $server): VirtualServerModel
    {
        return $server->load(['publishedVersion', 'virtualAgents']);
    }
}
