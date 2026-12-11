<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;

/**
 * The virtual server an HTTP or MCP request names by slug, looked up within
 * the owner the request names with `owner_type` and `owner_id` (a lookup key
 * only, never a change), or among unowned servers without one. One way on
 * both surfaces, so they answer alike (NEX-11's rules, D-104):
 *
 * - a malformed pair answers 422 (MCP: the validation error), and a missing
 *   owner as a refused caller (403, MCP `Unauthorized.`), from `owner()`;
 * - an owner the caller may not list the servers of answers 403 too, never
 *   404, so neither owner ids nor slugs can be probed through it;
 * - an owner the caller may reach without a server of that slug, or no pair
 *   and no unowned server of that slug, answers 404 (MCP `Not found.`).
 *
 * The server found is then checked with `allowsOnServer()`: the ability for
 * an unowned server, its owner-aware twin (`viewOwned`, `updateOwned`, ...)
 * for an owned one.
 */
trait ResolvesOwnedVirtualServer
{
    private ?VirtualServerModel $resolvedServer = null;

    /**
     * The slug the request names the server by.
     */
    abstract protected function serverSlug(): mixed;

    /**
     * The owner the request names, or null for none (`ResolvesOwner`).
     */
    abstract protected function owner(): ?Model;

    /**
     * Refuse the caller exactly as an unauthorized one is refused.
     */
    abstract protected function refuseOwner(): never;

    /**
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    abstract protected function allows(string $ability, Model|string $subject, array $arguments = []): bool;

    protected function server(): VirtualServerModel
    {
        return $this->resolvedServer ??= $this->findServer($this->serverSlug());
    }

    /**
     * Check a server ability: `$ability` for an unowned server,
     * `{$ability}Owned` for an owned one.
     */
    protected function allowsOnServer(string $ability): bool
    {
        $server = $this->server();

        return $this->allows($server->owner_type === null ? $ability : $ability.'Owned', $server);
    }

    private function findServer(mixed $slug): VirtualServerModel
    {
        $owner = $this->owner();

        $server = is_string($slug) && $slug !== ''
            ? VirtualServerModel::query()->ownedBy($owner)->where('slug', $slug)->first()
            : null;

        if ($server instanceof VirtualServerModel) {
            return $server;
        }

        // Only a caller who may list the owner's servers learns that it has
        // none of that slug.
        if ($owner !== null && ! $this->allows('viewAnyOwned', VirtualServerModel::class, [$owner])) {
            $this->refuseOwner();
        }

        throw (new ModelNotFoundException)->setModel(VirtualServerModel::class, is_string($slug) ? [$slug] : []);
    }
}
