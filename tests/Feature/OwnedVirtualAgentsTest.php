<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse as HttpResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListRunnableAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\SearchAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\Organization;
use Workbench\Database\Factories\UserFactory;

/*
 * Owned virtual agents over the JSON API and MCP (AC 5, 6, 7, 9, 10): an
 * owner-scoped create and slug, the list, search and runnable agents of one
 * owner or of none, `all_owners` with its rule table, the stable ordering,
 * the resource's owner fields, and the owner as a lookup key only on update.
 *
 * The admin holds every `cortex.virtual-agents.*` ability globally, which
 * counts for every owner (D-015). The owner model has no policy, so its own
 * rule never lets anyone in: a scoped grant is the only other way in.
 */

beforeEach(function (): void {
    $this->permissions = FakePermissions::install();
    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);
    $this->admin = UserFactory::new()->create();

    foreach (['virtual-agents.view', 'virtual-agents.create', 'virtual-agents.update', 'virtual-agents.delete', 'virtual-agents.run', 'concrete-agents.view', 'concrete-agents.run', 'settings.view'] as $ability) {
        $this->permissions->grant($this->admin, 'cortex.'.$ability);
    }

    signInToApi($this->admin);
});

afterEach(function (): void {
    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share: make them unique.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * @return array{owner_type: string, owner_id: string}
 */
function ovaPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

function ovaAgent(?OwnerModel $owner, string $slug, string $name = 'Agent'): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug, 'name' => $name]);
}

/**
 * The structured content of a tool's answer.
 *
 * @return array<string, mixed>|null
 */
function ovaMcpContent(McpResponse $response): ?array
{
    return (fn (): ?array => $this->structuredContent())->call($response);
}

/**
 * The answer's outcome: `ok`, `refused` (401/403, MCP `Unauthorized.`),
 * `not found` (404, MCP `Not found.`) or `invalid` (422, a validation error).
 */
function ovaOutcome(HttpResponse|McpResponse $response): string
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
        default => 'invalid',
    };
}

/**
 * The slug and owner of each listed agent, in order.
 *
 * @param  array<string, mixed>|null  $payload
 * @return list<string>
 */
function ovaListed(?array $payload): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $payload['data'] ?? [];

    return array_map(
        fn (array $row): string => $row['slug'].'@'.Owners::key($row['owner_type'] ?? null, $row['owner_id'] ?? null),
        $rows,
    );
}

function ovaListHttp(array $query = []): HttpResponse
{
    return test()->getJson(route('cortex.virtual-agents.index', $query));
}

