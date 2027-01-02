<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Actions;

use Laravel\Ai\Responses\AgentResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\RunConcreteAgentData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRunningActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRunningFailedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class RunConcreteAgentAction extends Action
{
    public function __construct(private readonly AgentRegistry $registry) {}

    protected function handle(string $agent, RunConcreteAgentData $data): AgentResponse
    {
        ConcreteAgentRunningActionEvent::dispatch($agent, $data);

        try {
            $result = $this->perform($agent, $data);

            // The run is done: an audit write that fails is reported, and the
            // caller still gets the response.
            try {
                ConcreteAgentRanActionEvent::dispatch($agent, $data, $result);
            } catch (Throwable $exception) {
                report($exception);
            }

            return $result;
        } catch (Throwable $exception) {
            ConcreteAgentRunningFailedActionEvent::dispatch($exception, $agent, $data);

            throw $exception;
        }
    }

    private function perform(string $agent, RunConcreteAgentData $data): AgentResponse
    {
        return $this->registry->make($agent)->prompt($data->input);
    }
}
