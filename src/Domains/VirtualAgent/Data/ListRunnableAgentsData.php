<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ListRunnableAgentsAction: which owners' virtual agents to list.
 * `allOwners` and `ownerType` scope them as they scope the agent list
 * (`ListVirtualAgentsData::ownerScopeRules()`); one owner's agents are
 * listed by the owner the action is given instead.
 */
final readonly class ListRunnableAgentsData extends Data
{
    public function __construct(
        public bool $allOwners = false,
        public ?string $ownerType = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return ListVirtualAgentsData::ownerScopeRules();
    }
}
