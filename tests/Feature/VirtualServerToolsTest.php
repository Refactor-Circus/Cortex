<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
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
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\Organization;
use Workbench\Database\Factories\UserFactory;

/*
 * The virtual server MCP management tools (AC 4, 6): the nine tools in
 * `CortexServer::TOOLS`, each structured answer declared by `outputSchema()`
 * (`mcpTool()` checks every answer against it), and the owner pair on every
 * tool with NEX-11's rules: a validation error for a malformed pair,
 * `Unauthorized.` for an owner that does not exist or that the caller may not
 * reach, `Not found.` only for a reachable owner without that slug.
 * HTTP/MCP parity is VirtualServersParityTest's.
 *
 * The admin holds every `cortex.virtual-servers.*` ability globally, which
 * counts for every owner. The owner model has no policy, so its own rule
 * never lets anyone in: a scoped grant is the only other way in.
 */

beforeEach(function (): void {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    $this->permissions = FakePermissions::install();
    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);
    $this->admin = UserFactory::new()->create();

    foreach (['view', 'create', 'update', 'delete', 'connect'] as $ability) {
        $this->permissions->grant($this->admin, 'cortex.virtual-servers.'.$ability);
    }

    // Attaching an agent needs view on it (AC 5).
    $this->permissions->grant($this->admin, 'cortex.virtual-agents.view');
    $this->permissions->grant($this->admin, 'cortex.concrete-agents.view');

    signInToApi($this->admin);
});

/**
 * The nine tools by their MCP names.
 *
 * @return array<string, class-string>
 */
function vstTools(): array
{
    return [
        'list-virtual-servers-tool' => ListVirtualServersTool::class,
        'create-virtual-server-tool' => CreateVirtualServerTool::class,
        'show-virtual-server-tool' => ShowVirtualServerTool::class,
        'update-virtual-server-tool' => UpdateVirtualServerTool::class,
        'delete-virtual-server-tool' => DeleteVirtualServerTool::class,
        'list-virtual-server-versions-tool' => ListVirtualServerVersionsTool::class,
        'create-virtual-server-version-tool' => CreateVirtualServerVersionTool::class,
        'show-virtual-server-version-tool' => ShowVirtualServerVersionTool::class,
        'publish-virtual-server-version-tool' => PublishVirtualServerVersionTool::class,
    ];
}

/**
 * The tools that name a server by slug, each with the input beside the slug
 * and the owner pair.
 *
 * @return array<string, array{class-string, array<string, mixed>}>
 */
function vstSlugTools(): array
{
    return [
        'show' => [ShowVirtualServerTool::class, []],
        'update' => [UpdateVirtualServerTool::class, ['description' => 'Changed.']],
        'delete' => [DeleteVirtualServerTool::class, []],
        'versions.list' => [ListVirtualServerVersionsTool::class, []],
        'versions.create' => [CreateVirtualServerVersionTool::class, ['content' => 'v2']],
        'versions.show' => [ShowVirtualServerVersionTool::class, ['version' => 1]],
        'versions.publish' => [PublishVirtualServerVersionTool::class, ['version' => 1]],
    ];
}

function vstCall(string $name, string $slug, array $pair = []): McpResponse
{
    [$tool, $input] = vstSlugTools()[$name];

    return mcpTool($tool, ['slug' => $slug, ...$pair, ...$input]);
}

/**
 * @return array{owner_type: string, owner_id: string}
 */
function vstPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

/**
 * A server with a published version 1.
 */
function vstServer(?OwnerModel $owner, string $slug, string $name = 'Server', array $attributes = []): VirtualServerModel
{
    $factory = VirtualServerModel::factory()->published($name.' v1');

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug, 'name' => $name, ...$attributes]);
}

/**
 * The structured content of a tool's answer.
 *
 * @return array<string, mixed>|null
 */
function vstContent(McpResponse $response): ?array
{
    return (fn (): ?array => $this->structuredContent())->call($response);
}

/**
 * The answer's outcome: `ok`, `refused` (`Unauthorized.`), `not found`
 * (`Not found.`) or `invalid` (any other error, a validation message).
 */
