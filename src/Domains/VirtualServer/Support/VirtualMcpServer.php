<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\WarningLimiter;

/**
 * One virtual server served to an MCP client, built for one request.
 *
 * The serve route (`cortex.mcp.virtual.route`/{server}) names the server by
 * its ULID (D-101), never by slug. Every request (`initialize`, `tools/list`,
 * `tools/call` alike) resolves it again through `connectable()` and asks the
 * caller's `connect` (`connectOwned` for an owned server), so access revoked
 * after a listing, or a call made without one, is refused. An unknown or
 * malformed ULID, a refused caller and a server whose owner is gone all get
 * the same 404 (`notFound()`, D-106).
 *
 * It extends laravel/mcp's server, not Keystone's: it belongs to no package,
 * so no package hook adds tools to it.
 */
class VirtualMcpServer extends Server
{
    /**
     * The warning logged when a server is asked for whose owner is gone.
     */
    public const string ORPHANED_OWNER_WARNING = 'virtual-mcp-orphaned-owner';

    public function __construct(
        Transport $transport,
        protected readonly VirtualServerModel $virtualServer,
    ) {
        parent::__construct($transport);
    }

    /**
     * The server the ULID names, when the caller (null for a guest) may
     * connect to it; null for an unknown or malformed ULID, a refused caller,
     * and a server whose owner is gone (logged through `WarningLimiter`,
     * whatever the caller holds, until the orphans command is run).
     */
    public static function connectable(string $id, ?Authenticatable $user): ?VirtualServerModel
    {
        if (! Str::isUlid($id)) {
            return null;
        }

        $server = VirtualServerModel::query()->whereKey($id)->first();

        if ($server === null) {
            return null;
        }

        if ($server->owner_type !== null && ! self::ownerExists($server)) {
            app(WarningLimiter::class)->warn($server->id, 'orphaned-owner', self::ORPHANED_OWNER_WARNING, [
                'server' => $server->id,
                'owner_type' => $server->owner_type,
                'owner_id' => $server->owner_id,
            ]);

            return null;
        }

        $ability = $server->owner_type === null ? 'connect' : 'connectOwned';

        return Gate::forUser($user)->allows($ability, $server) ? $server : null;
    }

    /**
     * The one answer for every server a caller cannot reach, whatever the
     * reason, so a refused caller cannot tell it from a missing one (D-106).
     */
    public static function notFound(): JsonResponse
    {
        return new JsonResponse(['message' => __('Not found.')], 404);
    }

    protected function boot(): void
    {
        $this->name = $this->virtualServer->name;
    }

    /**
     * Whether an owned server's owner type still names a model and its owner
     * row is still there.
     */
    private static function ownerExists(VirtualServerModel $server): bool
    {
        if ($server->owner_type === null || Owners::modelClass($server->owner_type) === null) {
            return false;
        }

        return $server->owner !== null;
    }
}
