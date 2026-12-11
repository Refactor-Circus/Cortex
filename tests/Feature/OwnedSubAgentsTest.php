<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * Sub-agents of owned agents (AC 11, D-017): an owned agent may use its
 * owner's virtual agents, unowned ones and concrete agents, never another
 * owner's; slugs resolve within the owner first, then among unowned agents;
 * an owner's agent may not shadow an unowned sub-agent the owner's agents
 * use; and an unowned agent may use unowned and concrete agents only.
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
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

afterEach(function (): void {
    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share: make them unique.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * @return array{owner_type: string, owner_id: string}
 */
function ovaSubPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

function ovaSubAgent(?OwnerModel $owner, string $slug, string $description = 'An agent.'): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug, 'description' => $description]);
}

/**
 * The body of a new agent using the given sub-agents.
 *
 * @param  list<string>  $subAgents
 * @return array<string, mixed>
 */
function ovaSubBody(string $slug, array $subAgents, ?OwnerModel $owner = null): array
{
    return [
        'name' => ucfirst($slug),
        'slug' => $slug,
        'instructions' => 'Lead.',
        'sub_agents' => $subAgents,
        ...($owner === null ? [] : ovaSubPair($owner)),
    ];
}

/**
 * The descriptions of the virtual sub-agents a run of the agent is given.
 *
 * @return list<string>
 */
function ovaSubRunDescriptions(VirtualAgentModel $agent): array
{
    $tools = iterator_to_array(app(AgentFactory::class)->make($agent->refresh())->tools(), false);

    return array_values(array_map(
        fn (DbAgent $tool): string => $tool->description(),
        array_filter($tools, fn (mixed $tool): bool => $tool instanceof DbAgent),
    ));
}

function ovaSubMcpFailed(McpResponse $response): bool
{
    /** @var list<string> $errors */
    $errors = (fn (): array => $this->errors())->call($response);

    return $errors !== [] && ! str_contains(implode("\n", $errors), 'Unauthorized.') && ! str_contains(implode("\n", $errors), 'Not found.');
}

