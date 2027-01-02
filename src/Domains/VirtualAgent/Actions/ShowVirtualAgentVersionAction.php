<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowVirtualAgentVersionAction extends Action
{
    protected function handle(VirtualAgentModel $agent, int $version): VirtualAgentVersionModel
    {
        VirtualAgentVersionShowingActionEvent::dispatch($agent, $version);

        try {
            $result = $this->perform($agent, $version);
        } catch (Throwable $exception) {
            VirtualAgentVersionShowingFailedActionEvent::dispatch($exception, $agent, $version);

            throw $exception;
        }

        VirtualAgentVersionShownActionEvent::dispatch($agent, $result);

        return $result;
    }

    private function perform(VirtualAgentModel $agent, int $version): VirtualAgentVersionModel
    {
        /** @var VirtualAgentVersionModel */
        return $agent->versions()->where('version', $version)->firstOrFail();
    }
}
