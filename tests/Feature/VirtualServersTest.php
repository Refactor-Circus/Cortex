<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\VirtualServerController;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\VirtualServerVersionController;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The virtual server JSON API (AC 4): the `cortex.virtual-servers.*` routes
 * under `cortex/virtual-servers` reach their actions and shape the server
 * resource, lists answer an empty page too, input errors map to 422, and a
 * guest gets 401 while a signed-in caller without the ability gets 403.
 * The business rules themselves are VirtualServerActionsTest's and
 * VirtualServerEntriesTest's.
 */

beforeEach(function (): void {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    $this->user = signInToApi();
});

function vsHttpServer(array $attributes = [], ?string $published = 'v1'): VirtualServerModel
{
    $factory = VirtualServerModel::factory();

    return ($published === null ? $factory : $factory->published($published))->create($attributes);
}

/**
 * Every management route, called on the server `desk` (with version 1 where
 * the route takes one).
 *
 * @return array<string, Closure(): TestResponse>
 */
function vsHttpCalls(): array
{
    return [
        'index' => fn (): TestResponse => test()->getJson(route('cortex.virtual-servers.index')),
        'store' => fn (): TestResponse => test()->postJson(route('cortex.virtual-servers.store'), ['name' => 'New', 'slug' => 'new']),
        'show' => fn (): TestResponse => test()->getJson(route('cortex.virtual-servers.show', 'desk')),
        'update' => fn (): TestResponse => test()->patchJson(route('cortex.virtual-servers.update', 'desk'), ['name' => 'Renamed']),
        'destroy' => fn (): TestResponse => test()->deleteJson(route('cortex.virtual-servers.destroy', 'desk')),
        'versions.index' => fn (): TestResponse => test()->getJson(route('cortex.virtual-servers.versions.index', 'desk')),
        'versions.store' => fn (): TestResponse => test()->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2']),
        'versions.show' => fn (): TestResponse => test()->getJson(route('cortex.virtual-servers.versions.show', ['desk', 1])),
        'versions.publish' => fn (): TestResponse => test()->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 1])),
    ];
}

it('registers the management routes under cortex/virtual-servers, each on its controller', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'cortex.virtual-servers.'))
        ->mapWithKeys(fn (Route $route): array => [(string) $route->getName() => $route]);

    expect($routes->keys()->sort()->values()->all())->toBe(collect(array_keys(vsHttpCalls()))->map(fn (string $name): string => 'cortex.virtual-servers.'.$name)->sort()->values()->all());

    foreach ($routes as $name => $route) {
        expect($route->uri())->toStartWith('cortex/virtual-servers', $name)
            ->and($route->getControllerClass())->toBeIn([VirtualServerController::class, VirtualServerVersionController::class], $name)
            ->and($route->gatherMiddleware())->toContain('auth:api');
    }
});

it('lists the unowned servers, and an empty page without any', function (): void {
    $this->getJson(route('cortex.virtual-servers.index'))
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);

    vsHttpServer(['slug' => 'desk', 'name' => 'Desk']);
    vsHttpServer(['slug' => 'archive', 'name' => 'Archive']);

    $this->getJson(route('cortex.virtual-servers.index'))
        ->assertOk()
        ->assertJsonPath('data.*.slug', ['archive', 'desk'])
        ->assertJsonPath('meta.total', 2);

    $this->getJson(route('cortex.virtual-servers.index', ['per_page' => 1, 'page' => 2]))
        ->assertOk()
        ->assertJsonPath('data.*.slug', ['desk']);
});

it('creates a server with its lists and answers 201 with the resource', function (): void {
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $response = $this->postJson(route('cortex.virtual-servers.store'), [
        'name' => 'Desk',
        'slug' => 'desk',
        'description' => 'The front desk.',
        'tools' => ['echo'],
        'virtual_agents' => ['helper'],
        'concrete_agents' => ['echo-agent'],
    ]);

    $server = VirtualServerModel::query()->where('slug', 'desk')->sole();

    $response->assertCreated()
        ->assertJsonPath('data.id', (string) $server->getKey())
        ->assertJsonPath('data.name', 'Desk')
        ->assertJsonPath('data.description', 'The front desk.')
        ->assertJsonPath('data.owner_type', null)
        ->assertJsonPath('data.owner_id', null)
        ->assertJsonPath('data.published_version', null)
        ->assertJsonPath('data.tools', ['echo'])
        ->assertJsonPath('data.virtual_agents', ['helper'])
        ->assertJsonPath('data.concrete_agents', ['echo-agent'])
        ->assertJsonPath('data.missing', ['tools' => [], 'virtual_agents' => [], 'concrete_agents' => []]);
});

