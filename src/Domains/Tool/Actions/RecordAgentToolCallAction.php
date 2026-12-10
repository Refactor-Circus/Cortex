<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Actions;

use RefactorCircus\Cortex\Domains\Tool\Data\RecordAgentToolCallData;
use RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordingActionEvent;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Record one agent call to a registered tool.
 *
 * Cortex writes nothing itself, so there is no transaction: the finished
 * event is the record, and Keen turns it into an audit entry.
 */
final class RecordAgentToolCallAction extends Action
{
    protected function handle(RecordAgentToolCallData $data): void
    {
        AgentToolCallRecordingActionEvent::dispatch($data);

        AgentToolCallRecordedActionEvent::dispatch($data);
    }
}
