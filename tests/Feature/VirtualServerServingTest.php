<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Services\VirtualServerFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\AgentAsMcpTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\NamedMcpTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * What a virtual server serves (AC 12 to 15): its registered tools (through
 * ToolRegistry and AiToolAsMcpTool), virtual agents and concrete agents
 * (each through AgentAsMcpTool), with the published version's content as its
 * instructions; a distinct error while nothing is published; tools/list
 * hides the agents the caller may not run (one check per agent) and a call
 * re-checks `run`; a tool wins a name collision, and stale entries are
 * skipped, each warned about once through WarningLimiter.
 *
 * Keystone's fake permissions grant nothing unless a test says so.
 */

beforeEach(function (): void {
    Cache::store('array')->flush();

    $this->permissions = FakePermissions::install();
    $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->other = OwnerModel::query()->create(['name' => 'Other', 'slug' => 'other']);
    $this->member = UserFactory::new()->create();

    // Served as `EchoTool` (its class basename) and `renamed-echo`.
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(ToolRegistry::class)->register('named', NamedMcpTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    (fn () => $this->registerServeRoute())->call(app()->getProvider(VirtualServerServiceProvider::class));

    $this->actingAs($this->member, 'api');
});

/**
 * Grant the member connect on every server, and run on the agents.
 */
function vsServingGrantAll(FakePermissions $permissions, Authenticatable $user): void
{
    $permissions->grant($user, 'cortex.virtual-servers.connect')
        ->grant($user, 'cortex.virtual-agents.run')
        ->grant($user, 'cortex.concrete-agents.run');
}

/**
 * Send one MCP message to a virtual server.
 *
 * @param  array<string, mixed>  $params
 */
function vsServingSend(VirtualServerModel $server, string $method, array $params = []): TestResponse
{
    return test()->postJson(route(VirtualServerServiceProvider::SERVE_ROUTE, ['server' => $server->id]), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => $method === 'initialize'
            ? ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'serving-test', 'version' => '1.0.0']]
            : ($params === [] ? new stdClass : $params),
    ]);
}

/**
 * The tools tools/list answers, by name.
 *
 * @return array<string, array<string, mixed>>
 */
function vsServingTools(VirtualServerModel $server): array
{
    $tools = vsServingSend($server, 'tools/list', ['per_page' => 50])->assertOk()->json('result.tools');

    expect($tools)->toBeArray();

    /** @var list<array<string, mixed>> $tools */
    return collect($tools)->keyBy('name')->all();
}

/**
 * Call one tool of the server and give what the client gets back.
 *
 * @param  array<string, mixed>  $arguments
 * @return array{isError: bool, text: string}
 */
function vsServingCall(VirtualServerModel $server, string $tool, array $arguments): array
{
    $result = vsServingSend($server, 'tools/call', ['name' => $tool, 'arguments' => $arguments === [] ? new stdClass : $arguments])
        ->assertOk()
        ->json('result');

    expect($result)->toBeArray();

    return [
        'isError' => (bool) ($result['isError'] ?? false),
        'text' => implode("\n", array_map(fn (array $content): string => (string) ($content['text'] ?? ''), $result['content'] ?? [])),
    ];
}

/**
 * Record the run checks asked of the Gate about agents.
 *
 * @return ArrayObject<int, string>
 */
function vsServingRecordRunChecks(): ArrayObject
{
    $asked = new ArrayObject;

    Gate::after(function (?Authenticatable $user, string $ability, mixed $result, array $arguments) use ($asked): void {
        $subject = $arguments[0] ?? null;

        if (! in_array($ability, ['run', 'runOwned'], true)) {
            return;
        }

        if ($subject instanceof VirtualAgentModel) {
            $asked[] = $ability.' '.$subject->slug;
        } elseif ($subject instanceof ConcreteAgentOverrideModel) {
            $asked[] = $ability.' '.$subject->agent;
        }
    });

    return $asked;
}

