<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Integration\Exceptions;

use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * `Cortex::packages()->for()` was asked about a package Cortex never pulled:
 * one not in Keystone's package registry.
 */
final class PackageNotFoundException extends CortexException
{
    protected int $status = 404;

    public static function forKey(string $key): self
    {
        return new self("Package [{$key}] is not registered with Cortex.");
    }
}
