<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Laravel\Ai\Responses\AgentResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRunningActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRunningFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class RunVirtualAgentAction extends Action
{
    public function __construct(private readonly AgentFactory $factory) {}

    protected function handle(VirtualAgentModel $agent, RunVirtualAgentData $data): AgentResponse
    {
        VirtualAgentRunningActionEvent::dispatch($agent, $data);

        try {
            $result = $this->perform($agent, $data);

            // The run is done: an audit write that fails is reported, and the
            // caller still gets the response.
            try {
                VirtualAgentRanActionEvent::dispatch($agent, $data, $result);
            } catch (Throwable $exception) {
                report($exception);
            }

            return $result;
        } catch (Throwable $exception) {
            VirtualAgentRunningFailedActionEvent::dispatch($exception, $agent, $data);

            throw $exception;
        }
    }

    private function perform(VirtualAgentModel $agent, RunVirtualAgentData $data): AgentResponse
    {
        return $this->factory->make($agent)->prompt($data->input);
    }
}
