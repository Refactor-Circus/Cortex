<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ReassignVirtualAgentsAction: the ids of the virtual agents to
 * move to the owner the action is given.
 */
final readonly class ReassignVirtualAgentsData extends Data
{
    /**
     * @param  list<string>  $agentIds
     */
    public function __construct(
        public array $agentIds,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'agent_ids' => ['required', 'array', 'min:1'],
            'agent_ids.*' => ['string', 'distinct'],
        ];
    }
}