function vstOutcome(McpResponse $response): string
{
    /** @var list<string> $errors */
    $errors = (fn (): array => $this->errors())->call($response);

    return match (true) {
        $errors === [] => 'ok',
        in_array('Unauthorized.', $errors, true) => 'refused',
        in_array('Not found.', $errors, true) => 'not found',
        default => 'invalid',
    };
}

/**
 * Each listed server as `slug@owner_key`, in order.
 *
 * @return list<string>
 */
function vstListed(McpResponse $response): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = vstContent($response)['data'] ?? [];

    return array_map(
        fn (array $row): string => $row['slug'].'@'.Owners::key($row['owner_type'] ?? null, $row['owner_id'] ?? null),
        $rows,
    );
}

/**
 * Every server's name, description, version count and published version,
 * to show a refused call changed nothing.
 *
 * @return array<string, string>
 */
function vstState(): array
{
    return VirtualServerModel::query()->withCount('versions')->get()
        ->mapWithKeys(fn (VirtualServerModel $server): array => [(string) $server->getKey() => $server->name.'|'.$server->description.'|'.$server->versions_count.'|'.$server->published_version_id])
        ->sortKeys()->all();
}

it('adds the nine tools to CortexServer::TOOLS, 42 in all, under their MCP names (AC 4)', function (): void {
    $names = array_map(fn (string $tool): string => app($tool)->name(), vstTools());

    expect(CortexServer::TOOLS)->toHaveCount(42)
        ->and(CortexServer::TOOLS)->toContain(...array_values(vstTools()))
        ->and(array_values($names))->toBe(array_keys(vstTools()));
});

it('declares an output schema on each tool that answers with a resource, and the delete tool answers text (AC 4)', function (): void {
    foreach (vstTools() as $name => $tool) {
        $declared = isset(app($tool)->toArray()['outputSchema']);

        expect($declared)->toBe($tool !== DeleteVirtualServerTool::class, $name);
    }
});

it('describes every input field, and takes the owner pair on every tool (AC 6)', function (): void {
    foreach (vstTools() as $name => $tool) {
        /** @var array<string, array<string, mixed>> $properties */
        $properties = (array) app($tool)->toArray()['inputSchema']['properties'];

        expect($properties)->toHaveKeys(['owner_type', 'owner_id'], $name);

        foreach ($properties as $field => $property) {
            expect($property['description'] ?? '')->not->toBe('', $name.'.'.$field);
        }
    }

    foreach (vstSlugTools() as $name => [$tool]) {
        expect(array_keys((array) app($tool)->toArray()['inputSchema']['properties']))->toContain('slug')
            ->and(app($tool)->toArray()['inputSchema']['required'] ?? [])->toContain('slug');
    }

    expect((array) app(ListVirtualServersTool::class)->toArray()['inputSchema']['properties'])->toHaveKeys(['all_owners', 'per_page', 'page'])
        ->and((array) app(ListVirtualServerVersionsTool::class)->toArray()['inputSchema']['properties'])->toHaveKeys(['per_page', 'page'])
        ->and((array) app(CreateVirtualServerTool::class)->toArray()['inputSchema']['properties'])->toHaveKeys(['name', 'slug', 'description', 'tools', 'virtual_agents', 'concrete_agents']);
});

it('lists no servers in a data envelope, then the unowned ones by slug', function (): void {
    mcpTool(ListVirtualServersTool::class)
        ->assertOk()
        ->assertStructuredContent(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0]]);

    vstServer(null, 'desk');
    vstServer(null, 'archive');

    expect(vstListed(mcpTool(ListVirtualServersTool::class)->assertOk()))->toBe(['archive@', 'desk@'])
        ->and(vstListed(mcpTool(ListVirtualServersTool::class, ['per_page' => 1, 'page' => 2])->assertOk()))->toBe(['desk@']);
});