it('creates an agent for an owner, with the slug unique within that owner, over http (AC 5)', function (): void {
    ovaAgent(null, 'reviewer');
    $body = ['name' => 'Reviewer', 'slug' => 'reviewer', 'instructions' => 'Review.'];

    $this->postJson(route('cortex.virtual-agents.store'), [...$body, ...ovaPair($this->ownerA)])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'reviewer')
        ->assertJsonPath('data.owner_type', OwnerModel::class)
        ->assertJsonPath('data.owner_id', (string) $this->ownerA->getKey());

    $this->postJson(route('cortex.virtual-agents.store'), [...$body, ...ovaPair($this->ownerB)])->assertCreated();

    $this->postJson(route('cortex.virtual-agents.store'), [...$body, ...ovaPair($this->ownerA)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    $this->postJson(route('cortex.virtual-agents.store'), $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    $keys = VirtualAgentModel::query()->where('slug', 'reviewer')->pluck('owner_key')->all();
    sort($keys, SORT_STRING);
    $expected = ['', Owners::keyFor($this->ownerA), Owners::keyFor($this->ownerB)];
    sort($expected, SORT_STRING);

    expect($keys)->toBe($expected);
});

it('creates an agent for an owner, with the slug unique within that owner, over mcp (AC 5)', function (): void {
    ovaAgent(null, 'reviewer');
    $arguments = ['name' => 'Reviewer', 'slug' => 'reviewer', 'instructions' => 'Review.', ...ovaPair($this->ownerA)];

    $content = ovaMcpContent(mcpTool(CreateVirtualAgentTool::class, $arguments)->assertOk());

    expect($content['data']['owner_type'] ?? null)->toBe(OwnerModel::class)
        ->and($content['data']['owner_id'] ?? null)->toBe((string) $this->ownerA->getKey());

    expect(ovaOutcome(mcpTool(CreateVirtualAgentTool::class, $arguments)))->toBe('invalid')
        ->and(VirtualAgentModel::query()->where('slug', 'reviewer')->count())->toBe(2);
});

it('takes the owner by its route key or its key and stores its key', function (): void {
    $organization = Organization::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    $this->postJson(route('cortex.virtual-agents.store'), [
        'name' => 'Reviewer', 'slug' => 'reviewer', 'instructions' => 'Review.',
        'owner_type' => Organization::class, 'owner_id' => 'initech',
    ])->assertCreated()->assertJsonPath('data.owner_id', (string) $organization->getKey());

    expect(VirtualAgentModel::query()->sole()->owner_key)->toBe(Owners::keyFor($organization));
});

it('lists the owner\'s agents with the pair and the unowned ones without it, over http and mcp (AC 6)', function (): void {
    ovaAgent(null, 'shared');
    ovaAgent($this->ownerA, 'alpha');
    ovaAgent($this->ownerB, 'beta');

    expect(ovaListed(ovaListHttp()->assertOk()->json()))->toBe(['shared@'])
        ->and(ovaListed(ovaListHttp(ovaPair($this->ownerA))->assertOk()->json()))->toBe(['alpha@'.Owners::keyFor($this->ownerA)])
        ->and(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class)->assertOk())))->toBe(['shared@'])
        ->and(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ovaPair($this->ownerB))->assertOk())))->toBe(['beta@'.Owners::keyFor($this->ownerB)]);
});

it('searches and lists runnable agents of the owner or of none, with concrete agents either way (AC 6)', function (): void {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
    ovaAgent(null, 'shared', 'Shared agent');
    ovaAgent($this->ownerA, 'alpha', 'Alpha agent');
    ovaAgent($this->ownerB, 'beta', 'Beta agent');

    $concrete = ['type' => 'concrete_agent', 'key' => 'echo-agent', 'name' => 'echo-agent'];
    $shared = ['type' => 'virtual_agent', 'key' => 'shared', 'name' => 'Shared agent'];
    $alpha = ['type' => 'virtual_agent', 'key' => 'alpha', 'name' => 'Alpha agent', ...ovaPair($this->ownerA)];

    $this->getJson(route('cortex.search.index', ['q' => 'agent']))->assertOk()->assertExactJson(['data' => [$shared, $concrete]]);
    $this->getJson(route('cortex.search.index', ['q' => 'agent', ...ovaPair($this->ownerA)]))->assertOk()->assertExactJson(['data' => [$alpha, $concrete]]);
    $this->getJson(route('cortex.runnable-agents.index'))->assertOk()->assertExactJson(['data' => [$shared, $concrete]]);
    $this->getJson(route('cortex.runnable-agents.index', ovaPair($this->ownerA)))->assertOk()->assertExactJson(['data' => [$alpha, $concrete]]);

    mcpTool(SearchAgentsTool::class, ['q' => 'agent'])->assertOk()->assertStructuredContent(['data' => [$shared, $concrete]]);
    mcpTool(SearchAgentsTool::class, ['q' => 'agent', ...ovaPair($this->ownerA)])->assertOk()->assertStructuredContent(['data' => [$alpha, $concrete]]);
    mcpTool(ListRunnableAgentsTool::class)->assertOk()->assertStructuredContent(['data' => [$shared, $concrete]]);
    mcpTool(ListRunnableAgentsTool::class, ovaPair($this->ownerA))->assertOk()->assertStructuredContent(['data' => [$alpha, $concrete]]);
});

