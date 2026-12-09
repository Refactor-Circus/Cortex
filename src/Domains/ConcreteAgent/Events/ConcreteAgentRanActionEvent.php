<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteAgent\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Laravel\Ai\Responses\AgentResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\RunConcreteAgentData;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A concrete agent ran and responded. Keen records it as `concrete_agent.ran`,
 * about no model, with a fixed list of context keys: never the input or the
 * response text.
 */
final class ConcreteAgentRanActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $agent,
        public RunConcreteAgentData $data,
        public AgentResponse $response,
    ) {}

    public function auditSubject(): ?Model
    {
        return null;
    }

    /**
     * The agent's registered name, the run's id (null when the response
     * lacks one) and its token usage: `prompt_tokens` and
     * `completion_tokens`, plus `cache_read_tokens` and `reasoning_tokens`
     * when the provider reports them.
     *
     * @return array<string, mixed>
     */
    public function auditContext(): array
    {
        $usage = $this->response->usage;

        return [
            'agent' => $this->agent,
            'invocation_id' => $this->response->invocationId === '' ? null : $this->response->invocationId,
            'prompt_tokens' => $usage->inputTokens,
            'completion_tokens' => $usage->outputTokens,
            ...($usage->cacheReadInputTokens === null ? [] : ['cache_read_tokens' => $usage->cacheReadInputTokens]),
            ...($usage->reasoningTokens === null ? [] : ['reasoning_tokens' => $usage->reasoningTokens]),
        ];
    }
}
