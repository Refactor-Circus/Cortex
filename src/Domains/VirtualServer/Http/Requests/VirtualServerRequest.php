<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Http\Request;

/**
 * A request on one virtual server, named by the route's `{server}` slug and
 * looked up within the owner named by `owner_type` and `owner_id` (in the
 * query for GET and DELETE, in the body or the query for POST and PATCH),
 * or among unowned servers without them, by NEX-11's rules (D-104):
 *
 * - a malformed pair answers 422, and a missing owner as a refused caller
 *   (403), from `owner()`;
 * - an owner the caller may not list the servers of answers 403 too, never
 *   404, so neither owner ids nor slugs can be probed through it;
 * - an owner the caller may reach without a server of that slug, or no pair
 *   and no unowned server of that slug, answers 404.
 *
 * The rules are `ResolvesOwnedVirtualServer`'s, which the MCP requests use;
 * this base cannot use the concern itself, because its `server()` collides
 * with `Illuminate\Http\Request::server()`.
 */
abstract class VirtualServerRequest extends Request
{
    private ?VirtualServerModel $resolvedServer = null;

    /**
     * The owner pair the server is looked up within, so it is validated with
     * the request's input and documented with its parameters.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->ownerRules();
    }

    /**
     * The server the route names, within the owner the request names.
     */
    protected function virtualServer(): VirtualServerModel
    {
        return $this->resolvedServer ??= $this->findServer($this->route('server'));
    }

    /**
     * Check a server ability: `$ability` for an unowned server,
     * `{$ability}Owned` for an owned one.
     */
    protected function allowsOnServer(string $ability): bool
    {
        $server = $this->virtualServer();

        return $this->allows($server->owner_type === null ? $ability : $ability.'Owned', $server);
    }

    /**
     * The instructions version named in the route, one of the server's own:
     * a number only another server has is not found (404).
     */
    protected function version(): VirtualServerVersionModel
    {
        /** @var VirtualServerVersionModel */
        return $this->virtualServer()->versions()->where('version', $this->versionNumber())->firstOrFail();
    }

    protected function versionNumber(): int
    {
        return (int) $this->route('version');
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