describe('all_owners (AC 7)', function (): void {
    beforeEach(function (): void {
        ovaAgent(null, 'shared');
        ovaAgent($this->ownerA, 'alpha');
        ovaAgent($this->ownerB, 'beta');
    });

    it('answers a guest 401 over http and Unauthorized. over mcp', function (): void {
        signOutOfApi();

        ovaListHttp(['all_owners' => 'true'])->assertUnauthorized();

        expect(ovaOutcome(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true])))->toBe('refused');
    });

    it('refuses a caller without the global view ability, even with a scoped one', function (): void {
        $member = UserFactory::new()->create();
        $this->permissions->grant($member, 'cortex.virtual-agents.view', $this->ownerA);
        signInToApi($member);

        ovaListHttp(['all_owners' => 'true'])->assertForbidden();

        expect(ovaOutcome(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true])))->toBe('refused');
    });

    it('lists every owner\'s agents and the unowned ones for a caller with the global view ability', function (): void {
        $expected = ['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB), 'shared@'];

        expect(ovaListed(ovaListHttp(['all_owners' => 'true'])->assertOk()->json()))->toBe($expected)
            ->and(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true])->assertOk())))->toBe($expected);

        // false is the default: the unowned agents only.
        expect(ovaListed(ovaListHttp(['all_owners' => 'false'])->assertOk()->json()))->toBe(['shared@'])
            ->and(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => false])->assertOk())))->toBe(['shared@']);
    });

    it('refuses a value that is not a boolean with a validation error', function (): void {
        ovaListHttp(['all_owners' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('all_owners');

        expect(ovaOutcome(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => 'maybe'])))->toBe('invalid');
    });

    it('refuses all_owners together with an owner_id with a validation error', function (): void {
        ovaListHttp(['all_owners' => 'true', ...ovaPair($this->ownerA)])->assertUnprocessable()->assertJsonValidationErrors('owner_id');

        expect(ovaOutcome(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true, ...ovaPair($this->ownerA)])))->toBe('invalid');
    });

    it('filters by owner_type alone, and answers an empty page for a type no agent has', function (): void {
        $expected = ['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB)];

        expect(ovaListed(ovaListHttp(['all_owners' => 'true', 'owner_type' => OwnerModel::class])->assertOk()->json()))->toBe($expected)
            ->and(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true, 'owner_type' => OwnerModel::class])->assertOk())))->toBe($expected);

        ovaListHttp(['all_owners' => 'true', 'owner_type' => Organization::class])
            ->assertOk()
            ->assertJsonPath('data', []);

        expect(ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true, 'owner_type' => Organization::class])->assertOk())))->toBe([]);
    });
});

it('orders by slug then owner, so paging one at a time skips and repeats no agent (AC 7)', function (): void {
    $ownerC = OwnerModel::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    foreach ([null, $this->ownerA, $this->ownerB, $ownerC] as $owner) {
        ovaAgent($owner, 'reviewer');
    }

    ovaAgent(null, 'auditor');

    $expected = array_map(fn (string $key): string => 'reviewer@'.$key, [Owners::keyFor($this->ownerA), Owners::keyFor($this->ownerB), Owners::keyFor($ownerC)]);
    sort($expected, SORT_STRING);
    $expected = ['auditor@', 'reviewer@', ...$expected];

    $http = [];
    $mcp = [];

    foreach (range(1, 6) as $page) {
        $http = [...$http, ...ovaListed(ovaListHttp(['all_owners' => 'true', 'per_page' => 1, 'page' => $page])->assertOk()->json())];
        $mcp = [...$mcp, ...ovaListed(ovaMcpContent(mcpTool(ListVirtualAgentsTool::class, ['all_owners' => true, 'per_page' => 1, 'page' => $page])->assertOk()))];
    }

    expect($http)->toBe($expected)
        ->and($mcp)->toBe($expected);
});

