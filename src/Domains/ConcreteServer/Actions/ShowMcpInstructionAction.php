<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Actions;

use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionShowingActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionShownActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ShowMcpInstructionAction extends Action
{
    protected function handle(string $server): McpInstructionModel
    {
        McpInstructionShowingActionEvent::dispatch($server);

        try {
            $result = $this->perform($server);
        } catch (Throwable $exception) {
            McpInstructionShowingFailedActionEvent::dispatch($exception, $server);

            throw $exception;
        }

        McpInstructionShownActionEvent::dispatch($result);

        return $result;
    }

    private function perform(string $server): McpInstructionModel
    {
        return McpInstructionModel::query()
            ->where('server', $server)
            ->with('publishedVersion')
            ->firstOrFail();
    }
}