it('creates, shows, updates and deletes a server', function (): void {
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $created = vstContent(mcpTool(CreateVirtualServerTool::class, [
        'name' => 'Desk',
        'slug' => 'desk',
        'description' => 'The front desk.',
        'tools' => ['echo'],
        'virtual_agents' => ['helper'],
        'concrete_agents' => ['echo-agent'],
    ])->assertOk());

    $server = VirtualServerModel::query()->where('slug', 'desk')->sole();

    expect($created['data'])->toMatchArray([
        'id' => (string) $server->getKey(),
        'name' => 'Desk',
        'description' => 'The front desk.',
        'owner_type' => null,
        'owner_id' => null,
        'published_version' => null,
        'tools' => ['echo'],
        'virtual_agents' => ['helper'],
        'concrete_agents' => ['echo-agent'],
        'missing' => ['tools' => [], 'virtual_agents' => [], 'concrete_agents' => []],
    ]);

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertStructuredContentPath('data.id', (string) $server->getKey());

    mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Front desk', 'tools' => []])
        ->assertOk()
        ->assertStructuredContentPath('data.name', 'Front desk')
        ->assertStructuredContentPath('data.description', 'The front desk.')
        ->assertStructuredContentPath('data.tools', [])
        ->assertStructuredContentPath('data.concrete_agents', ['echo-agent']);

    mcpTool(DeleteVirtualServerTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertSee('Virtual server deleted.');

    expect(VirtualServerModel::query()->count())->toBe(0);
});

it('answers Not found. for an unknown slug on every slug-taking tool', function (string $name): void {
    expect(vstOutcome(vstCall($name, 'nope')))->toBe('not found');
})->with(array_keys(vstSlugTools()));

it('answers a validation error for invalid input, changing nothing', function (): void {
    vstServer(null, 'desk');
    $before = vstState();

    mcpTool(CreateVirtualServerTool::class, [])->assertHasErrors();
    mcpTool(CreateVirtualServerTool::class, ['name' => 'Desk', 'slug' => 'desk'])->assertHasErrors();
    mcpTool(CreateVirtualServerTool::class, ['name' => 'Front', 'slug' => 'front', 'tools' => ['unknown-tool']])->assertHasErrors();
    mcpTool(CreateVirtualServerTool::class, ['name' => 'Front', 'slug' => 'front', 'virtual_agents' => ['nobody']])->assertHasErrors();
    mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'concrete_agents' => ['unknown-agent']])->assertHasErrors();
    mcpTool(CreateVirtualServerVersionTool::class, ['slug' => 'desk'])->assertHasErrors();
    mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 0])->assertHasErrors();

    // Cortex's own management tools are never offered, even when registered.
    app(ToolRegistry::class)->register('manage', CortexServer::TOOLS[0]);

    mcpTool(CreateVirtualServerTool::class, ['name' => 'Front', 'slug' => 'front', 'tools' => ['manage']])->assertHasErrors();

    expect(vstState())->toBe($before);
});

it('creates the next version, publishes any version, and shows and lists them', function (): void {
    vstServer(null, 'desk', 'Desk');

    mcpTool(ListVirtualServerVersionsTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertStructuredContentPath('data.*.version', [1]);

    mcpTool(CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'Desk v2'])
        ->assertOk()
        ->assertStructuredContentPath('data.version', 2)
        ->assertStructuredContentPath('data.content', 'Desk v2');

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertStructuredContentPath('data.published_version', 1);

    mcpTool(CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'Desk v3', 'publish' => true])
        ->assertOk()
        ->assertStructuredContentPath('data.version', 3);

    mcpTool(ShowVirtualServerTool::class, ['slug' => 'desk'])->assertStructuredContentPath('data.published_version', 3);

    // An older version can be published again (D-108).
    mcpTool(PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1])
        ->assertOk()
        ->assertStructuredContentPath('data.published_version', 1);

    mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])
        ->assertOk()
        ->assertStructuredContentPath('data.content', 'Desk v2');

    mcpTool(ListVirtualServerVersionsTool::class, ['slug' => 'desk'])
        ->assertOk()
        ->assertStructuredContentPath('data.*.version', [3, 2, 1])
        ->assertStructuredContentPath('meta.total', 3);

    expect(vstOutcome(mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 9])))->toBe('not found');
});

