<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Support\Policies\Policy;

/**
 * Answers `$user->can(...)` for MCP server instruction overrides.
 *
 * Overrides have no owner, so each ability asks the matching `cortex.servers.*`
 * ability globally (`CortexAbilities`), from the role store or else the
 * application's Gate; guests are denied. Creating an override is editing
 * the server's instructions, so `create` asks `cortex.servers.update`.
 * Point `cortex.policies` at your own class to decide differently.
 */
class McpInstructionPolicy extends Policy
{
    public function viewAny(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.view');
    }

    public function create(?Authenticatable $user): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.update');
    }

    public function view(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.view');
    }

    public function update(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.update');
    }

    public function delete(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.delete');
    }

    /**
     * Overriding or clearing the server's tool list (PUT and DELETE
     * `cortex/servers/{server}/tools`, the `update-server-tools` and
     * `clear-server-tools` MCP tools). Checked on the server's override, or
     * an unsaved one naming the server when it has none.
     *
     * It asks `cortex.servers.manage-tools`, which the default `admin`
     * role is not given. This is the trust boundary for tools: no per-tool
     * ability is checked, so whoever holds it can put any registered Cortex
     * tool (`Laravel\Ai` tools included) on the server, in front of every
     * MCP client of that server. Grant it only to users you trust. Outside
     * the `local` environment Cortex logs a warning at boot while a policy
     * allows guests. A host policy without this method denies it (the
     * Gate's default).
     */
    public function updateTools(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        return $this->allowsAbility($user, 'cortex.servers.manage-tools');
    }
}