it('gives each agent its owner_type and owner_id, null when it has none (AC 9)', function (): void {
    ovaAgent(null, 'shared');
    ovaAgent($this->ownerA, 'alpha');

    $this->getJson(route('cortex.virtual-agents.show', 'shared'))
        ->assertOk()
        ->assertJsonPath('data.owner_type', null)
        ->assertJsonPath('data.owner_id', null)
        ->assertJsonStructure(['data' => ['owner_type', 'owner_id']]);

    $this->getJson(route('cortex.virtual-agents.show', ['agent' => 'alpha', ...ovaPair($this->ownerA)]))
        ->assertOk()
        ->assertJsonPath('data.owner_type', OwnerModel::class)
        ->assertJsonPath('data.owner_id', (string) $this->ownerA->getKey());

    $content = ovaMcpContent(mcpTool(ShowVirtualAgentTool::class, ['slug' => 'shared'])->assertOk());

    expect($content['data'])->toHaveKey('owner_type')
        ->and($content['data']['owner_type'])->toBeNull()
        ->and($content['data']['owner_id'])->toBeNull();
});

it('declares the owner fields required and nullable in the resource schema (AC 9)', function (): void {
    /** @var array<string, mixed> $output */
    $output = app(ShowVirtualAgentTool::class)->toArray()['outputSchema'];
    $data = $output['properties']['data'];

    expect($data['required'])->toContain('owner_type', 'owner_id')
        ->and((array) $data['properties']['owner_type']['type'])->toContain('string', 'null')
        ->and((array) $data['properties']['owner_id']['type'])->toContain('string', 'null');
});

it('takes the owner on update as a lookup key only, never a change of owner (AC 10)', function (): void {
    $agent = ovaAgent($this->ownerA, 'reviewer', 'Reviewer');
    ovaAgent(null, 'shared', 'Shared');

    // The matching pair, in the body: the agent is updated and keeps its owner.
    $this->patchJson(route('cortex.virtual-agents.update', 'reviewer'), ['name' => 'Renamed', ...ovaPair($this->ownerA)])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.owner_id', (string) $this->ownerA->getKey());

    // The matching pair, in the query: the same.
    $this->patchJson(route('cortex.virtual-agents.update', ['agent' => 'reviewer', ...ovaPair($this->ownerA)]), ['description' => 'From the query.'])
        ->assertOk()
        ->assertJsonPath('data.description', 'From the query.');

    // Another owner's pair, or none, never moves it: 404.
    $this->patchJson(route('cortex.virtual-agents.update', 'reviewer'), ['name' => 'Moved', ...ovaPair($this->ownerB)])->assertNotFound();
    $this->patchJson(route('cortex.virtual-agents.update', 'reviewer'), ['name' => 'Moved'])->assertNotFound();
    $this->patchJson(route('cortex.virtual-agents.update', 'shared'), ['name' => 'Moved', ...ovaPair($this->ownerA)])->assertNotFound();

    expect(ovaOutcome(mcpTool(UpdateVirtualAgentTool::class, ['slug' => 'reviewer', 'name' => 'Moved', ...ovaPair($this->ownerB)])))->toBe('not found')
        ->and(ovaOutcome(mcpTool(UpdateVirtualAgentTool::class, ['slug' => 'reviewer', 'name' => 'Moved'])))->toBe('not found');

    $agent->refresh();

    expect($agent->name)->toBe('Renamed')
        ->and($agent->owner_key)->toBe(Owners::keyFor($this->ownerA))
        ->and(VirtualAgentModel::query()->where('slug', 'shared')->sole()->owner_key)->toBe('')
        ->and(VirtualAgentModel::query()->where('name', 'Moved')->exists())->toBeFalse();
});