it('answers Not found. for a version only another server has, on show and publish, leaving the server unchanged', function (): void {
    $desk = vstServer(null, 'desk', 'Desk');
    $other = vstServer(null, 'other', 'Other');
    $other->versions()->create(['version' => 2, 'content' => 'Other v2']);
    $before = vstState();

    expect(vstOutcome(mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])))->toBe('not found')
        ->and(vstOutcome(mcpTool(PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 2])))->toBe('not found')
        ->and(vstState())->toBe($before)
        ->and($desk->refresh()->publishedVersion?->version)->toBe(1);
});

it('refuses a version create or publish on a server the caller may view but not update', function (): void {
    $member = UserFactory::new()->create();
    $this->permissions->grant($member, 'cortex.virtual-servers.view');
    signInToApi($member);
    vstServer(null, 'desk');
    $before = vstState();

    expect(vstOutcome(mcpTool(CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'v2'])))->toBe('refused')
        ->and(vstOutcome(mcpTool(PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1])))->toBe('refused')
        ->and(vstOutcome(mcpTool(ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1])))->toBe('ok')
        ->and(vstState())->toBe($before);
});

it('answers a guest and a signed-in caller without the ability Unauthorized. on every tool, changing nothing', function (string $tool, array $input, bool $guest): void {
    vstServer(null, 'desk', 'Desk');
    $before = vstState();

    if ($guest) {
        signOutOfApi();
    } else {
        signInToApi(UserFactory::new()->create());
    }

    expect(vstOutcome(mcpTool($tool, $input)))->toBe('refused')
        ->and(vstState())->toBe($before);
})->with([
    'list' => [ListVirtualServersTool::class, []],
    'create' => [CreateVirtualServerTool::class, ['name' => 'New', 'slug' => 'new']],
    'show' => [ShowVirtualServerTool::class, ['slug' => 'desk']],
    'update' => [UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Renamed']],
    'delete' => [DeleteVirtualServerTool::class, ['slug' => 'desk']],
    'versions.list' => [ListVirtualServerVersionsTool::class, ['slug' => 'desk']],
    'versions.create' => [CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'v2']],
    'versions.show' => [ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1]],
    'versions.publish' => [PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1]],
])->with(['guest' => [true], 'signed in' => [false]]);

it('asks the matching cortex.virtual-servers ability of each tool', function (string $tool, array $input, string $ability): void {
    $member = UserFactory::new()->create();
    $this->permissions->grant($member, 'cortex.virtual-servers.'.$ability);
    signInToApi($member);
    vstServer(null, 'desk');

    expect(vstOutcome(mcpTool($tool, $input)))->toBe('ok');
})->with([
    'list' => [ListVirtualServersTool::class, [], 'view'],
    'create' => [CreateVirtualServerTool::class, ['name' => 'New', 'slug' => 'new'], 'create'],
    'show' => [ShowVirtualServerTool::class, ['slug' => 'desk'], 'view'],
    'update' => [UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Renamed'], 'update'],
    'delete' => [DeleteVirtualServerTool::class, ['slug' => 'desk'], 'delete'],
    'versions.list' => [ListVirtualServerVersionsTool::class, ['slug' => 'desk'], 'view'],
    'versions.create' => [CreateVirtualServerVersionTool::class, ['slug' => 'desk', 'content' => 'v2'], 'update'],
    'versions.show' => [ShowVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1], 'view'],
    'versions.publish' => [PublishVirtualServerVersionTool::class, ['slug' => 'desk', 'version' => 1], 'update'],
]);

