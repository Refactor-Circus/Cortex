<?php

declare(strict_types=1);

use Illuminate\Testing\Fluent\AssertableJson;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\CreateServerInstructionVersionTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\DeleteServerInstructionsTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\ListServerInstructionVersionsTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\ListServersTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\PublishServerInstructionVersionTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\ShowServerInstructionsTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Tests\Fixtures\EchoServer;

beforeEach(function () {
    signInToApi();

    app(McpServerRegistry::class)->register('echo', EchoServer::class);
});

it('lists servers in a data envelope with parity to the http payload', function () {
    $http = $this->getJson(route('cortex.servers.index'))->json('data');

    mcpTool(ListServersTool::class)
        ->assertOk()
        ->assertStructuredContent(['data' => $http]);
});

it('creates an instruction version with parity to the http payload', function () {
    mcpTool(CreateServerInstructionVersionTool::class, [
        'server' => 'echo',
        'content' => 'v1 instructions',
        'publish' => true,
    ])->assertOk();

    $http = $this->getJson(route('cortex.servers.instructions.versions.index', ['server' => 'echo']))->json('data.0');

    mcpTool(ShowServerInstructionsTool::class, ['server' => 'echo'])
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json) => $json
                ->where('data.server', 'echo')
                ->where('data.published_version', $http['version'])
                ->where('data.published_content', $http['content'])
                ->etc(),
        );
});

it('shows instructions with parity to the http payload', function () {
    mcpTool(CreateServerInstructionVersionTool::class, [
        'server' => 'echo',
        'content' => 'published',
        'publish' => true,
    ])->assertOk();

    $http = $this->getJson(route('cortex.servers.instructions.show', ['server' => 'echo']))->json('data');

    mcpTool(ShowServerInstructionsTool::class, ['server' => 'echo'])
        ->assertOk()
        ->assertStructuredContent(['data' => $http]);
});

it('lists instruction versions newest first with parity to the http payload', function () {
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo', 'content' => 'v1'])->assertOk();
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo', 'content' => 'v2'])->assertOk();

    $http = $this->getJson(route('cortex.servers.instructions.versions.index', ['server' => 'echo']))->json('data');

    mcpTool(ListServerInstructionVersionsTool::class, ['server' => 'echo'])
        ->assertOk()
        ->assertStructuredContent(['data' => $http]);
});

it('lists zero instruction versions without erroring', function () {
    McpInstructionModel::query()->create(['server' => 'echo']);

    mcpTool(ListServerInstructionVersionsTool::class, ['server' => 'echo'])
        ->assertOk()
        ->assertStructuredContent(['data' => []]);
});

it('publishes an instruction version with parity to the http payload', function () {
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo', 'content' => 'v1'])->assertOk();
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo', 'content' => 'v2'])->assertOk();

    $mcp = mcpTool(PublishServerInstructionVersionTool::class, ['server' => 'echo', 'version' => 1])
        ->assertOk();

    $http = $this->getJson(route('cortex.servers.instructions.show', ['server' => 'echo']))->json('data');

    $mcp->assertStructuredContent(['data' => $http]);

    expect($http['published_version'])->toBe(1);
});

it('deletes an instruction override', function () {
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo', 'content' => 'v1', 'publish' => true])
        ->assertOk();

    mcpTool(DeleteServerInstructionsTool::class, ['server' => 'echo'])
        ->assertOk()
        ->assertSee('Server instructions override deleted.');

    expect(McpInstructionModel::query()->count())->toBe(0);
});

it('errors not found for unregistered servers', function () {
    mcpTool(ShowServerInstructionsTool::class, ['server' => 'missing'])
        ->assertHasErrors(['Not found.']);

    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'missing', 'content' => 'x'])
        ->assertHasErrors(['Not found.']);
});

it('errors not found when no override exists yet', function () {
    mcpTool(ShowServerInstructionsTool::class, ['server' => 'echo'])
        ->assertHasErrors(['Not found.']);

    mcpTool(DeleteServerInstructionsTool::class, ['server' => 'echo'])
        ->assertHasErrors(['Not found.']);
});

it('validates create instruction version input', function () {
    mcpTool(CreateServerInstructionVersionTool::class, ['server' => 'echo'])
        ->assertHasErrors();
});