it('maps invalid input to 422 on its field', function (): void {
    vsHttpServer(['slug' => 'desk']);

    $this->postJson(route('cortex.virtual-servers.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'slug']);

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'desk'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'front', 'tools' => ['unknown-tool']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tools.0');

    // Cortex's own management tools are never offered, even when registered.
    app(ToolRegistry::class)->register('manage', CortexServer::TOOLS[0]);

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'front', 'tools' => ['manage']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tools.0');

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'front', 'virtual_agents' => ['nobody']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('virtual_agents.0');

    $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['concrete_agents' => ['unknown-agent']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('concrete_agents.0');

    expect(VirtualServerModel::query()->count())->toBe(1);
});

it('shows a server, and answers 404 for an unknown slug', function (): void {
    $server = vsHttpServer(['slug' => 'desk', 'name' => 'Desk', 'tools' => ['echo']]);

    $this->getJson(route('cortex.virtual-servers.show', 'desk'))
        ->assertOk()
        ->assertJsonPath('data.id', (string) $server->getKey())
        ->assertJsonPath('data.slug', 'desk')
        ->assertJsonPath('data.published_version', 1)
        ->assertJsonPath('data.tools', ['echo'])
        ->assertJsonPath('data.missing.tools', []);

    $this->getJson(route('cortex.virtual-servers.show', 'nope'))->assertNotFound();
});

it('updates only the fields given', function (): void {
    vsHttpServer(['slug' => 'desk', 'name' => 'Desk', 'description' => 'Old.', 'tools' => ['echo']]);

    $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['name' => 'Front desk', 'concrete_agents' => ['echo-agent']])
        ->assertOk()
        ->assertJsonPath('data.name', 'Front desk')
        ->assertJsonPath('data.slug', 'desk')
        ->assertJsonPath('data.description', 'Old.')
        ->assertJsonPath('data.tools', ['echo'])
        ->assertJsonPath('data.concrete_agents', ['echo-agent']);

    $this->patchJson(route('cortex.virtual-servers.update', 'nope'), ['name' => 'Ghost'])->assertNotFound();
});

it('deletes a server with 204', function (): void {
    vsHttpServer(['slug' => 'desk']);

    $this->deleteJson(route('cortex.virtual-servers.destroy', 'desk'))->assertNoContent();

    expect(VirtualServerModel::query()->count())->toBe(0);

    $this->deleteJson(route('cortex.virtual-servers.destroy', 'desk'))->assertNotFound();
});

it('answers a guest 401 on every route, changing nothing', function (string $name): void {
    $server = vsHttpServer(['slug' => 'desk', 'name' => 'Desk']);
    signOutOfApi();

    vsHttpCalls()[$name]()->assertUnauthorized();

    expect(VirtualServerModel::query()->sole()->name)->toBe('Desk')
        ->and($server->versions()->count())->toBe(1);
})->with(array_keys(vsHttpCalls()));

it('answers a signed-in caller without the ability 403 on every route, changing nothing', function (string $name): void {
    FakePermissions::install();
    $server = vsHttpServer(['slug' => 'desk', 'name' => 'Desk']);

    vsHttpCalls()[$name]()->assertForbidden();

    expect(VirtualServerModel::query()->sole()->name)->toBe('Desk')
        ->and($server->versions()->count())->toBe(1);
})->with(array_keys(vsHttpCalls()));

it('asks the matching cortex.virtual-servers ability of each route', function (string $name, string $ability): void {
    $permissions = FakePermissions::install();
    vsHttpServer(['slug' => 'desk']);
    $permissions->grant($this->user, 'cortex.virtual-servers.'.$ability);

    expect(vsHttpCalls()[$name]()->status())->toBeLessThan(300);
})->with([
    'index' => ['index', 'view'],
    'store' => ['store', 'create'],
    'show' => ['show', 'view'],
    'update' => ['update', 'update'],
    'destroy' => ['destroy', 'delete'],
    'versions.index' => ['versions.index', 'view'],
    'versions.store' => ['versions.store', 'update'],
    'versions.show' => ['versions.show', 'view'],
    'versions.publish' => ['versions.publish', 'update'],
]);
