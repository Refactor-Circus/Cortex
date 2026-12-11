<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\Support\Concerns\ResolvesOwner;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Http\Requests\Request as KeystoneRequest;

/**
 * Base HTTP request.
 *
 * Validation rules come from the Action the request wraps, and `persist()`
 * calls that same Action. Each request's `authorize()` checks the model it
 * touches against the policies in `cortex.policies`.
 *
 * While `cortex.authorization.enabled` is on (the default), Cortex asks the
 * Gate, as the authenticated user or as a guest: its bundled policies ask
 * the `cortex.*` abilities (`CortexAbilities`) and deny guests, and an
 * application's own policy may decide otherwise. While it is off, every
 * signed-in caller passes every check; guests are still refused.
 *
 * A request that takes an owner validates it with `ownerRules()` and reads
 * it with `owner()` (`ResolvesOwner`).
 */
abstract class Request extends KeystoneRequest
{
    use ResolvesOwner;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * An owner that does not exist answers as a refused caller: 401 for a
     * guest, 403 with the same body for a signed-in user.
     */
    protected function refuseOwner(): never
    {
        $this->failedAuthorization();

        throw new AuthorizationException;
    }

    /**
     * Check an ability against the model's policy from `cortex.policies`, as
     * the authenticated user or as a guest, while authorization is on.
     *
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    protected function allows(string $ability, Model|string $subject, array $arguments = []): bool
    {
        if ($this->passesWithoutChecks()) {
            return true;
        }

        return Gate::forUser($this->user())->allows($ability, [$subject, ...$arguments]);
    }

    /**
     * Check a named Cortex ability (`cortex.settings.view`) with no model to
     * ask a policy of, through Keystone's `Permissions`: the role store, or
     * else the application's Gate. Guests are denied.
     */
    protected function allowsAbility(string $ability): bool
    {
        if ($this->passesWithoutChecks()) {
            return true;
        }

        return app(Permissions::class)->allows($this->user(), $ability);
    }

    /**
     * Whether the caller passes without a check: signed in while Cortex's
     * authorization is off.
     */
    private function passesWithoutChecks(): bool
    {
        return $this->user() !== null && ! $this->authorizer()->enabled();
    }
}