it('creates a server for an owner, with the slug unique within that owner (AC 6)', function (): void {
    vstServer(null, 'desk');
    $input = ['name' => 'Desk', 'slug' => 'desk'];

    mcpTool(CreateVirtualServerTool::class, [...$input, ...vstPair($this->ownerA)])
        ->assertOk()
        ->assertStructuredContentPath('data.owner_type', $this->ownerA->getMorphClass())
        ->assertStructuredContentPath('data.owner_id', (string) $this->ownerA->getKey());

    expect(vstOutcome(mcpTool(CreateVirtualServerTool::class, [...$input, ...vstPair($this->ownerB)])))->toBe('ok')
        ->and(vstOutcome(mcpTool(CreateVirtualServerTool::class, [...$input, ...vstPair($this->ownerA)])))->toBe('invalid')
        ->and(vstOutcome(mcpTool(CreateVirtualServerTool::class, $input)))->toBe('invalid');

    $keys = VirtualServerModel::query()->where('slug', 'desk')->pluck('owner_key')->sort()->values()->all();
    $expected = collect(['', Owners::keyFor($this->ownerA), Owners::keyFor($this->ownerB)])->sort()->values()->all();

    expect($keys)->toBe($expected);
});

it('takes the owner by its route key or its key and stores its key', function (): void {
    $organization = Organization::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    mcpTool(CreateVirtualServerTool::class, ['name' => 'Desk', 'slug' => 'desk', 'owner_type' => Organization::class, 'owner_id' => 'initech'])
        ->assertOk()
        ->assertStructuredContentPath('data.owner_id', (string) $organization->getKey());

    expect(VirtualServerModel::query()->sole()->owner_key)->toBe(Owners::keyFor($organization));
});

it('lists an owned server\'s agents of its owner and unowned ones, refusing another owner\'s', function (): void {
    VirtualAgentModel::factory()->published()->ownedBy($this->ownerA)->create(['slug' => 'acme-helper']);
    VirtualAgentModel::factory()->published()->create(['slug' => 'shared-helper']);
    VirtualAgentModel::factory()->published()->ownedBy($this->ownerB)->create(['slug' => 'globex-helper']);

    mcpTool(CreateVirtualServerTool::class, ['name' => 'Desk', 'slug' => 'desk', 'virtual_agents' => ['acme-helper', 'shared-helper'], ...vstPair($this->ownerA)])
        ->assertOk()
        ->assertStructuredContentPath('data.virtual_agents', ['acme-helper', 'shared-helper']);

    expect(vstOutcome(mcpTool(CreateVirtualServerTool::class, ['name' => 'Other', 'slug' => 'other', 'virtual_agents' => ['globex-helper'], ...vstPair($this->ownerA)])))->toBe('invalid')
        ->and(vstOutcome(mcpTool(CreateVirtualServerTool::class, ['name' => 'Other', 'slug' => 'other', 'virtual_agents' => ['acme-helper']])))->toBe('invalid');
});

it('lists the owner\'s servers with the pair and the unowned ones without it (AC 6)', function (): void {
    vstServer(null, 'shared');
    vstServer($this->ownerA, 'alpha');
    vstServer($this->ownerB, 'beta');

    expect(vstListed(mcpTool(ListVirtualServersTool::class)->assertOk()))->toBe(['shared@'])
        ->and(vstListed(mcpTool(ListVirtualServersTool::class, vstPair($this->ownerA))->assertOk()))->toBe(['alpha@'.Owners::keyFor($this->ownerA)])
        ->and(vstListed(mcpTool(ListVirtualServersTool::class, vstPair($this->ownerB))->assertOk()))->toBe(['beta@'.Owners::keyFor($this->ownerB)]);

    $empty = OwnerModel::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    mcpTool(ListVirtualServersTool::class, vstPair($empty))
        ->assertOk()
        ->assertStructuredContentPath('data', []);
});

