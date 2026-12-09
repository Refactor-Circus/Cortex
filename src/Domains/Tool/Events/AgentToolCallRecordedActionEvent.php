<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\Tool\Data\RecordAgentToolCallData;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An agent called a registered tool; Keen records it as
 * `agent_tool_call.recorded`. The entry is about no model, and its context is
 * a fixed list of keys: the call's argument names, never their values.
 */
final class AgentToolCallRecordedActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RecordAgentToolCallData $data,
    ) {}

    public function auditSubject(): ?Model
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditContext(): array
    {
        return [
            'tool' => $this->data->tool,
            'package' => $this->data->package,
            'invocation_id' => $this->data->invocationId,
            'tool_invocation_id' => $this->data->toolInvocationId,
            'agent' => $this->data->agent,
            'failed' => $this->data->failed,
            ...($this->data->failed ? ['error' => $this->data->error] : []),
            'duration_ms' => $this->data->durationMs,
            'argument_keys' => $this->data->argumentKeys,
        ];
    }
}
