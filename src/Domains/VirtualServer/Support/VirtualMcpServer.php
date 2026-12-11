<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Mcp\Enums\ErrorCode;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\VirtualServerNotPublishedException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Services\VirtualServerFactory;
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

    /**
     * The hidden Context key holding the id of the server handling the
     * current message, set only for the time it takes (`serving()`).
     */
    public const string SERVING_CONTEXT = 'cortex.virtual_server_id';

    /**
     * Why the server cannot be served, while it has no published version.
     */
    private ?VirtualServerNotPublishedException $notPublished = null;

    public function __construct(
        Transport $transport,
        protected readonly VirtualServerModel $virtualServer,
        protected readonly VirtualServerFactory $factory,
    ) {
        parent::__construct($transport);
    }

    /**
     * Build the server for one message: its published instructions and,
     * for `tools/list` and `tools/call`, its tools for the caller (agents
     * the caller may not run are left out of a listing only, so a direct
     * call is refused `Unauthorized.` by the agent's own check).
     */
    public function handle(string $rawMessage): void
    {
        $method = self::methodOf($rawMessage);

        $this->tools = [];

        try {
            $this->instructions = $this->factory->instructions($this->virtualServer);
            $this->notPublished = null;
        } catch (VirtualServerNotPublishedException $exception) {
            $this->instructions = '';
            $this->notPublished = $exception;
        }

        if ($this->notPublished === null && in_array($method, ['tools/list', 'tools/call'], true)) {
            $user = Container::getInstance()->make('request')->user();

            $this->tools = $this->factory->tools(
                $this->virtualServer,
                $user instanceof Authenticatable ? $user : null,
                listing: $method === 'tools/list',
            );
        }

        Context::scope(fn () => parent::handle($rawMessage), hidden: [self::SERVING_CONTEXT => $this->virtualServer->id]);
    }

    /**
     * The id of the virtual server handling the current message, while one
     * is: an agent run through it carries the id into its audit entry
     * (`CortexServiceProvider::registerAuditContext()`, AC 16).
     */
    public static function serving(): ?string
    {
        $id = Context::getHidden(self::SERVING_CONTEXT);

        return is_string($id) ? $id : null;
    }

    /**
     * A server with no published version answers every request with its
     * own message (D-010): a tool call as a tool error (`isError` true),
     * any other request as a JSON-RPC error.
     *
     * @return iterable<JsonRpcResponse>|JsonRpcResponse
     *
     * @throws JsonRpcException
     */
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        if ($this->notPublished === null) {
            return parent::runMethodHandle($request, $context);
        }

        $message = $this->notPublished->getMessage();

        if ($request->method === 'tools/call') {
            return JsonRpcResponse::result($request->id, [
                'content' => [['type' => 'text', 'text' => $message]],
                'isError' => true,
            ]);
        }

        throw new JsonRpcException($message, ErrorCode::INVALID_REQUEST->value, $request->id);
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
     * The JSON-RPC method a message asks for, when it names one.
     */
    private static function methodOf(string $rawMessage): ?string
    {
        $message = json_decode($rawMessage, true);

        return is_array($message) && is_string($message['method'] ?? null) ? $message['method'] : null;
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