it('serves registered tools, virtual agents and concrete agents under their MCP names', function (): void {
    vsServingGrantAll($this->permissions, $this->member);

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper', 'description' => 'Helps with things.']);
    $server = VirtualServerModel::factory()->published()->create([
        'tools' => ['echo', 'named'],
        'concrete_agents' => ['echo-agent'],
    ]);
    $server->virtualAgents()->attach($agent);

    $tools = vsServingTools($server);

    expect(array_keys($tools))->toBe(['EchoTool', 'renamed-echo', 'helper', 'echo-agent'])
        ->and($tools['EchoTool']['description'])->toBe('Echoes back the given message.')
        ->and($tools['renamed-echo']['description'])->toBe('Echoes back the given message under a declared name.')
        ->and($tools['helper']['description'])->toBe('Helps with things.');

    foreach (['helper', 'echo-agent'] as $name) {
        expect(array_keys($tools[$name]['inputSchema']['properties']))->toBe(['prompt'])
            ->and($tools[$name]['inputSchema']['properties']['prompt']['maxLength'])->toBe(AgentAsMcpTool::MAX_PROMPT_LENGTH)
            ->and($tools[$name]['inputSchema']['required'])->toBe(['prompt']);
    }
});

it('runs each kind of entry on tools/call', function (): void {
    vsServingGrantAll($this->permissions, $this->member);
    DbAgent::fake(['From the virtual agent.']);
    EchoAgent::fake(['From the concrete agent.']);

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
    $server = VirtualServerModel::factory()->published()->create([
        'tools' => ['echo', 'named'],
        'concrete_agents' => ['echo-agent'],
    ]);
    $server->virtualAgents()->attach($agent);

    expect(vsServingCall($server, 'EchoTool', ['message' => 'ping']))->toBe(['isError' => false, 'text' => 'ping'])
        ->and(vsServingCall($server, 'renamed-echo', ['message' => 'pong']))->toBe(['isError' => false, 'text' => 'pong'])
        ->and(vsServingCall($server, 'helper', ['prompt' => 'Hi']))->toBe(['isError' => false, 'text' => 'From the virtual agent.'])
        ->and(vsServingCall($server, 'echo-agent', ['prompt' => 'Hi']))->toBe(['isError' => false, 'text' => 'From the concrete agent.']);

    DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
    EchoAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
});

it('validates an exposed agent\'s prompt on the serve route', function (): void {
    vsServingGrantAll($this->permissions, $this->member);
    DbAgent::fake(['Long read.']);

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
    $server = VirtualServerModel::factory()->published()->create();
    $server->virtualAgents()->attach($agent);

    expect(vsServingCall($server, 'helper', ['prompt' => str_repeat('a', AgentAsMcpTool::MAX_PROMPT_LENGTH)]))
        ->toBe(['isError' => false, 'text' => 'Long read.'])
        ->and(vsServingCall($server, 'helper', ['prompt' => str_repeat('a', AgentAsMcpTool::MAX_PROMPT_LENGTH + 1)]))
        ->toBe(['isError' => true, 'text' => __('validation.max.string', ['attribute' => 'prompt', 'max' => AgentAsMcpTool::MAX_PROMPT_LENGTH])])
        ->and(vsServingCall($server, 'helper', []))
        ->toBe(['isError' => true, 'text' => __('validation.required', ['attribute' => 'prompt'])]);
});

it('gives the published version\'s content as the instructions', function (): void {
    vsServingGrantAll($this->permissions, $this->member);

    $server = VirtualServerModel::factory()->published('Ask the helper about orders.')->create();

    vsServingSend($server, 'initialize')
        ->assertOk()
        ->assertJsonPath('result.instructions', 'Ask the helper about orders.');
});

it('answers every request to a server with no published version with its own message', function (): void {
    vsServingGrantAll($this->permissions, $this->member);

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
    $server = VirtualServerModel::factory()->create(['tools' => ['echo']]);
    $server->virtualAgents()->attach($agent);

    $message = __('cortex::virtual-servers.not-published');

    expect($message)->toBe('This server has no published version.')
        ->not->toBe('Unauthorized.')
        ->not->toBe('Not found.');

    // A tool call is a tool error, isError true, whichever tool it names.
    expect(vsServingCall($server, 'EchoTool', ['message' => 'ping']))->toBe(['isError' => true, 'text' => $message])
        ->and(vsServingCall($server, 'helper', ['prompt' => 'Hi']))->toBe(['isError' => true, 'text' => $message]);

    // The other requests are JSON-RPC errors with the same message (400, as
    // laravel/mcp answers a request error): no instructions, no tools.
    foreach (['initialize', 'tools/list'] as $method) {
        $response = vsServingSend($server, $method)->assertStatus(400);

        expect($response->json('error.message'))->toBe($message)
            ->and($response->json('result'))->toBeNull();
    }
});

