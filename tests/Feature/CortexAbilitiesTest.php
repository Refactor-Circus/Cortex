<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\ListServersTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionVersionModel;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\Tool\Mcp\Tools\ListToolsTool;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\Authorization\CortexAbilities;
use RefactorCircus\Cortex\Tests\TestCase;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\FakePermissions;

/**
 * Every ability Cortex declares, with its description.
 *
 * @return array<string, string>
 */
function expectedCortexAbilities(): array
{
    return [
        'cortex.virtual-agents.view' => 'View virtual agents and their prompt versions.',
        'cortex.virtual-agents.create' => 'Create virtual agents.',
        'cortex.virtual-agents.update' => 'Edit virtual agents, and add and publish their prompt versions.',
        'cortex.virtual-agents.delete' => 'Delete virtual agents.',
        'cortex.virtual-agents.run' => 'Run virtual agents, which calls their provider and tools.',
        'cortex.concrete-agents.view' => 'View concrete agents, their overrides and prompt versions.',
        'cortex.concrete-agents.update' => "Override a concrete agent's prompt and toolset, and add and publish its prompt versions.",
        'cortex.concrete-agents.delete' => "Remove a concrete agent's override.",
        'cortex.concrete-agents.run' => 'Run concrete agents, which calls their provider and tools.',
        'cortex.tools.view' => 'View registered tools and their description overrides.',
        'cortex.tools.update' => "Override a tool's description, and add and publish its versions.",
        'cortex.tools.delete' => "Remove a tool's description override.",
        'cortex.servers.view' => 'View registered MCP servers and their instruction overrides.',
        'cortex.servers.update' => "Override an MCP server's instructions, and add and publish their versions.",
        'cortex.servers.delete' => "Remove an MCP server's instruction override.",
        'cortex.servers.manage-tools' => "Override or clear an MCP server's tool list, putting any registered tool in front of its clients.",
        'cortex.redirect-domains.view' => 'View the domains MCP clients may register OAuth redirect URIs on.',
        'cortex.redirect-domains.create' => 'Add redirect domains.',
        'cortex.redirect-domains.delete' => 'Remove redirect domains.',
        'cortex.settings.view' => "View Cortex's settings summary: providers, models and registry counts.",
        'cortex.audit.view' => "Read Cortex's whole history in the audit log.",
        'cortex.virtual-servers.view' => 'View virtual MCP servers and their instruction versions.',
        'cortex.virtual-servers.create' => 'Create virtual MCP servers.',
        'cortex.virtual-servers.update' => 'Edit virtual MCP servers, and add and publish their instruction versions.',
        'cortex.virtual-servers.delete' => 'Delete virtual MCP servers.',
        'cortex.virtual-servers.connect' => 'Connect to virtual MCP servers as an MCP client, and list and call the tools and agents they expose.',
    ];
}

/**
 * The Cortex abilities Keystone's registry grants to a default role.
 *
 * @return array<int, string>
 */
function cortexAbilitiesGrantedTo(string $role): array
{
    return array_keys(array_filter(
        app(Abilities::class)->all(),
        fn (array $ability, string $name): bool => str_starts_with($name, 'cortex.') && in_array($role, $ability['grantTo'], true),
        ARRAY_FILTER_USE_BOTH,
    ));
}

it('defines every Cortex ability in Keystone\'s abilities, with its description', function (): void {
    $cortex = array_filter(
        app(Abilities::class)->all(),
        fn (string $ability): bool => str_starts_with($ability, 'cortex.'),
        ARRAY_FILTER_USE_KEY,
    );

    expect(array_map(fn (array $ability): string => $ability['description'], $cortex))
        ->toEqualCanonicalizing(expectedCortexAbilities())
        ->and(CortexAbilities::ABILITIES)->toBe(expectedCortexAbilities());
});

it('declares the virtual server abilities, admin\'s by default and denied to every other role (AC 9)', function (): void {
    $servers = ['view', 'create', 'update', 'delete', 'connect'];

    foreach ($servers as $action) {
        $ability = 'cortex.virtual-servers.'.$action;

        expect(app(Abilities::class)->has($ability))->toBeTrue()
            ->and(CortexAbilities::grantTo($ability))->toBe(['admin']);
    }
});

it('grants admin everything but the install-wide trust settings', function (): void {
    expect(cortexAbilitiesGrantedTo('admin'))->toEqualCanonicalizing(array_values(array_diff(
        array_keys(expectedCortexAbilities()),
        ['cortex.servers.manage-tools', 'cortex.redirect-domains.create', 'cortex.redirect-domains.delete'],
    )));
});

it('grants member the agents to browse', function (): void {
    expect(cortexAbilitiesGrantedTo('member'))->toEqualCanonicalizing([
        'cortex.virtual-agents.view',
        'cortex.concrete-agents.view',
    ]);
});

