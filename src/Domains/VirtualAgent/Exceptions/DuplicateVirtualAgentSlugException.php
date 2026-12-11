<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * Rolling back owned virtual agents would restore the unique index on
 * `slug` while two agents (under different owners) share a slug.
 */
final class DuplicateVirtualAgentSlugException extends CortexException
{
    /**
     * @param  list<string>  $slugs
     */
    public static function forSlugs(array $slugs): self
    {
        return new self('Cannot roll back owned virtual agents: duplicate slug ['.implode('], [', $slugs).'] under different owners. Rename or delete all but one agent per slug, then roll back again.');
    }
}
