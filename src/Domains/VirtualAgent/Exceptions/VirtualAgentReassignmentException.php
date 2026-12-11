<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * Virtual agents cannot be moved to another owner: a slug would clash, a
 * sub-agent link would cross owners, or an agent would shadow an unowned
 * sub-agent (AC 11, AC 21). Nothing was changed.
 */
final class VirtualAgentReassignmentException extends CortexException
{
    /**
     * @param  list<string>  $ids
     */
    public static function agentsMissing(array $ids): self
    {
        return new self('Cannot reassign virtual agents: no agent has the id ['.implode('], [', $ids).'].');
    }

    /**
     * @param  array<int, string>  $slugs
     */
    public static function slugClash(array $slugs, string $ownerKey): self
    {
        return new self('Cannot reassign virtual agents: the slug ['.implode('], [', $slugs)."] would be taken twice under owner [{$ownerKey}].");
    }

    /**
     * @param  array<int, string>  $slugs  the agents that stay behind
     */
    public static function usedByAgentsLeftBehind(array $slugs): self
    {
        return new self('Cannot reassign virtual agents: ['.implode('], [', $slugs).'] use a moved agent as a sub-agent and would reach another owner\'s agent.');
    }

    /**
     * @param  array<int, string>  $slugs  the owned agents that stay behind
     */
    public static function usesAgentsLeftBehind(array $slugs): self
    {
        return new self('Cannot reassign virtual agents: a moved agent uses ['.implode('], [', $slugs).'] as a sub-agent, which belong to another owner.');
    }

    /**
     * @param  array<int, string>  $slugs  the unowned agents that would be shadowed
     */
    public static function shadowing(array $slugs, string $ownerKey): self
    {
        return new self("Cannot reassign virtual agents: an agent of owner [{$ownerKey}] would shadow the unowned sub-agent [".implode('], [', $slugs).'] one of its agents uses.');
    }
}