describe('the owner pair on every slug-taking tool (AC 6)', function (): void {
    beforeEach(function (): void {
        $this->owned = vstServer($this->ownerA, 'desk', 'Owned desk');
        $this->unowned = vstServer(null, 'desk', 'Shared desk');
        vstServer($this->ownerB, 'globex-desk', 'Globex desk');
    });

    it('reaches the server of the owner named, or the unowned one without a pair', function (string $name): void {
        foreach ([[vstPair($this->ownerA), $this->owned, $this->unowned], [[], $this->unowned, $this->owned]] as [$pair, $reached, $other]) {
            $before = $other->refresh()->only(['name', 'description', 'published_version_id']);
            $count = $other->versions()->count();

            $response = vstCall($name, 'desk', $pair);

            expect(vstOutcome($response))->toBe('ok', $name);

            if ($name === 'show') {
                expect(vstContent($response)['data']['id'] ?? null)->toBe((string) $reached->getKey());
            }

            // The other server is left alone.
            expect(VirtualServerModel::query()->whereKey($other->getKey())->exists())->toBeTrue()
                ->and($other->refresh()->only(['name', 'description', 'published_version_id']))->toBe($before)
                ->and($other->versions()->count())->toBe($count);

            if ($name === 'delete') {
                break;
            }
        }
    })->with(array_keys(vstSlugTools()));

    it('answers a validation error for a malformed pair', function (string $name, array $pair): void {
        $before = vstState();

        expect(vstOutcome(vstCall($name, 'desk', $pair)))->toBe('invalid')
            ->and(vstState())->toBe($before);
    })->with(array_keys(vstSlugTools()))->with([
        'type without id' => [['owner_type' => OwnerModel::class]],
        'id without type' => [['owner_id' => '01JABCDEFGHJKMNPQRSTVWXYZ0']],
        'unknown type' => [['owner_type' => 'NotAModel', 'owner_id' => '1']],
        'id over its maximum' => [['owner_type' => OwnerModel::class, 'owner_id' => str_repeat('x', Owners::ID_LENGTH + 1)]],
    ]);

    it('answers Unauthorized. for an owner that does not exist', function (string $name): void {
        $before = vstState();

        expect(vstOutcome(vstCall($name, 'desk', ['owner_type' => OwnerModel::class, 'owner_id' => (string) Str::ulid()])))->toBe('refused')
            ->and(vstState())->toBe($before);
    })->with(array_keys(vstSlugTools()));

    it('answers Unauthorized. for an owner the caller may not reach, whether it has the slug or not', function (string $name): void {
        $member = UserFactory::new()->create();

        foreach (['view', 'create', 'update', 'delete'] as $ability) {
            $this->permissions->grant($member, 'cortex.virtual-servers.'.$ability, $this->ownerA);
        }

        signInToApi($member);
        $before = vstState();

        expect(vstOutcome(vstCall($name, 'globex-desk', vstPair($this->ownerB))))->toBe('refused')
            ->and(vstOutcome(vstCall($name, 'nope', vstPair($this->ownerB))))->toBe('refused')
            ->and(vstState())->toBe($before);

        // The scoped grants reach the owner they name.
        expect(vstOutcome(vstCall($name, 'desk', vstPair($this->ownerA))))->toBe('ok');
    })->with(array_keys(vstSlugTools()));

    it('answers Not found. for an owner the caller may reach without a server of that slug', function (string $name): void {
        $before = vstState();

        expect(vstOutcome(vstCall($name, 'desk', vstPair($this->ownerB))))->toBe('not found')
            ->and(vstOutcome(vstCall($name, 'globex-desk')))->toBe('not found')
            ->and(vstState())->toBe($before);
    })->with(array_keys(vstSlugTools()));
});

it('applies the pair rules to the list and to create (AC 6)', function (): void {
    $list = fn (array $input): McpResponse => mcpTool(ListVirtualServersTool::class, $input);
    $create = fn (array $pair): McpResponse => mcpTool(CreateVirtualServerTool::class, ['name' => 'Desk', 'slug' => 'desk', ...$pair]);
    $missing = ['owner_type' => OwnerModel::class, 'owner_id' => (string) Str::ulid()];

    expect(vstOutcome($list(['owner_type' => OwnerModel::class])))->toBe('invalid')
        ->and(vstOutcome($create(['owner_type' => 'NotAModel', 'owner_id' => '1'])))->toBe('invalid')
        ->and(vstOutcome($list($missing)))->toBe('refused')
        ->and(vstOutcome($create($missing)))->toBe('refused');

    $member = UserFactory::new()->create();
    $this->permissions->grant($member, 'cortex.virtual-servers.view', $this->ownerA);
    $this->permissions->grant($member, 'cortex.virtual-servers.create', $this->ownerA);
    signInToApi($member);

    expect(vstOutcome($list(vstPair($this->ownerB))))->toBe('refused')
        ->and(vstOutcome($create(vstPair($this->ownerB))))->toBe('refused')
        ->and(vstOutcome($list([])))->toBe('refused')
        ->and(vstOutcome($create([])))->toBe('refused')
        ->and(vstOutcome($list(vstPair($this->ownerA))))->toBe('ok')
        ->and(vstOutcome($create(vstPair($this->ownerA))))->toBe('ok')
        ->and(VirtualServerModel::query()->sole()->owner_key)->toBe(Owners::keyFor($this->ownerA));
});

