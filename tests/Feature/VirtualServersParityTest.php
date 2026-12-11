<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\CreateVirtualServerTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\CreateVirtualServerVersionTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\DeleteVirtualServerTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\ListVirtualServersTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\ListVirtualServerVersionsTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\PublishVirtualServerVersionTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\ShowVirtualServerTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\ShowVirtualServerVersionTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools\UpdateVirtualServerTool;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;

/*
 * HTTP/MCP parity for every virtual server operation (AC 4,
 * `cortex/mcp-http-parity`): each `cortex.virtual-servers.*` route has a
 * tool that reaches the same actions, and each tool's structured content
 * equals the HTTP payload for the same record (HTTP is the canonical shape).
 * Lists are compared empty as well as filled. The delete tool answers text,
 * as the other delete tools do, so its parity is the effect: both surfaces
 * remove the server and its versions.
 */

beforeEach(function (): void {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    signInToApi();
});

/**
 * Each management route and the tool that does the same.
 *
 * @return array<string, class-string>
 */
function vspOperations(): array
{
    return [
        'cortex.virtual-servers.index' => ListVirtualServersTool::class,
        'cortex.virtual-servers.store' => CreateVirtualServerTool::class,
        'cortex.virtual-servers.show' => ShowVirtualServerTool::class,
        'cortex.virtual-servers.update' => UpdateVirtualServerTool::class,
        'cortex.virtual-servers.destroy' => DeleteVirtualServerTool::class,
        'cortex.virtual-servers.versions.index' => ListVirtualServerVersionsTool::class,
        'cortex.virtual-servers.versions.store' => CreateVirtualServerVersionTool::class,
        'cortex.virtual-servers.versions.show' => ShowVirtualServerVersionTool::class,
        'cortex.virtual-servers.versions.publish' => PublishVirtualServerVersionTool::class,
    ];
}

/**
 * The actions a request class names, sorted.
 *
 * @param  class-string  $request
 * @return list<string>
 */
function vspActionsOf(string $request): array
{
    $source = (string) file_get_contents((string) (new ReflectionClass($request))->getFileName());

    preg_match_all('/\b([A-Z]\w*Action)::class/', $source, $matches);

    $actions = array_values(array_unique($matches[1]));
    sort($actions);

    return $actions;
}

/**
 * The request class a controller method or a tool's `handle()` takes.
 *
 * @return class-string
 */
function vspRequestOf(string $class, string $method): string
{
    $type = (new ReflectionMethod($class, $method))->getParameters()[0]->getType();

    if (! $type instanceof ReflectionNamedType) {
        throw new LogicException($class.'::'.$method.' takes no request.');
    }

    /** @var class-string */
    return $type->getName();
}

function vspServer(array $attributes = [], ?OwnerModel $owner = null): VirtualServerModel
{
    $factory = VirtualServerModel::factory()->published('Desk v1');

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => 'desk', 'name' => 'Desk', ...$attributes]);
}

/**
 * A paginated HTTP list as the tool answers it: the items under `data` and
 * the page under `meta`, without the HTTP-only links.
 *
 * @param  array<string, mixed>  $http
 * @return array{data: mixed, meta: array<string, mixed>}
 */
function vspPage(array $http): array
{
    return [
        'data' => $http['data'],
        'meta' => [
            'current_page' => $http['meta']['current_page'],
            'last_page' => $http['meta']['last_page'],
            'per_page' => $http['meta']['per_page'],
            'total' => $http['meta']['total'],
        ],
    ];
}

function vspHttpShow(array $query = []): array
{
    return test()->getJson(route('cortex.virtual-servers.show', ['server' => 'desk', ...$query]))->assertOk()->json();
}

it('has a tool for every management route, reaching the same actions', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'cortex.virtual-servers.'))
        ->mapWithKeys(fn (Route $route): array => [(string) $route->getName() => $route]);

    expect($routes->keys()->sort()->values()->all())->toBe(collect(vspOperations())->keys()->sort()->values()->all())
        ->and(CortexServer::TOOLS)->toContain(...array_values(vspOperations()));

    foreach ($routes as $name => $route) {
        $http = vspActionsOf(vspRequestOf((string) $route->getControllerClass(), $route->getActionMethod()));
        $mcp = vspActionsOf(vspRequestOf(vspOperations()[$name], 'handle'));

        expect($http)->not->toBeEmpty($name.' reaches no action')
            ->and($mcp)->toBe($http, $name.' and '.vspOperations()[$name].' reach different actions');
    }
});

it('lists servers alike, empty and filled', function (): void {
    mcpTool(ListVirtualServersTool::class)
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index'))->json()));

    vspServer(['slug' => 'desk', 'name' => 'Desk', 'tools' => ['echo']]);
    vspServer(['slug' => 'archive', 'name' => 'Archive', 'concrete_agents' => ['echo-agent']]);

    mcpTool(ListVirtualServersTool::class)
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index'))->json()));

    mcpTool(ListVirtualServersTool::class, ['per_page' => 1, 'page' => 2])
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index', ['per_page' => 1, 'page' => 2]))->json()));
});

