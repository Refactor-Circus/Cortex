<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Mcp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Mcp\Requests\Request as KeystoneRequest;

/**
 * Base MCP request: mirrors the HTTP FormRequest `persist()` pattern so
 * tools stay thin and both surfaces resolve the same Actions.
 *
 * Unlike the shared runtime's `authorization` switch, Cortex always asks the
 * Gate, as the authenticated user or as a guest: its bundled policies ask
 * the `cortex.*` abilities (`CortexAbilities`) and deny guests, and an
 * application's own policy may decide otherwise.
 */
abstract class Request extends KeystoneRequest
{
    /**
     * Authorize the tool call. Requests that touch a model override this to
     * check it against the policies in `cortex.policies`.
     */
    protected function authorize(): bool
    {
        return true;
    }

    /**
     * Check an ability against the model's policy from `cortex.policies`, as
     * the authenticated user or as a guest.
     *
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    protected function allows(string $ability, Model|string $subject, array $arguments = []): bool
    {
        return Gate::forUser($this->user())->allows($ability, [$subject, ...$arguments]);
    }

    /**
     * Check a named Cortex ability (`cortex.settings.view`) with no model to
     * ask a policy of, through Keystone's `Permissions`: the role store, or
     * else the application's Gate. Guests are denied.
     */
    protected function allowsAbility(string $ability): bool
    {
        return app(Permissions::class)->allows($this->user(), $ability);
    }
}
