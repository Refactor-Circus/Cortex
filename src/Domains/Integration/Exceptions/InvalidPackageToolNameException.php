<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Integration\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * A suite package's tool cannot be offered to agents: its name as agents see
 * it, `{key}__{tool}`, breaks the model tool name rules (D-015). The package
 * author renames the tool; Cortex never sanitizes or skips it. Nothing the
 * caller did, so it answers 500.
 */
final class InvalidPackageToolNameException extends CortexException
{
    protected int $status = 500;

    public static function forTool(string $package, string $tool, string $name): self
    {
        return new self(sprintf(
            'Cortex cannot offer the tool [%s] of package [%s] to agents as [%s]: a tool name agents see must be at most 64 characters, only letters, digits, `_` and `-`. Rename the tool, or leave it out with %s.',
            $tool,
            $package,
            $name,
            "{$package}.cortex.tools",
        ));
    }
}
