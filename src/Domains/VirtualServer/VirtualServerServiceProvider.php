<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer;

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Middleware\ReorderJsonAccept;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Middleware\ValidateOrigin;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\ServeVirtualServerController;
use RefactorCircus\Cortex\Support\WarningLimiter;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Virtual MCP servers: database-defined servers, optionally owned, exposing
 * registered tools, virtual agents and concrete agents to MCP clients.
 */
class VirtualServerServiceProvider extends ServiceProvider
{
    /**
     * The name of the serve route, `{cortex.mcp.virtual.route}/{server}`.
     * It is not a `cortex.` JSON API route, so the API description leaves it
     * out.
     */
    public const string SERVE_ROUTE = 'cortex-mcp.virtual-servers.serve';

    /**
     * The warning logged at boot while the serve route is not registered.
     */
    public const string ROUTE_DISABLED_WARNING = 'virtual-mcp-route-disabled';

    private const string DEFAULT_ROUTE = 'mcp/virtual';

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        $this->registerServeRoute();
    }

    /**
     * Serve every virtual server over Streamable HTTP on one route,
     * `{route}/{server}` with the server's ULID (D-101), behind laravel/mcp's
     * transport middleware and then the configured middleware.
     *
     * The route is registered only while the `virtual-servers` feature is on
     * (`cortex.mcp.virtual.enabled` strictly true; with Pennant always, and
     * it answers 404 while the flag is off) and `cortex.mcp.virtual.middleware` is not empty (D-007,
     * D-015); otherwise a rate-limited warning says why. Its action is a
     * controller class, so `route:cache` can serialise it. `{server}` takes
     * any segment: an unknown or malformed ULID answers the same 404 as a
     * refused one (D-106).
     */
    protected function registerServeRoute(): void
    {
        if ($this->routesAreCached()) {
            return;
        }

        $features = $this->app->make(Features::class);

        if (! $features->registers('cortex.virtual-servers')) {
            $this->warnRouteDisabled('not-enabled');

            return;
        }

        $middleware = config('cortex.mcp.virtual.middleware');

        if (! is_array($middleware) || $middleware === []) {
            $this->warnRouteDisabled('empty-middleware');

            return;
        }

        $route = config('cortex.mcp.virtual.route');
        $prefix = is_string($route) && trim($route, '/') !== '' ? trim($route, '/') : self::DEFAULT_ROUTE;

        Route::post($prefix.'/{server}', ServeVirtualServerController::class)
            ->middleware([
                ValidateOrigin::class,
                ReorderJsonAccept::class,
                ValidateMcpHeaders::class,
                AddWwwAuthenticateHeader::class,
                ...$features->guard($middleware, ['cortex.virtual-servers']),
            ])
            ->name(self::SERVE_ROUTE);
    }

    /**
     * Say why the serve route is not registered, once per warning window.
     *
     * @param  'not-enabled'|'empty-middleware'  $reason
     */
    private function warnRouteDisabled(string $reason): void
    {
        $this->app->make(WarningLimiter::class)->warn('virtual-mcp', 'route-disabled.'.$reason, self::ROUTE_DISABLED_WARNING, [
            'reason' => $reason,
            'detail' => $reason === 'not-enabled'
                ? 'cortex.mcp.virtual.enabled is not true, so virtual MCP servers are not served.'
                : 'cortex.mcp.virtual.middleware is empty: add an authenticating middleware to serve virtual MCP servers.',
        ]);
    }
}
