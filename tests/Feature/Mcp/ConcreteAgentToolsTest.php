<?php

declare(strict_types=1);

use Illuminate\Testing\Fluent\AssertableJson;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\CreateConcreteAgentVersionTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\DeleteConcreteAgentOverrideTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ListConcreteAgentsTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ListConcreteAgentVersionsTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\PublishConcreteAgentVersionTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\RunConcreteAgentTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ShowConcreteAgentTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\UpdateConcreteAgentToolsTool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;

beforeEach(function () {
    signInToApi();

    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

it('lists concrete agents in a data envelope', function () {
    mcpTool(ListConcreteAgentsTool::class)
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json) => $json
                ->count('data', 1)
                ->where('data.0.name', 'echo-agent')
                ->etc(),
        );
});

it('shows a concrete agent with parity to the http payload', function () {
    $http = $this->getJson(route('cortex.concrete-agents.show', 'echo-agent'))->json('data');

    mcpTool(ShowConcreteAgentTool::class, ['agent' => 'echo-agent'])
        ->assertOk()
        ->assertStructuredContent(['data' => $http]);
});

it('errors not found for unregistered agents', function () {
    mcpTool(ShowConcreteAgentTool::class, ['agent' => 'missing'])->assertHasErrors(['Not found.']);
    mcpTool(RunConcreteAgentTool::class, ['agent' => 'missing', 'input' => 'Hi'])->assertHasErrors(['Not found.']);
});

it('creates, lists and publishes prompt versions', function () {
    mcpTool(CreateConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'content' => 'v1'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json->where('data.version', 1)->etc());
    mcpTool(CreateConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'content' => 'v2'])->assertOk();

    mcpTool(ListConcreteAgentVersionsTool::class, ['agent' => 'echo-agent'])
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json) => $json->count('data', 2)->where('data.0.version', 2)->etc(),
        );

    mcpTool(PublishConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'version' => 2])
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json) => $json->where('data.published_version', 2)->where('data.published_content', 'v2')->etc(),
        );
});

it('errors not found for an unknown version', function () {
    mcpTool(CreateConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'content' => 'v1'])->assertOk();

    mcpTool(PublishConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'version' => 9])
        ->assertHasErrors(['Not found.']);
});

it('sets and clears the toolset override', function () {
    mcpTool(UpdateConcreteAgentToolsTool::class, ['agent' => 'echo-agent', 'tools' => []])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json->where('data.tools', [])->etc());

    mcpTool(UpdateConcreteAgentToolsTool::class, ['agent' => 'echo-agent', 'tools' => null])->assertOk();

    expect(ConcreteAgentOverrideModel::query()->where('agent', 'echo-agent')->value('tools'))->toBeNull();
});

it('rejects unknown tools in the override', function () {
    mcpTool(UpdateConcreteAgentToolsTool::class, ['agent' => 'echo-agent', 'tools' => ['missing']])
        ->assertHasErrors();
});

it('deletes every override of an agent', function () {
    mcpTool(CreateConcreteAgentVersionTool::class, ['agent' => 'echo-agent', 'content' => 'v1', 'publish' => true])->assertOk();

    mcpTool(DeleteConcreteAgentOverrideTool::class, ['agent' => 'echo-agent'])
        ->assertOk()
        ->assertSee('Concrete agent overrides deleted.');

    expect(ConcreteAgentOverrideModel::query()->count())->toBe(0)
        ->and(ConcreteAgentOverrideVersionModel::query()->count())->toBe(0);
});

it('errors not found deleting a missing override', function () {
    mcpTool(DeleteConcreteAgentOverrideTool::class, ['agent' => 'echo-agent'])->assertHasErrors(['Not found.']);
});

it('runs a concrete agent', function () {
    EchoAgent::fake(['Hi back.']);

    mcpTool(RunConcreteAgentTool::class, ['agent' => 'echo-agent', 'input' => 'Hi'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json->where('data.text', 'Hi back.')->etc());

    EchoAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
});