it('lists an owner\'s servers and every owner\'s alike, empty and filled', function (): void {
    $owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $pair = ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];

    mcpTool(ListVirtualServersTool::class, $pair)
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index', $pair))->json()));

    vspServer(['slug' => 'alpha'], $owner);
    vspServer(['slug' => 'shared']);

    mcpTool(ListVirtualServersTool::class, $pair)
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index', $pair))->json()));

    mcpTool(ListVirtualServersTool::class, ['all_owners' => true])
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true']))->json()));
});

it('creates a server alike', function (): void {
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    mcpTool(CreateVirtualServerTool::class, [
        'name' => 'Desk',
        'slug' => 'desk',
        'description' => 'The front desk.',
        'tools' => ['echo'],
        'virtual_agents' => ['helper'],
        'concrete_agents' => ['echo-agent'],
    ])->assertOk()->assertStructuredContent(vspHttpShow());

    // And the HTTP create answers what the tool would show.
    $http = $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Front', 'slug' => 'front', 'tools' => ['echo']])->assertCreated()->json();

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'front'])->assertOk()->assertStructuredContent($http);
});

it('creates an owned server alike', function (): void {
    $owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $pair = ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];

    mcpTool(CreateVirtualServerTool::class, ['name' => 'Desk', 'slug' => 'desk', ...$pair])
        ->assertOk()
        ->assertStructuredContent(vspHttpShow($pair));
});

it('shows a server alike, with stale entries in missing', function (): void {
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
    $server = vspServer(['tools' => ['echo'], 'concrete_agents' => ['echo-agent']]);
    $server->virtualAgents()->attach($agent->getKey());

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertOk()->assertStructuredContent(vspHttpShow());

    // A tool and an agent gone stale since.
    VirtualServerModel::query()->whereKey($server->getKey())->update(['tools' => json_encode(['echo', 'gone-tool'])]);
    $agent->delete();

    $http = vspHttpShow();

    expect($http['data']['missing']['tools'])->toBe(['gone-tool']);

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertOk()->assertStructuredContent($http);
});

it('updates a server alike', function (): void {
    vspServer(['description' => 'Old.', 'tools' => ['echo']]);

    $mcp = mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Front desk', 'concrete_agents' => ['echo-agent']])->assertOk();

    $mcp->assertStructuredContent(vspHttpShow());

    $http = $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['description' => 'New.'])->assertOk()->json();

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertOk()->assertStructuredContent($http);
});

it('deletes a server alike: the server and its versions are gone', function (): void {
    vspServer();
    vspServer(['slug' => 'front', 'name' => 'Front']);

    mcpTool(DeleteVirtualServerTool::class, ['slug' => 'desk'])->assertOk()->assertSee('Virtual server deleted.');
    $this->deleteJson(route('cortex.virtual-servers.destroy', 'front'))->assertNoContent();

    expect(VirtualServerModel::query()->count())->toBe(0);

    $this->getJson(route('cortex.virtual-servers.show', 'desk'))->assertNotFound();
    mcpTool(ShowVirtualServerTool::class, ['slug' => 'front'])->assertHasErrors(['Not found.']);
});

it('lists versions alike, empty and filled', function (): void {
    VirtualServerModel::factory()->create(['slug' => 'desk', 'name' => 'Desk']);

    mcpTool(ListVirtualServerVersionsTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))->json()));

    $server = VirtualServerModel::query()->sole();
    $server->versions()->create(['version' => 1, 'content' => 'v1']);
    $server->versions()->create(['version' => 2, 'content' => 'v2']);

    mcpTool(ListVirtualServerVersionsTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertStructuredContent(vspPage($this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))->json()));
});

it('creates a version alike', function (): void {
    vspServer();

    mcpTool(CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'Desk v2'])
        ->assertOk()
        ->assertStructuredContent($this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 2]))->json());

    $http = $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'Desk v3', 'publish' => true])->assertCreated()->json();

    mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 3])->assertOk()->assertStructuredContent($http);
});

it('shows a version alike', function (): void {
    vspServer();

    mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1])
        ->assertOk()
        ->assertStructuredContent($this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 1]))->json());
});

it('publishes a version alike, an older one included', function (): void {
    $server = vspServer();
    $server->versions()->create(['version' => 2, 'content' => 'Desk v2']);

    mcpTool(PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])
        ->assertOk()
        ->assertStructuredContentPath('data.published_version', 2)
        ->assertStructuredContent(vspHttpShow());

    $http = $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 1]))->assertOk()->json();

    expect($http['data']['published_version'])->toBe(1);

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertOk()->assertStructuredContent($http);
});

it('answers alike for an unknown server and a version only another server has', function (): void {
    vspServer();
    $other = vspServer(['slug' => 'other', 'name' => 'Other']);
    $other->versions()->create(['version' => 2, 'content' => 'Other v2']);

    $this->getJson(route('cortex.virtual-servers.show', 'nope'))->assertNotFound();
    mcpTool(ShowVirtualServerTool::class, ['slug' => 'nope'])->assertHasErrors(['Not found.']);

    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 2]))->assertNotFound();
    mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])->assertHasErrors(['Not found.']);

    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 2]))->assertNotFound();
    mcpTool(PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])->assertHasErrors(['Not found.']);
});
