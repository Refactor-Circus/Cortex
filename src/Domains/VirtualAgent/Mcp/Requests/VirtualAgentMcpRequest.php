<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests;

use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ResolvesOwnedVirtualAgent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * A tool call on one virtual agent, named by `slug` and looked up within the
 * owner named by `owner_type` and `owner_id`, or among unowned agents
 * without them (`ResolvesOwnedVirtualAgent`), as over HTTP.
 */
abstract class VirtualAgentMcpRequest extends Request
{
    use ResolvesOwnedVirtualAgent;

    /**
     * The input naming the virtual agent: its slug, and its owner when it
     * has one (a lookup key only).
     *
     * @return array<string, list<mixed>>
     */
    protected function agentRules(): array
    {
        return [
            'slug' => ['required', 'string'],
            ...$this->ownerRules(),
        ];
    }

    /**
     * The input naming the virtual agent and one of its prompt versions.
     *
     * @return array<string, list<mixed>>
     */
    protected function versionRules(): array
    {
        return $this->agentRules() + [
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function agentSlug(): mixed
    {
        return $this->get('slug');
    }

    /**
     * The prompt version named in the input.
     */
    protected function version(): VirtualAgentVersionModel
    {
        /** @var VirtualAgentVersionModel */
        return $this->agent()->versions()->where('version', (int) $this->get('version'))->firstOrFail();
    }
}
