<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowVirtualAgentAction extends Action
{
    protected function handle(VirtualAgentModel $agent): VirtualAgentModel
    {
        VirtualAgentShowingActionEvent::dispatch($agent);

        try {
            $result = $this->perform($agent);
        } catch (Throwable $exception) {
            VirtualAgentShowingFailedActionEvent::dispatch($exception, $agent);

            throw $exception;
        }

        VirtualAgentShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(VirtualAgentModel $agent): VirtualAgentModel
    {
        return $agent->load(['publishedVersion', 'subAgents']);
    }
}
