<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\Tool\Support\RenamedTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\NamedMcpTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * The input rules of a virtual server's lists (AC 5, AC 7), from its Data:
 * registered tools offered to agents only (never Cortex's management tools
 * or the history tools), virtual agent slugs resolved within the server's
 * owner first and then among unowned agents (an unowned server refuses an
 * owned agent, an owned server another owner's), registered concrete
 * agents, a valid MCP name for every entry, no MCP name shared across the
 * lists (the later field is refused), and view access to every attached
 * agent.
 */

beforeEach(function (): void {
    $this->permissions = FakePermissions::install();
    $this->author = UserFactory::new()->create();

    foreach (['virtual-servers', 'virtual-agents', 'concrete-agents'] as $area) {
        foreach (['view', 'create', 'update', 'delete'] as $ability) {
            $this->permissions->grant($this->author, "cortex.{$area}.{$ability}");
        }
    }

    signInToApi($this->author);

    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);

    // Served as `EchoTool` (its class basename) and `renamed-echo`.
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(ToolRegistry::class)->register('named', NamedMcpTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

afterEach(function (): void {
    // The owner migration's down() refuses a slug two owners share.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * The validation errors building the data raises, by field, or none.
 *
 * @return array<string, list<string>>
 */
function vseErrors(Closure $build): array
{
    try {
        $build();
    } catch (ValidationException $exception) {
        /** @var array<string, list<string>> */
        return $exception->errors();
    }

    return [];
}

/**
 * Validate a new server's input, of the owner or of none.
 *
 * @param  array<string, mixed>  $input
 */
function vseCreate(array $input, ?Model $owner = null): CreateVirtualServerData
{
    return CreateVirtualServerData::from([
        'name' => 'Desk',
        'slug' => 'desk',
        ...CreateVirtualServerData::ownerInput($owner),
        ...$input,
    ], $owner);
}

function vseAgent(?OwnerModel $owner, string $slug): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug]);
}

it('builds the data from registered tools, reachable agent slugs and registered concrete agents', function (): void {
    vseAgent(null, 'helper');

    $data = vseCreate([
        'description' => 'The front desk.',
        'tools' => ['echo', 'named'],
        'virtual_agents' => ['helper'],
        'concrete_agents' => ['echo-agent'],
    ]);

    expect($data->name)->toBe('Desk')
        ->and($data->slug)->toBe('desk')
        ->and($data->description)->toBe('The front desk.')
        ->and($data->tools)->toBe(['echo', 'named'])
        ->and($data->virtualAgents)->toBe(['helper'])
        ->and($data->concreteAgents)->toBe(['echo-agent'])
        ->and($data->ownerType)->toBeNull()
        ->and($data->ownerId)->toBeNull();
});

it('refuses unregistered tools, unknown agent slugs and unregistered concrete agents', function (): void {
    $errors = vseErrors(fn () => vseCreate([
        'tools' => ['nope'],
        'virtual_agents' => ['nobody'],
        'concrete_agents' => ['no-agent'],
    ]));

    expect($errors)->toHaveKeys(['tools.0', 'virtual_agents.0', 'concrete_agents.0']);
});

it('refuses an entry listed twice in one list', function (): void {
    vseAgent(null, 'helper');

    $errors = vseErrors(fn () => vseCreate([
        'tools' => ['echo', 'echo'],
        'virtual_agents' => ['helper', 'helper'],
        'concrete_agents' => ['echo-agent', 'echo-agent'],
    ]));

    expect($errors)->toHaveKeys(['tools.1', 'virtual_agents.1', 'concrete_agents.1']);
});

it('refuses Cortex\'s management tools and the history tools, which are not offered to agents', function (): void {
    app(ToolRegistry::class)->register('manage', CortexServer::TOOLS[0]);
    app(ToolRegistry::class)->register('history', ListHistoryTool::class);

    $errors = vseErrors(fn () => vseCreate(['tools' => ['echo', 'manage', 'history']]));

    expect($errors)->toHaveKeys(['tools.1', 'tools.2'])
        ->and($errors)->not->toHaveKey('tools.0')
        ->and(app(VirtualServerEntries::class)->offeredTools())->toContain('echo')
        ->not->toContain('manage')
        ->not->toContain('history');
});

it('accepts a suite package tool by its {key}__{tool} name', function (): void {
    app(ToolRegistry::class)->register('acme__ping-tool', new RenamedTool(new EchoTool, 'acme__ping-tool'));

    expect(vseCreate(['tools' => ['acme__ping-tool']])->tools)->toBe(['acme__ping-tool']);
});

it('refuses a tool whose MCP name is not a valid tool name', function (): void {
    app(ToolRegistry::class)->register('spaced', new RenamedTool(new EchoTool, 'spaced name.tool'));

    $errors = vseErrors(fn () => vseCreate(['tools' => ['spaced']]));

    expect($errors['tools.0'][0] ?? '')->toContain('not a valid MCP tool name');
});

it('refuses an existing agent whose slug is not a valid tool name', function (): void {
    $slug = str_repeat('a', 65);
    vseAgent(null, $slug);

    $errors = vseErrors(fn () => vseCreate(['virtual_agents' => [$slug]]));

    expect($errors['virtual_agents.0'][0] ?? '')->toContain('not a valid MCP tool name');
});

it('refuses a concrete agent whose name is not a valid tool name', function (): void {
    app(AgentRegistry::class)->register('echo.agent', EchoAgent::class);

    $errors = vseErrors(fn () => vseCreate(['concrete_agents' => ['echo.agent']]));

    expect($errors['concrete_agents.0'][0] ?? '')->toContain('not a valid MCP tool name');
});

it('refuses the later field when two lists share an MCP name', function (array $input, string $refused, string $kept): void {
    app(ToolRegistry::class)->register('helper-tool', new RenamedTool(new EchoTool, 'helper'));
    app(AgentRegistry::class)->register('helper', EchoAgent::class);
    vseAgent(null, 'helper');

    $errors = vseErrors(fn () => vseCreate($input));

    expect($errors)->toHaveKey($refused)
        ->and($errors)->not->toHaveKey($kept)
        ->and($errors[$refused][0])->toContain('[helper]');
})->with([
    'tool and virtual agent' => [['tools' => ['helper-tool'], 'virtual_agents' => ['helper']], 'virtual_agents.0', 'tools.0'],
    'virtual agent and concrete agent' => [['virtual_agents' => ['helper'], 'concrete_agents' => ['helper']], 'concrete_agents.0', 'virtual_agents.0'],
    'tool and concrete agent' => [['tools' => ['helper-tool'], 'concrete_agents' => ['helper']], 'concrete_agents.0', 'tools.0'],
]);

it('compares an update\'s lists with the lists it leaves out', function (): void {
    app(ToolRegistry::class)->register('helper-tool', new RenamedTool(new EchoTool, 'helper'));
    $server = VirtualServerModel::factory()->create();
    $server->virtualAgents()->attach(vseAgent(null, 'helper'));

    $alone = vseErrors(fn () => UpdateVirtualServerData::from(['tools' => ['helper-tool']], $server->refresh()));
    $both = vseErrors(fn () => UpdateVirtualServerData::from(['tools' => ['helper-tool'], 'virtual_agents' => ['helper']], $server->refresh()));
    $moved = UpdateVirtualServerData::from(['tools' => ['helper-tool'], 'virtual_agents' => []], $server->refresh());

    expect($alone)->toHaveKey('tools.0')
        ->and($both)->toHaveKey('virtual_agents.0')
        ->and($both)->not->toHaveKey('tools.0')
        ->and($moved->tools)->toBe(['helper-tool']);
});

it('refuses an owned agent on an unowned server', function (): void {
    vseAgent($this->ownerA, 'acme-helper');

    $errors = vseErrors(fn () => vseCreate(['virtual_agents' => ['acme-helper']]));

    expect($errors)->toHaveKey('virtual_agents.0');
});

it('lets an owned server list its owner\'s agents and unowned agents, never another owner\'s', function (): void {
    vseAgent($this->ownerA, 'acme-helper');
    vseAgent(null, 'shared-helper');
    vseAgent($this->ownerB, 'globex-helper');

    $allowed = vseCreate(['virtual_agents' => ['acme-helper', 'shared-helper']], $this->ownerA);
    $errors = vseErrors(fn () => vseCreate(['virtual_agents' => ['acme-helper', 'globex-helper']], $this->ownerA));

    expect($allowed->virtualAgents)->toBe(['acme-helper', 'shared-helper'])
        ->and($allowed->ownerType)->toBe($this->ownerA->getMorphClass())
        ->and($allowed->ownerId)->toBe((string) $this->ownerA->getKey())
        ->and($errors)->toHaveKey('virtual_agents.1')
        ->and($errors)->not->toHaveKey('virtual_agents.0');
});

it('resolves an owned server\'s agent slugs within its owner first, then among unowned agents', function (): void {
    $owned = vseAgent($this->ownerA, 'helper');
    vseAgent(null, 'helper');
    $unowned = vseAgent(null, 'reviewer');

    $agents = app(VirtualServerEntries::class)->virtualAgents(['helper', 'reviewer'], $this->ownerA->getMorphClass().':'.$this->ownerA->getKey());

    expect(array_map(fn (VirtualAgentModel $agent): string => (string) $agent->getKey(), array_values($agents)))
        ->toBe([(string) $owned->getKey(), (string) $unowned->getKey()]);
});

it('keeps a server slug unique within its owner only', function (): void {
    VirtualServerModel::factory()->create(['slug' => 'desk']);

    expect(vseErrors(fn () => vseCreate([])))->toHaveKey('slug')
        ->and(vseCreate([], $this->ownerA)->slug)->toBe('desk');
});

it('refuses an agent the author may not view', function (string $list, string $entry): void {
    vseAgent(null, 'helper');
    vseAgent($this->ownerA, 'acme-helper');
    $author = UserFactory::new()->create();
    $this->permissions->grant($author, 'cortex.virtual-servers.create');
    signInToApi($author);

    $errors = vseErrors(fn () => vseCreate([$list => [$entry]], $list === 'virtual_agents' && $entry === 'acme-helper' ? $this->ownerA : null));

    expect($errors[$list.'.0'][0] ?? '')->toContain('may not view');
})->with([
    'unowned virtual agent' => ['virtual_agents', 'helper'],
    'owned virtual agent' => ['virtual_agents', 'acme-helper'],
    'concrete agent' => ['concrete_agents', 'echo-agent'],
]);

it('names the MCP names of tools as laravel/ai does', function (): void {
    $entries = app(VirtualServerEntries::class);

    expect($entries->toolName('echo'))->toBe('EchoTool')
        ->and($entries->toolName('named'))->toBe('renamed-echo')
        ->and(VirtualServerEntries::isValidName('acme__ping-tool'))->toBeTrue()
        ->and(VirtualServerEntries::isValidName(str_repeat('a', 64)))->toBeTrue()
        ->and(VirtualServerEntries::isValidName(str_repeat('a', 65)))->toBeFalse()
        ->and(VirtualServerEntries::isValidName('two words'))->toBeFalse()
        ->and(VirtualServerEntries::isValidName(''))->toBeFalse();
});
