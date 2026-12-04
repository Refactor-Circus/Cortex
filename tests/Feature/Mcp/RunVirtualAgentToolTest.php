<?php

declare(strict_types=1);

use Illuminate\Testing\Fluent\AssertableJson;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\RunVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;

beforeEach(function (): void {
    // The bundled policies deny guests.
    signInToApi();
});

it('runs an agent and returns text with usage', function () {
    DbAgent::fake(['Hello from the agent.']);
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    mcpTool(RunVirtualAgentTool::class, ['slug' => 'helper', 'input' => 'Hi'])
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json) => $json
                ->where('data.text', 'Hello from the agent.')
                ->has('data.usage.input_tokens')
                ->etc(),
        );

    DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
});

it('validates run input', function () {
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    mcpTool(RunVirtualAgentTool::class, ['slug' => 'helper'])
        ->assertHasErrors();
});

it('errors not found for unknown agents', function () {
    mcpTool(RunVirtualAgentTool::class, ['slug' => 'missing', 'input' => 'Hi'])
        ->assertHasErrors(['Not found.']);
});
