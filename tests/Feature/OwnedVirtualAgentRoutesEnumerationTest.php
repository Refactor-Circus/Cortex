<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse as HttpResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\DeleteVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentVersionsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\PublishVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\RunVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * Every route and tool that names a virtual agent by slug (AC 8), derived
 * from the router (routes named `cortex.virtual-agents.*` with an `{agent}`
 * parameter) and from `CortexServer::TOOLS` (tools whose input schema has a
 * `slug`). For each, the same slug lives under owner A and under no owner:
 * A's pair reaches A's agent, no pair reaches the unowned one, and another
 * owner's pair is refused (404 here: the admin may reach that owner, which
 * has no agent of that slug) without changing the agents, their versions or
 * the publication cache, and without an audit entry or an event.
 */

beforeEach(function (): void {
    $permissions = FakePermissions::install();
    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);
    $admin = UserFactory::new()->create();

    foreach (['view', 'create', 'update', 'delete', 'run'] as $ability) {
        $permissions->grant($admin, 'cortex.virtual-agents.'.$ability);
    }

    signInToApi($admin);
    DbAgent::fake(fn (): string => 'Done.');

    $this->events = $events = new ArrayObject;
    $this->ran = $ran = new ArrayObject;

    Event::listen('RefactorCircus\Cortex\*', function (string $event) use ($events): void {
        if (! str_ends_with($event, 'RetrievedEvent')) {
            $events[] = $event;
        }
    });
    Event::listen(VirtualAgentRanActionEvent::class, function (VirtualAgentRanActionEvent $event) use ($ran): void {
        $ran[] = (string) $event->agent->getKey();
    });
});

afterEach(function (): void {
    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share: make them unique.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * @return array{owner_type: string, owner_id: string}
 */
function ovaEnumPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

/**
 * An agent with a published version 1 and an unpublished version 2, each
 * named after the agent.
 */
function ovaEnumAgent(?OwnerModel $owner, string $slug, string $name): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published($name.' v1');
    $agent = ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug, 'name' => $name]);
    $agent->versions()->create(['version' => 2, 'content' => $name.' v2']);

    return $agent->refresh();
}

/**
 * The answer's outcome: `ok`, `refused` (401/403, MCP `Unauthorized.`),
 * `not found` (404, MCP `Not found.`) or `invalid`.
 */
function ovaEnumOutcome(HttpResponse|McpResponse $response): string
{
    if ($response instanceof HttpResponse) {
        return match (true) {
            $response->status() < 300 => 'ok',
            in_array($response->status(), [401, 403], true) => 'refused',
            $response->status() === 404 => 'not found',
            $response->status() === 422 => 'invalid',
            default => 'status '.$response->status(),
        };
    }

    /** @var list<string> $errors */
    $errors = (fn (): array => $this->errors())->call($response);

    return match (true) {
        $errors === [] => 'ok',
        str_contains(implode("\n", $errors), 'Unauthorized.') => 'refused',
        str_contains(implode("\n", $errors), 'Not found.') => 'not found',
        default => 'invalid: '.implode(' ', $errors),
    };
}

/**
 * The answer's payload: the JSON body, or the tool's structured content.
 *
 * @return array<string, mixed>|null
 */
