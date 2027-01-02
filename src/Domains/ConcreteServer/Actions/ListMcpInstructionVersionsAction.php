<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Actions;

use Illuminate\Database\Eloquent\Collection;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionVersionsListedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionVersionsListingActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionVersionsListingFailedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionVersionModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ListMcpInstructionVersionsAction extends Action
{
    /**
     * @return Collection<int, McpInstructionVersionModel>
     */
    protected function handle(McpInstructionModel $instruction): Collection
    {
        McpInstructionVersionsListingActionEvent::dispatch($instruction);

        try {
            $result = $this->perform($instruction);
        } catch (Throwable $exception) {
            McpInstructionVersionsListingFailedActionEvent::dispatch($exception, $instruction);

            throw $exception;
        }

        McpInstructionVersionsListedActionEvent::dispatch($instruction, $result);

        return $result;
    }

    /**
     * @return Collection<int, McpInstructionVersionModel>
     */
    private function perform(McpInstructionModel $instruction): Collection
    {
        return $instruction->versions()->orderByDesc('version')->get();
    }
}
