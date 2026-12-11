<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Support\Owners;

/**
 * A virtual agent was saved with an owner its `owner_key` cannot stand for:
 * only one of `owner_type` and `owner_id`, or a type containing the key's
 * separator.
 */
final class InvalidVirtualAgentOwnerException extends CortexException
{
    public static function halfPair(string $slug): self
    {
        return new self("Virtual agent [{$slug}] needs both owner_type and owner_id, or neither.");
    }

    public static function separatorInType(string $slug, string $type): self
    {
        return new self("Virtual agent [{$slug}] has owner_type [{$type}], which may not contain \"".Owners::SEPARATOR.'".');
    }
}
