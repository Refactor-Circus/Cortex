<?php

declare(strict_types=1);

use Illuminate\Contracts\JsonSchema\JsonSchema as JsonSchemaContract;
use Illuminate\JsonSchema\JsonSchema;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;

/*
 * The virtual server resources (AC 8): both declare `schema()`; the server
 * carries its owner pair, its published version number, its three lists and
 * `missing`, always present, naming the stale entries of each list (D-016):
 * tools no longer offered to agents, virtual agents deleted since (by id),
 * concrete agents no longer registered.
 */

beforeEach(function (): void {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

/**
 * A resource's declared schema, as JSON Schema.
 *
 * @param  class-string<VirtualServerResource|VirtualServerVersionResource>  $resource
 * @return array<string, mixed>
 */
function vsrSchema(string $resource): array
{
    return JsonSchema::object(fn (JsonSchemaContract $schema): array => $resource::schema($schema))->toArray();
}

/**
 * @return array<string, mixed>
 */
function vsrResolve(VirtualServerResource|VirtualServerVersionResource $resource): array
{
    /** @var array<string, mixed> */
    return json_decode((string) json_encode($resource->resolve(request())), true);
}

it('declares every field of a server, with missing and its three lists always present', function (): void {
    $schema = vsrSchema(VirtualServerResource::class);

    expect($schema['required'])->toEqualCanonicalizing([
        'id', 'name', 'slug', 'owner_type', 'owner_id', 'description', 'published_version',
        'tools', 'virtual_agents', 'concrete_agents', 'missing', 'created_at', 'updated_at',
    ])
        ->and($schema['properties']['missing']['required'])->toEqualCanonicalizing(['tools', 'virtual_agents', 'concrete_agents'])
        ->and($schema['properties']['published_version']['type'])->toEqualCanonicalizing(['integer', 'null'])
        ->and($schema['properties']['owner_type']['type'])->toEqualCanonicalizing(['string', 'null']);
});

it('declares every field of a version', function (): void {
    $schema = vsrSchema(VirtualServerVersionResource::class);

    expect($schema['required'])->toEqualCanonicalizing(['version', 'content', 'created_at'])
        ->and(array_keys($schema['properties']))->toBe(['version', 'content', 'created_at']);
});

it('shows an unpublished server with empty lists and nothing missing', function (): void {
    $server = VirtualServerModel::factory()->create(['slug' => 'desk']);

    $data = vsrResolve(new VirtualServerResource($server->load(['publishedVersion', 'virtualAgents'])));

    expect(array_keys($data))->toEqualCanonicalizing(array_keys(vsrSchema(VirtualServerResource::class)['properties']))
        ->and($data['id'])->toBe((string) $server->getKey())
        ->and($data['slug'])->toBe('desk')
        ->and($data['owner_type'])->toBeNull()
        ->and($data['owner_id'])->toBeNull()
        ->and($data['published_version'])->toBeNull()
        ->and($data['tools'])->toBe([])
        ->and($data['virtual_agents'])->toBe([])
        ->and($data['concrete_agents'])->toBe([])
        ->and($data['missing'])->toBe(['tools' => [], 'virtual_agents' => [], 'concrete_agents' => []]);
});

it('shows an owned server\'s owner pair, published version and lists', function (): void {
    $owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $server = VirtualServerModel::factory()->ownedBy($owner)->published('Serve.')->create([
        'tools' => ['echo'],
        'concrete_agents' => ['echo-agent'],
    ]);
    $server->virtualAgents()->attach(VirtualAgentModel::factory()->create(['slug' => 'helper']));

    $data = vsrResolve(new VirtualServerResource($server->refresh()->load(['publishedVersion', 'virtualAgents'])));

    expect($data['owner_type'])->toBe($owner->getMorphClass())
        ->and($data['owner_id'])->toBe((string) $owner->getKey())
        ->and($data['published_version'])->toBe(1)
        ->and($data['tools'])->toBe(['echo'])
        ->and($data['virtual_agents'])->toBe(['helper'])
        ->and($data['concrete_agents'])->toBe(['echo-agent'])
        ->and($data['missing'])->toBe(['tools' => [], 'virtual_agents' => [], 'concrete_agents' => []]);
});

it('names the stale entries of each list as missing', function (): void {
    app(ToolRegistry::class)->register('manage', CortexServer::TOOLS[0]);
    $server = VirtualServerModel::factory()->create([
        'tools' => ['echo', 'gone-tool', 'manage'],
        'concrete_agents' => ['echo-agent', 'gone-agent'],
    ]);
    $kept = VirtualAgentModel::factory()->create(['slug' => 'helper']);
    $gone = VirtualAgentModel::factory()->create(['slug' => 'retired']);
    $server->virtualAgents()->attach([$kept->getKey(), $gone->getKey()]);
    $gone->delete();

    $data = vsrResolve(new VirtualServerResource($server->refresh()->load(['publishedVersion', 'virtualAgents'])));

    expect($data['tools'])->toBe(['echo', 'gone-tool', 'manage'])
        ->and($data['virtual_agents'])->toBe(['helper'])
        ->and($data['concrete_agents'])->toBe(['echo-agent', 'gone-agent'])
        ->and($data['missing'])->toBe([
            'tools' => ['gone-tool', 'manage'],
            'virtual_agents' => [(string) $gone->getKey()],
            'concrete_agents' => ['gone-agent'],
        ]);
});

it('shows a version', function (): void {
    $server = VirtualServerModel::factory()->published('Serve.')->create();

    $data = vsrResolve(new VirtualServerVersionResource($server->versions()->firstOrFail()));

    expect($data['version'])->toBe(1)
        ->and($data['content'])->toBe('Serve.')
        ->and($data['created_at'])->toBeString();
});
