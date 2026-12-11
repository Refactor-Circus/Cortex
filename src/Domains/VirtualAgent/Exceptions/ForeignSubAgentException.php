<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions;

use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * A run reached a sub-agent link to another owner's agent, or from an
 * unowned agent to an owned one, written around the actions' sub-agent rules.
 */
final class ForeignSubAgentException extends CortexException
{
    public static function forAgents(VirtualAgentModel $agent, VirtualAgentModel $subAgent): self
    {
        return new self("Virtual agent [{$agent->slug}] may not run [{$subAgent->slug}] as a sub-agent: it belongs to another owner.");
    }
}
