<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;

/**
 * A host policy that lets anyone, guests included, change every server's
 * tool list: what the guest boot warning is there to catch.
 */
final class GuestUpdateToolsMcpInstructionPolicy
{
    public function updateTools(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        return true;
    }
}