function ovaEnumPayload(HttpResponse|McpResponse $response): ?array
{
    if ($response instanceof HttpResponse) {
        // A delete answers 204, with no body.
        if ($response->getContent() === '') {
            return null;
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    return (fn (): ?array => $this->structuredContent())->call($response);
}

/**
 * Everything a refused request must leave alone: the agents, their
 * versions and sub-agent links, the publication cache, and the audit log.
 *
 * @return array<string, mixed>
 */
function ovaEnumState(): array
{
    $rows = fn (string $table): array => DB::table(Tables::name($table))->get()->map(fn (object $row): array => (array) $row)->sortBy(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))->values()->all();
    $store = app(PublicationCache::class)->store()->getStore();

    return [
        'agents' => $rows('virtual_agents'),
        'versions' => $rows('virtual_agent_versions'),
        'sub_agents' => $rows('virtual_agent_sub_agents'),
        'cache' => (fn (): array => $this->storage)->call($store),
        'audit' => AuditEntryModel::query()->count(),
    ];
}

/**
 * The slug-taking operations, each with its route, its tool, how to call
 * both with a slug, an owner pair and a marker unique to the call, and how
 * to tell which agent the call reached.
 *
 * @return array<string, array{route: string, tool: class-string, write: bool, http: Closure, mcp: Closure, hit: string}>
 */
function ovaEnumOperations(): array
{
    $route = fn (string $name, array $parameters): string => route('cortex.virtual-agents.'.$name, $parameters);

    return [
        'show' => [
            'route' => 'GET cortex.virtual-agents.show',
            'tool' => ShowVirtualAgentTool::class,
            'write' => false,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->getJson($route('show', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(ShowVirtualAgentTool::class, ['slug' => $slug, ...$pair]),
            'hit' => 'name',
        ],
        'update' => [
            'route' => 'PATCH cortex.virtual-agents.update',
            'tool' => UpdateVirtualAgentTool::class,
            'write' => true,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->patchJson($route('update', ['agent' => $slug]), ['description' => $marker, ...$pair]),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(UpdateVirtualAgentTool::class, ['slug' => $slug, 'description' => $marker, ...$pair]),
            'hit' => 'description',
        ],
        'delete' => [
            'route' => 'DELETE cortex.virtual-agents.destroy',
            'tool' => DeleteVirtualAgentTool::class,
            'write' => true,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->deleteJson($route('destroy', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(DeleteVirtualAgentTool::class, ['slug' => $slug, ...$pair]),
            'hit' => 'gone',
        ],
        'run' => [
            'route' => 'POST cortex.virtual-agents.run',
            'tool' => RunVirtualAgentTool::class,
            'write' => true,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->postJson($route('run', ['agent' => $slug]), ['input' => $marker, ...$pair]),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(RunVirtualAgentTool::class, ['slug' => $slug, 'input' => $marker, ...$pair]),
            'hit' => 'ran',
        ],
        'versions.index' => [
            'route' => 'GET cortex.virtual-agents.versions.index',
            'tool' => ListVirtualAgentVersionsTool::class,
            'write' => false,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->getJson($route('versions.index', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(ListVirtualAgentVersionsTool::class, ['slug' => $slug, ...$pair]),
            'hit' => 'versions',
        ],
        'versions.store' => [
            'route' => 'POST cortex.virtual-agents.versions.store',
            'tool' => CreateVirtualAgentVersionTool::class,
            'write' => true,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->postJson($route('versions.store', ['agent' => $slug]), ['content' => $marker, ...$pair]),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(CreateVirtualAgentVersionTool::class, ['slug' => $slug, 'content' => $marker, ...$pair]),
            'hit' => 'version content',
        ],
        'versions.show' => [
            'route' => 'GET cortex.virtual-agents.versions.show',
            'tool' => ShowVirtualAgentVersionTool::class,
            'write' => false,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->getJson($route('versions.show', ['agent' => $slug, 'version' => 1, ...$pair])),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(ShowVirtualAgentVersionTool::class, ['slug' => $slug, 'version' => 1, ...$pair]),
            'hit' => 'content',
        ],
        'versions.publish' => [
            'route' => 'POST cortex.virtual-agents.versions.publish',
            'tool' => PublishVirtualAgentVersionTool::class,
            'write' => true,
            'http' => fn (string $slug, array $pair, string $marker): HttpResponse => test()->postJson($route('versions.publish', ['agent' => $slug, 'version' => 2]), $pair),
            'mcp' => fn (string $slug, array $pair, string $marker): McpResponse => mcpTool(PublishVirtualAgentVersionTool::class, ['slug' => $slug, 'version' => 2, ...$pair]),
            'hit' => 'name',
        ],
    ];
}

/**
 * The id of the agent a successful call reached, by the operation's way of
 * telling, or null when it reached neither.
 *
 * @param  array<string, mixed>|null  $payload
 * @param  list<string>  $idsBefore
 * @param  list<string>  $ran
 */
function ovaEnumHit(string $how, ?array $payload, string $marker, array $idsBefore, array $ran, VirtualAgentModel $owned, VirtualAgentModel $unowned): ?string
{
    $byName = fn (mixed $name): ?string => match ($name) {
        $owned->name => (string) $owned->getKey(),
        $unowned->name => (string) $unowned->getKey(),
        default => null,
    };

    $byContent = fn (mixed $content): ?string => is_string($content) ? $byName(Str::beforeLast($content, ' v')) : null;

    return match ($how) {
        'name' => $byName($payload['data']['name'] ?? null),
        'content' => $byContent($payload['data']['content'] ?? null),
        'versions' => $byContent($payload['data'][0]['content'] ?? null),
        'description' => VirtualAgentModel::query()->where('description', $marker)->value('id') === null ? null : (string) VirtualAgentModel::query()->where('description', $marker)->value('id'),
        'version content' => ($id = DB::table(Tables::name('virtual_agent_versions'))->where('content', $marker)->value('virtual_agent_id')) === null ? null : (string) $id,
        'gone' => array_values(array_diff($idsBefore, VirtualAgentModel::query()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all()))[0] ?? null,
        'ran' => $ran[0] ?? null,
        default => throw new LogicException('Unknown way to tell the agent: '.$how),
    };
}

it('derives the slug-taking routes and tools, and has a harness for each', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'cortex.virtual-agents.') && in_array('agent', $route->parameterNames(), true))
        ->flatMap(fn (Route $route): array => array_map(fn (string $method): string => $method.' '.$route->getName(), array_values(array_diff($route->methods(), ['HEAD']))))
        ->sort()->values()->all();

    // Virtual server tools take a server's slug: OwnedVirtualServersTest and
    // VirtualServerToolsTest cover them.
    $tools = collect(CortexServer::TOOLS)
        ->filter(fn (string $tool): bool => str_starts_with($tool, 'RefactorCircus\\Cortex\\Domains\\VirtualAgent\\'))
        ->filter(fn (string $tool): bool => array_key_exists('slug', (array) (app($tool)->toArray()['inputSchema']['properties'] ?? [])))
        ->sort()->values()->all();

    $operations = ovaEnumOperations();

    expect($routes)->toBe(collect($operations)->pluck('route')->sort()->values()->all())
        // Creating takes a slug as the new agent's, not as a lookup key: it
        // is covered by OwnedVirtualAgentsTest.
        ->and($tools)->toBe(collect($operations)->pluck('tool')->push(CreateVirtualAgentTool::class)->sort()->values()->all());

    foreach ($tools as $tool) {
        /** @var array<string, mixed> $properties */
        $properties = (array) app($tool)->toArray()['inputSchema']['properties'];

        expect($properties)->toHaveKeys(['slug', 'owner_type', 'owner_id']);
    }
});

it('reaches the agent of the owner named, or the unowned one, and refuses another owner\'s pair without a trace', function (string $surface): void {
    // Warm what every call reads through the publication cache (published
    // tool descriptions, server instructions), so a snapshot below changes
    // only by what the call itself does.
    ovaEnumOperations()['show'][$surface]('warm-up', [], 'warm-up');

    foreach (ovaEnumOperations() as $name => $operation) {
        $slug = Str::slug($name.'-'.$surface);
        $owned = ovaEnumAgent($this->ownerA, $slug, 'Owned '.$slug);
        $unowned = ovaEnumAgent(null, $slug, 'Shared '.$slug);

        // Warm the publication cache, so a refusal that touched it shows.
        app(AgentFactory::class)->make($owned);
        app(AgentFactory::class)->make($unowned);

        $call = $operation[$surface];

        // Another owner's pair: refused, and nothing changes.
        $before = ovaEnumState();
        $this->events->exchangeArray([]);
        $this->ran->exchangeArray([]);

        $response = $call($slug, ovaEnumPair($this->ownerB), 'marker-'.$slug.'-foreign');

        expect(ovaEnumOutcome($response))->toBe('not found', "{$name} over {$surface} with another owner's pair")
            ->and(ovaEnumState())->toBe($before, "{$name} over {$surface} changed something when refused")
            ->and($this->events->getArrayCopy())->toBe([], "{$name} over {$surface} dispatched events when refused")
            ->and($this->ran->getArrayCopy())->toBe([]);

        // Owner A's pair, then no pair.
        foreach ([[ovaEnumPair($this->ownerA), $owned, 'owner'], [[], $unowned, 'none']] as [$pair, $expected, $label]) {
            $idsBefore = VirtualAgentModel::query()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
            $this->ran->exchangeArray([]);
            $marker = 'marker-'.$slug.'-'.$label;

            $response = $call($slug, $pair, $marker);

            expect(ovaEnumOutcome($response))->toBe('ok', "{$name} over {$surface} with owner {$label}")
                ->and(ovaEnumHit($operation['hit'], ovaEnumPayload($response), $marker, $idsBefore, $this->ran->getArrayCopy(), $owned, $unowned))
                ->toBe((string) $expected->getKey(), "{$name} over {$surface} with owner {$label} reached the wrong agent");
        }
    }
})->with(['http', 'mcp']);

it('answers 404 for a slug that exists only under another owner', function (): void {
    ovaEnumAgent($this->ownerA, 'only-a', 'Only A');

    $this->getJson(route('cortex.virtual-agents.show', 'only-a'))->assertNotFound();
    $this->getJson(route('cortex.virtual-agents.show', ['agent' => 'only-a', ...ovaEnumPair($this->ownerB)]))->assertNotFound();
    $this->getJson(route('cortex.virtual-agents.show', ['agent' => 'only-a', ...ovaEnumPair($this->ownerA)]))->assertOk();

    expect(ovaEnumOutcome(mcpTool(ShowVirtualAgentTool::class, ['slug' => 'only-a'])))->toBe('not found')
        ->and(ovaEnumOutcome(mcpTool(ShowVirtualAgentTool::class, ['slug' => 'only-a', ...ovaEnumPair($this->ownerB)])))->toBe('not found');
});

it('builds agent urls from the slug, owned or not', function (): void {
    $owned = ovaEnumAgent($this->ownerA, 'linked', 'Linked owned');
    $unowned = ovaEnumAgent(null, 'linked', 'Linked shared');

    expect(route('cortex.virtual-agents.show', $owned, false))->toEndWith('/virtual-agents/linked')
        ->and(route('cortex.virtual-agents.show', $unowned, false))->toEndWith('/virtual-agents/linked')
        ->and(route('cortex.virtual-agents.show', ['agent' => $owned, ...ovaEnumPair($this->ownerA)], false))
        ->toContain('/virtual-agents/linked?owner_type=');
});