it('grants no other default role', function (): void {
    $roles = [];

    foreach (array_keys(expectedCortexAbilities()) as $ability) {
        $roles = [...$roles, ...CortexAbilities::grantTo($ability)];
    }

    expect(array_values(array_unique($roles)))->toEqualCanonicalizing(['admin', 'member']);
});

/**
 * A policy check: the Gate ability and its arguments, made from a fresh
 * subject so each dataset row builds its own records.
 *
 * @return array<string, array{0: string, 1: Closure(): array<int, mixed>, 2: string}>
 */
function cortexPolicyChecks(): array
{
    $agent = fn (): VirtualAgentModel => VirtualAgentModel::factory()->published()->create();
    $override = fn (): ConcreteAgentOverrideModel => ConcreteAgentOverrideModel::factory()->create();
    $description = fn (): ToolDescriptionModel => ToolDescriptionModel::factory()->create();
    $instruction = fn (): McpInstructionModel => McpInstructionModel::factory()->create();
    $virtualServer = fn (): VirtualServerModel => VirtualServerModel::factory()->published()->create();

    return [
        'virtual agents: viewAny' => ['viewAny', fn (): array => [VirtualAgentModel::class], 'cortex.virtual-agents.view'],
        'virtual agents: view' => ['view', fn (): array => [$agent()], 'cortex.virtual-agents.view'],
        'virtual agents: create' => ['create', fn (): array => [VirtualAgentModel::class], 'cortex.virtual-agents.create'],
        'virtual agents: update' => ['update', fn (): array => [$agent()], 'cortex.virtual-agents.update'],
        'virtual agents: delete' => ['delete', fn (): array => [$agent()], 'cortex.virtual-agents.delete'],
        'virtual agents: run' => ['run', fn (): array => [$agent()], 'cortex.virtual-agents.run'],
        'prompt versions: viewAny' => ['viewAny', fn (): array => [VirtualAgentVersionModel::class, $agent()], 'cortex.virtual-agents.view'],
        'prompt versions: view' => ['view', fn (): array => [$agent()->versions()->firstOrFail()], 'cortex.virtual-agents.view'],
        'prompt versions: create' => ['create', fn (): array => [VirtualAgentVersionModel::class, $agent()], 'cortex.virtual-agents.update'],
        'prompt versions: publish' => ['publish', fn (): array => [$agent()->versions()->firstOrFail()], 'cortex.virtual-agents.update'],
        'concrete agents: viewAny' => ['viewAny', fn (): array => [ConcreteAgentOverrideModel::class], 'cortex.concrete-agents.view'],
        'concrete agents: view' => ['view', fn (): array => [$override()], 'cortex.concrete-agents.view'],
        'concrete agents: create' => ['create', fn (): array => [ConcreteAgentOverrideModel::class], 'cortex.concrete-agents.update'],
        'concrete agents: update' => ['update', fn (): array => [$override()], 'cortex.concrete-agents.update'],
        'concrete agents: delete' => ['delete', fn (): array => [$override()], 'cortex.concrete-agents.delete'],
        'concrete agents: run' => ['run', fn (): array => [$override()], 'cortex.concrete-agents.run'],
        'concrete agent versions: viewAny' => ['viewAny', fn (): array => [ConcreteAgentOverrideVersionModel::class, $override()], 'cortex.concrete-agents.view'],
        'concrete agent versions: create' => ['create', fn (): array => [ConcreteAgentOverrideVersionModel::class, $override()], 'cortex.concrete-agents.update'],
        'tools: viewAny' => ['viewAny', fn (): array => [ToolDescriptionModel::class], 'cortex.tools.view'],
        'tools: view' => ['view', fn (): array => [$description()], 'cortex.tools.view'],
        'tools: create' => ['create', fn (): array => [ToolDescriptionModel::class], 'cortex.tools.update'],
        'tools: update' => ['update', fn (): array => [$description()], 'cortex.tools.update'],
        'tools: delete' => ['delete', fn (): array => [$description()], 'cortex.tools.delete'],
        'tool versions: viewAny' => ['viewAny', fn (): array => [ToolDescriptionVersionModel::class, $description()], 'cortex.tools.view'],
        'tool versions: create' => ['create', fn (): array => [ToolDescriptionVersionModel::class, $description()], 'cortex.tools.update'],
        'servers: viewAny' => ['viewAny', fn (): array => [McpInstructionModel::class], 'cortex.servers.view'],
        'servers: view' => ['view', fn (): array => [$instruction()], 'cortex.servers.view'],
        'servers: create' => ['create', fn (): array => [McpInstructionModel::class], 'cortex.servers.update'],
        'servers: update' => ['update', fn (): array => [$instruction()], 'cortex.servers.update'],
        'servers: delete' => ['delete', fn (): array => [$instruction()], 'cortex.servers.delete'],
        'servers: updateTools' => ['updateTools', fn (): array => [new McpInstructionModel(['server' => 'echo'])], 'cortex.servers.manage-tools'],
        'server versions: viewAny' => ['viewAny', fn (): array => [McpInstructionVersionModel::class, $instruction()], 'cortex.servers.view'],
        'server versions: create' => ['create', fn (): array => [McpInstructionVersionModel::class, $instruction()], 'cortex.servers.update'],
        'virtual servers: viewAny' => ['viewAny', fn (): array => [VirtualServerModel::class], 'cortex.virtual-servers.view'],
        'virtual servers: view' => ['view', fn (): array => [$virtualServer()], 'cortex.virtual-servers.view'],
        'virtual servers: create' => ['create', fn (): array => [VirtualServerModel::class], 'cortex.virtual-servers.create'],
        'virtual servers: update' => ['update', fn (): array => [$virtualServer()], 'cortex.virtual-servers.update'],
        'virtual servers: delete' => ['delete', fn (): array => [$virtualServer()], 'cortex.virtual-servers.delete'],
        'virtual servers: connect' => ['connect', fn (): array => [$virtualServer()], 'cortex.virtual-servers.connect'],
        'virtual server versions: viewAny' => ['viewAny', fn (): array => [VirtualServerVersionModel::class, $virtualServer()], 'cortex.virtual-servers.view'],
        'virtual server versions: view' => ['view', fn (): array => [$virtualServer()->versions()->firstOrFail()], 'cortex.virtual-servers.view'],
        'virtual server versions: create' => ['create', fn (): array => [VirtualServerVersionModel::class, $virtualServer()], 'cortex.virtual-servers.update'],
        'virtual server versions: publish' => ['publish', fn (): array => [$virtualServer()->versions()->firstOrFail()], 'cortex.virtual-servers.update'],
    ];
}

