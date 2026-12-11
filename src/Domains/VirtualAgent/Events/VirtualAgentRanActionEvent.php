<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Laravel\Ai\Responses\AgentResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A virtual agent ran and responded. Keen records it as `virtual_agent.ran`,
 * about the agent, with a fixed list of context keys: never the input or the
 * response text. The agent's `owner_type` and `owner_id` join them at the top
 * level from Cortex's context hook, as on every entry about a virtual agent
 * (`CortexServiceProvider::registerAuditContext()`), and an owned agent is
 * labelled `{slug} ({owner_type}:{owner_id})`.
 */
final class VirtualAgentRanActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public VirtualAgentModel $agent,
        public RunVirtualAgentData $data,
        public AgentResponse $response,
    ) {}

    public function auditSubject(): Model
    {
        return $this->agent;
    }

    /**
     * The run's ids, provider and model (null when the response lacks one),
     * and its token usage: `prompt_tokens` and `completion_tokens`, plus
     * `cache_read_tokens` and `reasoning_tokens` when the provider reports
     * them.
     *
     * @return array<string, mixed>
     */
    public function auditContext(): array
    {
        $usage = $this->response->usage;

        return [
            'invocation_id' => $this->response->invocationId === '' ? null : $this->response->invocationId,
            'provider' => $this->response->meta->provider,
            'model' => $this->response->meta->model,
            'prompt_tokens' => $usage->inputTokens,
            'completion_tokens' => $usage->outputTokens,
            ...($usage->cacheReadInputTokens === null ? [] : ['cache_read_tokens' => $usage->cacheReadInputTokens]),
            ...($usage->reasoningTokens === null ? [] : ['reasoning_tokens' => $usage->reasoningTokens]),
        ];
    }
}
