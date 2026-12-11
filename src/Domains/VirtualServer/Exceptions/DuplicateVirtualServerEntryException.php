<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * A virtual server was given two entries, in two of its lists, that MCP
 * clients would see under the same name. Validated input is refused with a
 * 422 on the later field instead; this guards data the code builds itself.
 */
final class DuplicateVirtualServerEntryException extends CortexException
{
    public static function forName(string $name, string $first, string $second): self
    {
        return new self("Virtual server entries share the MCP name [{$name}]: one in [{$first}], one in [{$second}]. Each entry needs a name of its own.");
    }
}