it('asks the matching ability for each policy check, and refuses guests and users without it', function (string $check, Closure $arguments, string $ability): void {
    $granted = new GenericUser(['id' => 1]);
    $other = new GenericUser(['id' => 2]);
    $guest = null;

    $everythingElse = array_diff(array_keys(expectedCortexAbilities()), [$ability]);
    $permissions = FakePermissions::install()->grant($granted, $ability);

    foreach ($everythingElse as $name) {
        $permissions->grant($other, $name);
    }

    /** @var array<int, mixed> $subject */
    $subject = $arguments();

    expect(Gate::forUser($granted)->allows($check, $subject))->toBeTrue()
        ->and(Gate::forUser($other)->allows($check, $subject))->toBeFalse()
        ->and(Gate::forUser($guest)->allows($check, $subject))->toBeFalse();
})->with(cortexPolicyChecks());

it('checks a version against whatever policy its parent has', function (): void {
    $user = new GenericUser(['id' => 1]);
    $agent = VirtualAgentModel::factory()->published()->create();
    $version = $agent->versions()->firstOrFail();

    FakePermissions::install()->grant($user, 'cortex.virtual-agents.view');

    expect(Gate::forUser($user)->allows('view', $version))->toBeTrue()
        ->and(Gate::forUser($user)->allows('publish', $version))->toBeFalse()
        ->and(Gate::forUser($user)->allows('create', [VirtualAgentVersionModel::class, $agent]))->toBeFalse();
});

it('gates the tools, servers, providers and settings reads over HTTP and MCP', function (): void {
    $user = signInToApi();
    $permissions = FakePermissions::install();

    $this->getJson(route('cortex.tools.index'))->assertForbidden();
    $this->getJson(route('cortex.servers.index'))->assertForbidden();
    $this->getJson(route('cortex.providers.index'))->assertForbidden();
    $this->getJson(route('cortex.settings-summary.show'))->assertForbidden();
    mcpTool(ListToolsTool::class)->assertHasErrors(['Unauthorized.']);
    mcpTool(ListServersTool::class)->assertHasErrors(['Unauthorized.']);
    mcpTool(ShowSettingsSummaryTool::class)->assertHasErrors(['Unauthorized.']);

    $permissions->grant($user, 'cortex.tools.view')
        ->grant($user, 'cortex.servers.view')
        ->grant($user, 'cortex.virtual-agents.view')
        ->grant($user, 'cortex.settings.view');

    $this->getJson(route('cortex.tools.index'))->assertOk();
    $this->getJson(route('cortex.servers.index'))->assertOk();
    $this->getJson(route('cortex.providers.index'))->assertOk();
    $this->getJson(route('cortex.settings-summary.show'))->assertOk();
    mcpTool(ListToolsTool::class)->assertOk();
    mcpTool(ListServersTool::class)->assertOk();
    mcpTool(ShowSettingsSummaryTool::class)->assertOk();
});

