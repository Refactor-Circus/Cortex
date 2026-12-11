<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * Virtual servers cannot be moved to another owner: a server is missing, a
 * slug would clash, or a moved server lists an owned virtual agent that
 * would then belong to another owner (AC 7, AC 17). Nothing was changed.
 */
final class VirtualServerReassignmentException extends CortexException
{
    /**
     * @param  list<string>  $ids
     */
    public static function serversMissing(array $ids): self
    {
        return new self('Cannot reassign virtual servers: no server has the id ['.implode('], [', $ids).'].');
    }

    /**
     * @param  array<int, string>  $slugs
     */
    public static function slugClash(array $slugs, string $ownerKey): self
    {
        return new self('Cannot reassign virtual servers: the slug ['.implode('], [', $slugs)."] would be taken twice under owner [{$ownerKey}].");
    }

    /**
     * @param  array<int, string>  $slugs  the owned agents that stay with another owner
     */
    public static function listsAgentsLeftBehind(array $slugs, string $ownerKey): self
    {
        return new self('Cannot reassign virtual servers: a moved server lists the virtual agent ['.implode('], [', $slugs)."], which would not belong to owner [{$ownerKey}] nor be unowned.");
    }
}
