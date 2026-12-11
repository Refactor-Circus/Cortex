<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Middleware\ReorderJsonAccept;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Middleware\ValidateOrigin;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\ServeVirtualServerController;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * The serve route (AC 10): registered only while `cortex.mcp.virtual.enabled`
 * is strictly true and `cortex.mcp.virtual.middleware` is not empty, else a
 * rate-limited warning says why; `route` is the path prefix the ULID is
 * appended to; the action is a controller class, so `route:cache` works.
 *
 * The app boots with the default config (route off), so each test flushes
 * the warning claims that boot made and registers the route again with the
 * config it sets.
 */

beforeEach(function (): void {
    Cache::store('array')->flush();

    Log::spy();
});

/**
 * Register the serve route again from the current config, as boot does.
 */
function virtualRouteRegister(): void
{
    (fn () => $this->registerServeRoute())->call(app()->getProvider(VirtualServerServiceProvider::class));
}

/**
 * The routes the serve controller answers.
 *
 * @return list<Route>
 */
function virtualRouteServeRoutes(): array
{
    return array_values(array_filter(
        app('router')->getRoutes()->getRoutes(),
        fn (Route $route): bool => $route->getControllerClass() === ServeVirtualServerController::class,
    ));
}

/**
 * Assert the route-disabled warning was logged this many times, with this
 * reason each time.
 */
function virtualRouteExpectWarnings(int $times, string $reason): void
{
    if ($times === 0) {
        Log::shouldNotHaveReceived('warning', [VirtualServerServiceProvider::ROUTE_DISABLED_WARNING, Mockery::any()]);

        return;
    }

    Log::shouldHaveReceived('warning')
        ->with(VirtualServerServiceProvider::ROUTE_DISABLED_WARNING, Mockery::on(fn (array $context): bool => $context['reason'] === $reason))
        ->times($times);
}

function virtualRouteInitialize(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => new stdClass,
            'clientInfo' => ['name' => 'route-test', 'version' => '1.0.0'],
        ],
    ];
}

it('does not register the route, and says why, unless enabled is strictly true', function (mixed $enabled): void {
    config()->set('cortex.mcp.virtual.enabled', $enabled);
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    virtualRouteRegister();

    expect(virtualRouteServeRoutes())->toBe([])
        ->and(Router::has(VirtualServerServiceProvider::SERVE_ROUTE))->toBeFalse();

    virtualRouteExpectWarnings(1, 'not-enabled');
})->with([
    'false' => [false],
    'null' => [null],
    'the string true' => ['true'],
]);

it('does not register the route, and says why, while the middleware list is empty', function (mixed $middleware): void {
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', $middleware);

    virtualRouteRegister();

    expect(virtualRouteServeRoutes())->toBe([])
        ->and(Router::has(VirtualServerServiceProvider::SERVE_ROUTE))->toBeFalse();

    virtualRouteExpectWarnings(1, 'empty-middleware');
})->with([
    'empty' => [[]],
    'null' => [null],
]);

it('registers one POST route under the default prefix when enabled is true and middleware is set', function (): void {
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    virtualRouteRegister();

    $routes = virtualRouteServeRoutes();

    expect($routes)->toHaveCount(1)
        ->and($routes[0]->uri())->toBe('mcp/virtual/{server}')
        ->and($routes[0]->methods())->toBe(['POST'])
        ->and($routes[0]->getName())->toBe(VirtualServerServiceProvider::SERVE_ROUTE)
        // laravel/mcp's transport middleware first, as on its own web route, then the configured list.
        ->and($routes[0]->middleware())->toBe([
            ValidateOrigin::class,
            ReorderJsonAccept::class,
            ValidateMcpHeaders::class,
            AddWwwAuthenticateHeader::class,
            'api',
            'auth:api',
        ]);

    virtualRouteExpectWarnings(0, 'not-enabled');
});

it('takes route as the path prefix and appends the server ULID to it', function (): void {
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.route', '/agents/mcp/');
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    virtualRouteRegister();

    $server = VirtualServerModel::factory()->published()->create(['name' => 'Support desk']);
    $user = UserFactory::new()->create();

    FakePermissions::install()->grant($user, 'cortex.virtual-servers.connect');

    $url = route(VirtualServerServiceProvider::SERVE_ROUTE, ['server' => $server->id]);

    expect(virtualRouteServeRoutes())->toHaveCount(1)
        ->and(virtualRouteServeRoutes()[0]->uri())->toBe('agents/mcp/{server}')
        ->and($url)->toEndWith('/agents/mcp/'.$server->id);

    $this->actingAs($user, 'api')
        ->postJson($url, virtualRouteInitialize())
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Support desk');
});

it('has a controller class, never a closure, as the action of every serve route, so route:cache can serialise it', function (): void {
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    virtualRouteRegister();

    $routes = array_values(array_filter(
        app('router')->getRoutes()->getRoutes(),
        fn (Route $route): bool => $route->getName() === VirtualServerServiceProvider::SERVE_ROUTE
            || str_starts_with($route->uri(), 'mcp/virtual'),
    ));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $uses = $route->getAction('uses');

        expect($uses)->toBeString()
            ->and($route->getControllerClass())->toBe(ServeVirtualServerController::class)
            ->and(method_exists(ServeVirtualServerController::class, '__invoke'))->toBeTrue();

        $route->prepareForSerialization();

        expect(unserialize(serialize($route)))->toBeInstanceOf(Route::class);
    }
});

it('does not warn again on a repeated boot or a request while the route stays off', function (): void {
    config()->set('cortex.mcp.virtual.enabled', false);

    virtualRouteRegister();
    virtualRouteRegister();
    app()->getProvider(VirtualServerServiceProvider::class)->boot();

    $this->postJson('mcp/virtual/'.strtolower((string) Str::ulid()), virtualRouteInitialize())->assertNotFound();

    virtualRouteExpectWarnings(1, 'not-enabled');

    // A different reason is a different warning, limited on its own.
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', []);

    virtualRouteRegister();
    virtualRouteRegister();

    virtualRouteExpectWarnings(1, 'empty-middleware');
});