it('reads the whole history with cortex.audit.view, and one record\'s with view on it', function (): void {
    $user = signInToApi();
    $history = app(History::class);
    $cortex = app(PackageRegistry::class)->get('cortex');
    $agent = VirtualAgentModel::factory()->create();
    $about = ['subject_type' => $agent->getMorphClass(), 'subject_id' => (string) $agent->getKey()];

    $permissions = FakePermissions::install();

    expect($history->allows($cortex, $user, []))->toBeFalse()
        ->and($history->allows($cortex, $user, $about))->toBeFalse()
        ->and($history->allows($cortex, null, []))->toBeFalse();

    $permissions->grant($user, 'cortex.virtual-agents.view');

    expect($history->allows($cortex, $user, []))->toBeFalse()
        ->and($history->allows($cortex, $user, $about))->toBeTrue();

    $permissions->grant($user, 'cortex.audit.view');

    expect($history->allows($cortex, $user, []))->toBeTrue()
        ->and($history->allows($cortex, null, $about))->toBeFalse();
});

it('reads a gone virtual agent\'s history only with cortex.audit.view (AC 20)', function (): void {
    $user = signInToApi();
    $history = app(History::class);
    $cortex = app(PackageRegistry::class)->get('cortex');
    $agent = VirtualAgentModel::factory()->create();
    $gone = ['subject_type' => $agent->getMorphClass(), 'subject_id' => (string) $agent->getKey()];

    $agent->delete();

    $permissions = FakePermissions::install();

    expect($history->allows($cortex, $user, $gone))->toBeFalse();

    $permissions->grant($user, 'cortex.virtual-agents.view');

    expect($history->allows($cortex, $user, $gone))->toBeFalse();

    $permissions->grant($user, 'cortex.audit.view');

    expect($history->allows($cortex, $user, $gone))->toBeTrue();
});

it('reads any other gone record\'s history with viewAny on its class', function (): void {
    $user = signInToApi();
    $history = app(History::class);
    $cortex = app(PackageRegistry::class)->get('cortex');
    $domain = RedirectDomainModel::query()->create(['domain' => 'https://claude.ai']);
    $gone = ['subject_type' => $domain->getMorphClass(), 'subject_id' => (string) $domain->getKey()];

    $domain->delete();

    $permissions = FakePermissions::install();

    expect($history->allows($cortex, $user, $gone))->toBeFalse();

    $permissions->grant($user, 'cortex.redirect-domains.view');

    expect($history->allows($cortex, $user, $gone))->toBeTrue()
        ->and($history->allows($cortex, $user, []))->toBeFalse();
});

it('registers its history rule with Keen, which decides Cortex\'s history by it', function (): void {
    $user = signInToApi();
    $agent = VirtualAgentModel::factory()->create();

    $permissions = FakePermissions::install();

    expect(Keen::decidesHistory('cortex'))->toBeTrue()
        ->and(Keen::allowsHistory('cortex', null))->toBeFalse()
        ->and(Keen::allowsHistory('cortex', null, $agent))->toBeFalse()
        ->and(Keen::allowsHistory('cortex', $user))->toBeFalse()
        ->and(Keen::allowsHistory('cortex', $user, $agent))->toBeFalse()
        ->and(Keen::allowsHistory('cortex', $user, VirtualAgentModel::class))->toBeFalse();

    $permissions->grant($user, 'cortex.virtual-agents.view');

    expect(Keen::allowsHistory('cortex', $user, $agent))->toBeTrue()
        ->and(Keen::allowsHistory('cortex', $user, VirtualAgentModel::class))->toBeFalse()
        ->and(Keen::allowsHistory('cortex', $user))->toBeFalse();

    $permissions->grant($user, 'cortex.audit.view');

    expect(Keen::allowsHistory('cortex', $user))->toBeTrue()
        ->and(Keen::allowsHistory('cortex', null))->toBeFalse();
});

it('lets the host Gate answer the abilities without a role store, and denies one it never defines', function (): void {
    $user = new GenericUser(['id' => 1]);
    $agent = VirtualAgentModel::factory()->create();

    // TestCase grants signed-in users every cortex.* ability on the Gate;
    // turn that off, as a host that defines nothing.
    TestCase::$hostGrantsCortexAbilities = false;

    expect(Gate::forUser($user)->allows('view', $agent))->toBeFalse();

    Gate::define('cortex.virtual-agents.view', fn (GenericUser $user): bool => true);

    expect(Gate::forUser($user)->allows('view', $agent))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $agent))->toBeFalse();
});