describe('all_owners (AC 6)', function (): void {
    beforeEach(function (): void {
        vstServer(null, 'shared');
        vstServer($this->ownerA, 'alpha');
        vstServer($this->ownerB, 'beta');
    });

    it('refuses a guest', function (): void {
        signOutOfApi();

        expect(vstOutcome(mcpTool(ListVirtualServersTool::class, ['all_owners' => true])))->toBe('refused');
    });

    it('refuses a caller without the global view ability, even with a scoped one', function (): void {
        $member = UserFactory::new()->create();
        $this->permissions->grant($member, 'cortex.virtual-servers.view', $this->ownerA);
        signInToApi($member);

        expect(vstOutcome(mcpTool(ListVirtualServersTool::class, ['all_owners' => true])))->toBe('refused');
    });

    it('lists every owner\'s servers and the unowned ones for a caller with the global view ability', function (): void {
        expect(vstListed(mcpTool(ListVirtualServersTool::class, ['all_owners' => true])->assertOk()))
            ->toBe(['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB), 'shared@'])
            ->and(vstListed(mcpTool(ListVirtualServersTool::class, ['all_owners' => false])->assertOk()))->toBe(['shared@']);
    });

    it('refuses a value that is not a boolean, and an owner_id beside it', function (): void {
        expect(vstOutcome(mcpTool(ListVirtualServersTool::class, ['all_owners' => 'maybe'])))->toBe('invalid')
            ->and(vstOutcome(mcpTool(ListVirtualServersTool::class, ['all_owners' => true, ...vstPair($this->ownerA)])))->toBe('invalid');
    });

    it('filters by owner_type alone, and answers an empty page for a type no server has', function (): void {
        expect(vstListed(mcpTool(ListVirtualServersTool::class, ['all_owners' => true, 'owner_type' => OwnerModel::class])->assertOk()))
            ->toBe(['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB)]);

        mcpTool(ListVirtualServersTool::class, ['all_owners' => true, 'owner_type' => Organization::class])
            ->assertOk()
            ->assertStructuredContentPath('data', []);
    });
});

it('takes the owner on update as a lookup key only, never a change of owner', function (): void {
    $server = vstServer($this->ownerA, 'desk', 'Desk');
    vstServer(null, 'shared', 'Shared');

    mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Renamed', ...vstPair($this->ownerA)])
        ->assertOk()
        ->assertStructuredContentPath('data.name', 'Renamed')
        ->assertStructuredContentPath('data.owner_id', (string) $this->ownerA->getKey());

    expect(vstOutcome(mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Moved', ...vstPair($this->ownerB)])))->toBe('not found')
        ->and(vstOutcome(mcpTool(UpdateVirtualServerTool::class, ['slug' => 'desk', 'name' => 'Moved'])))->toBe('not found')
        ->and(vstOutcome(mcpTool(UpdateVirtualServerTool::class, ['slug' => 'shared', 'name' => 'Moved', ...vstPair($this->ownerA)])))->toBe('not found');

    $server->refresh();

    expect($server->name)->toBe('Renamed')
        ->and($server->owner_key)->toBe(Owners::keyFor($this->ownerA))
        ->and(VirtualServerModel::query()->where('name', 'Moved')->exists())->toBeFalse();
});