it('hides the agents the caller may not run from tools/list, and refuses calling them', function (): void {
    DbAgent::fake(['Never sent.']);
    EchoAgent::fake(['Never sent.']);

    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'secret-helper', 'description' => 'Knows the vault combination.']);
    $server = VirtualServerModel::factory()->published('Use what you see.')->create([
        'tools' => ['echo'],
        'concrete_agents' => ['echo-agent'],
    ]);
    $server->virtualAgents()->attach($agent);

    $response = vsServingSend($server, 'tools/list')->assertOk();

    expect(array_column($response->json('result.tools'), 'name'))->toBe(['EchoTool'])
        ->and($response->getContent())->not->toContain('secret-helper')
        ->not->toContain('Knows the vault combination.')
        ->not->toContain('echo-agent');

    expect(vsServingCall($server, 'secret-helper', ['prompt' => 'Hi']))->toBe(['isError' => true, 'text' => 'Unauthorized.'])
        ->and(vsServingCall($server, 'echo-agent', ['prompt' => 'Hi']))->toBe(['isError' => true, 'text' => 'Unauthorized.']);

    DbAgent::assertNeverPrompted();
    EchoAgent::assertNeverPrompted();

    // The server is still served.
    vsServingSend($server, 'initialize')->assertOk()->assertJsonPath('result.instructions', 'Use what you see.');

    // Allowed to run them, the caller sees both.
    $this->permissions->grant($this->member, 'cortex.virtual-agents.run')
        ->grant($this->member, 'cortex.concrete-agents.run');

    expect(array_keys(vsServingTools($server)))->toBe(['EchoTool', 'secret-helper', 'echo-agent']);
});

it('hides an owned agent the caller may not runOwned, and refuses calling it', function (): void {
    DbAgent::fake(['From the owned agent.']);

    // Connect in the owner's scope; run only in another owner's.
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect', $this->owner)
        ->grant($this->member, 'cortex.virtual-agents.run', $this->other);

    $agent = VirtualAgentModel::factory()->published()->ownedBy($this->owner)->create(['slug' => 'acme-helper']);
    $server = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create();
    $server->virtualAgents()->attach($agent);

    $asked = vsServingRecordRunChecks();

    $response = vsServingSend($server, 'tools/list')->assertOk();

    expect($response->json('result.tools'))->toBe([])
        ->and($response->getContent())->not->toContain('acme-helper')
        ->and(vsServingCall($server, 'acme-helper', ['prompt' => 'Hi']))->toBe(['isError' => true, 'text' => 'Unauthorized.'])
        ->and($asked->getArrayCopy())->toBe(['runOwned acme-helper', 'runOwned acme-helper']);

    $this->permissions->grant($this->member, 'cortex.virtual-agents.run', $this->owner);

    expect(array_keys(vsServingTools($server)))->toBe(['acme-helper'])
        ->and(vsServingCall($server, 'acme-helper', ['prompt' => 'Hi']))->toBe(['isError' => false, 'text' => 'From the owned agent.']);
});

it('asks run once per agent on tools/list, and only of the called agent on tools/call', function (): void {
    vsServingGrantAll($this->permissions, $this->member);
    DbAgent::fake(['Done.']);

    $first = VirtualAgentModel::factory()->published()->create(['slug' => 'first']);
    $second = VirtualAgentModel::factory()->published()->create(['slug' => 'second']);
    $server = VirtualServerModel::factory()->published()->create(['tools' => ['echo'], 'concrete_agents' => ['echo-agent']]);
    $server->virtualAgents()->attach([$first->id, $second->id]);

    $asked = vsServingRecordRunChecks();

    vsServingTools($server);

    expect($asked->getArrayCopy())->toBe(['run first', 'run second', 'run echo-agent']);

    $asked->exchangeArray([]);

    vsServingCall($server, 'second', ['prompt' => 'Hi']);

    expect($asked->getArrayCopy())->toBe(['run second']);
});

it('re-checks run when an agent listed earlier is called', function (): void {
    DbAgent::fake(['Never sent.']);
    vsServingGrantAll($this->permissions, $this->member);

    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
    $server = VirtualServerModel::factory()->published()->create();
    $server->virtualAgents()->attach($agent);

    expect(array_keys(vsServingTools($server)))->toBe(['helper']);

    // Run revoked after the listing; connect kept.
    FakePermissions::install()->grant($this->member, 'cortex.virtual-servers.connect');

    expect(vsServingCall($server, 'helper', ['prompt' => 'Hi']))->toBe(['isError' => true, 'text' => 'Unauthorized.']);
    DbAgent::assertNeverPrompted();
});