it('lets an owned agent use its owner\'s agents, unowned agents and concrete agents', function (): void {
    $own = ovaSubAgent($this->ownerA, 'own-helper');
    $shared = ovaSubAgent(null, 'shared-helper');

    $this->postJson(route('cortex.virtual-agents.store'), [
        ...ovaSubBody('lead', ['own-helper', 'shared-helper'], $this->ownerA),
        'concrete_sub_agents' => ['echo-agent'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.sub_agents', ['own-helper', 'shared-helper'])
        ->assertJsonPath('data.concrete_sub_agents', ['echo-agent']);

    $lead = VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'lead')->sole();

    expect($lead->subAgents->pluck('id')->map(fn (mixed $id): string => (string) $id)->sort()->values()->all())
        ->toBe(collect([$own->getKey(), $shared->getKey()])->map(fn (mixed $id): string => (string) $id)->sort()->values()->all());
});

it('refuses another owner\'s agent as a sub-agent with 422, on create and update, over http and mcp', function (): void {
    ovaSubAgent($this->ownerB, 'their-helper');
    ovaSubAgent($this->ownerA, 'lead');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('second', ['their-helper'], $this->ownerA))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sub_agents.0');

    $this->patchJson(route('cortex.virtual-agents.update', 'lead'), ['sub_agents' => ['their-helper'], ...ovaSubPair($this->ownerA)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sub_agents.0');

    expect(ovaSubMcpFailed(mcpTool(CreateVirtualAgentTool::class, ovaSubBody('second', ['their-helper'], $this->ownerA))))->toBeTrue()
        ->and(ovaSubMcpFailed(mcpTool(UpdateVirtualAgentTool::class, ['slug' => 'lead', 'sub_agents' => ['their-helper'], ...ovaSubPair($this->ownerA)])))->toBeTrue()
        ->and(VirtualAgentModel::query()->where('slug', 'second')->exists())->toBeFalse()
        ->and(VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'lead')->sole()->subAgents)->toBeEmpty();
});

it('refuses an owned agent as a sub-agent of an unowned one with 422, on create and update, over http and mcp (D-017)', function (): void {
    ovaSubAgent($this->ownerA, 'owned-helper');
    ovaSubAgent(null, 'shared-lead');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('shared-second', ['owned-helper']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sub_agents.0');

    $this->patchJson(route('cortex.virtual-agents.update', 'shared-lead'), ['sub_agents' => ['owned-helper']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sub_agents.0');

    expect(ovaSubMcpFailed(mcpTool(CreateVirtualAgentTool::class, ovaSubBody('shared-second', ['owned-helper']))))->toBeTrue()
        ->and(ovaSubMcpFailed(mcpTool(UpdateVirtualAgentTool::class, ['slug' => 'shared-lead', 'sub_agents' => ['owned-helper']])))->toBeTrue()
        ->and(VirtualAgentModel::query()->where('slug', 'shared-second')->exists())->toBeFalse()
        ->and(VirtualAgentModel::query()->ownedBy(null)->where('slug', 'shared-lead')->sole()->subAgents)->toBeEmpty();

    // Unowned and concrete agents remain open to it.
    ovaSubAgent(null, 'shared-helper');

    $this->patchJson(route('cortex.virtual-agents.update', 'shared-lead'), ['sub_agents' => ['shared-helper'], 'concrete_sub_agents' => ['echo-agent']])
        ->assertOk()
        ->assertJsonPath('data.sub_agents', ['shared-helper']);
});

it('runs with the owner\'s sub-agent over the unowned one of the same slug', function (): void {
    ovaSubAgent(null, 'helper', 'The shared helper.');
    ovaSubAgent($this->ownerA, 'helper', 'The owner\'s helper.');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('lead', ['helper'], $this->ownerA))->assertCreated();

    $lead = VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'lead')->sole();

    DbAgent::fake(fn (): string => 'Done.');

    $this->postJson(route('cortex.virtual-agents.run', 'lead'), ['input' => 'Hi', ...ovaSubPair($this->ownerA)])->assertOk();

    expect(ovaSubRunDescriptions($lead))->toBe(['The owner\'s helper.']);
});

it('runs with the unowned sub-agent when the owner has none of that slug', function (): void {
    ovaSubAgent(null, 'helper', 'The shared helper.');
    ovaSubAgent($this->ownerB, 'helper', 'Another owner\'s helper.');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('lead', ['helper'], $this->ownerA))->assertCreated();

    $lead = VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'lead')->sole();

    DbAgent::fake(fn (): string => 'Done.');

    $this->postJson(route('cortex.virtual-agents.run', 'lead'), ['input' => 'Hi', ...ovaSubPair($this->ownerA)])->assertOk();

    expect(ovaSubRunDescriptions($lead))->toBe(['The shared helper.']);
});

it('refuses with 422 an owner\'s new agent that would shadow an unowned sub-agent the owner\'s agents use, over http and mcp', function (): void {
    ovaSubAgent(null, 'helper', 'The shared helper.');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('lead', ['helper'], $this->ownerA))->assertCreated();

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('helper', [], $this->ownerA))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    expect(ovaSubMcpFailed(mcpTool(CreateVirtualAgentTool::class, ovaSubBody('helper', [], $this->ownerA))))->toBeTrue()
        ->and(VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'helper')->exists())->toBeFalse();

    // Another owner's agents use no unowned helper: it may have its own.
    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('helper', [], $this->ownerB))->assertCreated();
});

it('refuses with 422 an update naming a sub-agent slug the owner owns while its agents use the unowned one, over http and mcp', function (): void {
    ovaSubAgent(null, 'helper', 'The shared helper.');

    $this->postJson(route('cortex.virtual-agents.store'), ovaSubBody('lead', ['helper'], $this->ownerA))->assertCreated();

    // An agent of the owner with that slug, written past the API (as a
    // reassignment or a direct write could): it now shadows the shared one.
    ovaSubAgent($this->ownerA, 'helper', 'The owner\'s helper.');

    $this->patchJson(route('cortex.virtual-agents.update', 'lead'), ['sub_agents' => ['helper'], ...ovaSubPair($this->ownerA)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sub_agents.0');

    expect(ovaSubMcpFailed(mcpTool(UpdateVirtualAgentTool::class, ['slug' => 'lead', 'sub_agents' => ['helper'], ...ovaSubPair($this->ownerA)])))->toBeTrue();

    $lead = VirtualAgentModel::query()->ownedBy($this->ownerA)->where('slug', 'lead')->sole();

    expect($lead->subAgents->sole()->owner_key)->toBe('');

    // Dropping the shared link is still allowed, after which the owner's
    // agent of that slug may be used.
    $this->patchJson(route('cortex.virtual-agents.update', 'lead'), ['sub_agents' => [], ...ovaSubPair($this->ownerA)])->assertOk();
    $this->patchJson(route('cortex.virtual-agents.update', 'lead'), ['sub_agents' => ['helper'], ...ovaSubPair($this->ownerA)])->assertOk();

    expect(ovaSubRunDescriptions($lead))->toBe(['The owner\'s helper.']);
});
