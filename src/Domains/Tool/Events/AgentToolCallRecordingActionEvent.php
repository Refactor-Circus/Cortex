<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\Tool\Data\RecordAgentToolCallData;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An agent's call to a registered tool is about to be recorded. It names no
 * model, so the audit log snapshots nothing for it.
 */
final class AgentToolCallRecordingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RecordAgentToolCallData $data,
    ) {}
}