it('serves the tool when a tool and an agent share an MCP name, and warns once', function (): void {
    Log::spy();
    vsServingGrantAll($this->permissions, $this->member);

    // Written around the write-time rule: drift after create.
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'renamed-echo', 'description' => 'The agent that lost.']);
    $server = VirtualServerModel::factory()->published()->create(['tools' => ['named'], 'concrete_agents' => ['echo-agent']]);
    $server->virtualAgents()->attach($agent);

    foreach ([1, 2] as $request) {
        $tools = vsServingTools($server);

        expect(array_keys($tools))->toBe(['renamed-echo', 'echo-agent'])
            ->and($tools['renamed-echo']['description'])->toBe('Echoes back the given message under a declared name.')
            ->and(vsServingCall($server, 'renamed-echo', ['message' => 'tool']))->toBe(['isError' => false, 'text' => 'tool']);
    }

    Log::shouldHaveReceived('warning')
        ->with(VirtualServerFactory::NAME_COLLISION_WARNING, Mockery::on(fn (array $context): bool => $context['server'] === $server->id
            && $context['entry'] === 'renamed-echo'
            && $context['list'] === 'virtual_agents'
            && $context['served'] === 'tools'))
        ->once();
});

it('skips stale tools, virtual agents and concrete agents with a warning each, once, and serves the rest', function (): void {
    Log::spy();
    vsServingGrantAll($this->permissions, $this->member);

    // A Cortex management tool registered under a name: never offered to a server.
    app(ToolRegistry::class)->register('management', CortexServer::TOOLS[0]);

    $kept = VirtualAgentModel::factory()->published()->create(['slug' => 'kept']);
    $gone = VirtualAgentModel::factory()->published()->create(['slug' => 'gone']);
    $server = VirtualServerModel::factory()->published()->create([
        'tools' => ['echo', 'unregistered-tool', 'management'],
        'concrete_agents' => ['echo-agent', 'unregistered-agent'],
    ]);
    $server->virtualAgents()->attach([$kept->id, $gone->id]);
    $goneId = $gone->id;
    $gone->delete();

    foreach ([1, 2] as $request) {
        expect(array_keys(vsServingTools($server)))->toBe(['EchoTool', 'kept', 'echo-agent']);
    }

    foreach ([
        ['tools', 'unregistered-tool'],
        ['tools', 'management'],
        ['virtual_agents', $goneId],
        ['concrete_agents', 'unregistered-agent'],
    ] as [$list, $entry]) {
        Log::shouldHaveReceived('warning')
            ->with(VirtualServerFactory::STALE_ENTRY_WARNING, Mockery::on(fn (array $context): bool => $context['server'] === $server->id
                && $context['list'] === $list
                && $context['entry'] === $entry))
            ->once();
    }

    // The resource's missing markers name the same entries, whoever asks.
    expect(app(VirtualServerEntries::class)->missing($server->fresh()))->toBe([
        'tools' => ['unregistered-tool', 'management'],
        'virtual_agents' => [$goneId],
        'concrete_agents' => ['unregistered-agent'],
    ]);
});

it('warns about stale entries whatever the caller may run', function (): void {
    Log::spy();

    // Connect only: every agent is hidden, the stale entry is still warned about.
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $hidden = VirtualAgentModel::factory()->published()->create(['slug' => 'hidden']);
    $server = VirtualServerModel::factory()->published()->create(['concrete_agents' => ['unregistered-agent']]);
    $server->virtualAgents()->attach($hidden);

    expect(vsServingTools($server))->toBe([]);

    Log::shouldHaveReceived('warning')
        ->with(VirtualServerFactory::STALE_ENTRY_WARNING, Mockery::on(fn (array $context): bool => $context['server'] === $server->id
            && $context['entry'] === 'unregistered-agent'))
        ->once();
});

it('never serves another owner\'s agent linked around the write-time rule', function (): void {
    Log::spy();
    vsServingGrantAll($this->permissions, $this->member);

    $foreign = VirtualAgentModel::factory()->published()->ownedBy($this->other)->create(['slug' => 'foreign']);
    $server = VirtualServerModel::factory()->published()->create();
    $server->virtualAgents()->attach($foreign);

    expect(vsServingTools($server))->toBe([])
        ->and(vsServingSend($server, 'tools/call', ['name' => 'foreign', 'arguments' => ['prompt' => 'Hi']])->json('error.message'))
        ->toBe('Tool [foreign] not found.');

    Log::shouldHaveReceived('warning')
        ->with(VirtualServerFactory::STALE_ENTRY_WARNING, Mockery::on(fn (array $context): bool => $context['entry'] === $foreign->id))
        ->once();
});
