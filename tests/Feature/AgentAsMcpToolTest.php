<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\CircularAgentReferenceException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\VirtualServerNotPublishedException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Support\AgentAsMcpTool;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;

/*
 * AC 12 to 14: an exposed agent is an MCP tool named after the agent, taking
 * one required `prompt` no longer than AgentAsMcpTool::MAX_PROMPT_LENGTH; a
 * refusal, a validation failure, a runtime failure and a sub-agent cycle are
 * each an MCP error with isError true and a fixed message.
 */

/**
 * A bare MCP server serving the tools a test hands it, so each call goes
 * through laravel/mcp's own tools/call.
 */
final class AgentAsMcpToolTestServer extends Server
{
    /**
     * @var list<Tool>
     */
    public static array $serving = [];

    protected function boot(): void
    {
        $this->tools = self::$serving;
    }
}

/**
 * @param  array<string, mixed>  $arguments
 */
function callAgentAsMcpTool(AgentAsMcpTool $tool, array $arguments): TestResponse
{
    AgentAsMcpToolTestServer::$serving = [$tool];

    return AgentAsMcpToolTestServer::tool($tool, $arguments);
}

/**
 * The tools/call result as the client receives it.
 *
 * @return array{content?: list<array{type: string, text?: string}>, isError?: bool}
 */
function agentToolResult(TestResponse $response): array
{
    /** @var array{result?: array{content?: list<array{type: string, text?: string}>, isError?: bool}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);

    return $payload['result'] ?? [];
}

/**
 * @return array{isError: bool, text: string}
 */
function agentToolAnswer(TestResponse $response): array
{
    $result = agentToolResult($response);

    return [
        'isError' => $result['isError'] ?? false,
        'text' => implode("\n", array_map(fn (array $content): string => (string) ($content['text'] ?? ''), $result['content'] ?? [])),
    ];
}

beforeEach(function (): void {
    signInToApi();
});

it('keeps the prompt limit in one constant', function (): void {
    expect(AgentAsMcpTool::MAX_PROMPT_LENGTH)->toBe(10000);
});

it('wraps a virtual agent under its slug and description', function (): void {
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper', 'description' => 'Helps with things.']);

    $tool = AgentAsMcpTool::virtual($agent);

    expect($tool->name())->toBe('helper')
        ->and($tool->title())->toBe('Helper')
        ->and($tool->description())->toBe('Helps with things.');
});

it('describes a virtual agent without a description by its slug', function (): void {
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper', 'description' => null]);

    expect(AgentAsMcpTool::virtual($agent)->description())->toContain('helper');
});

it('wraps a concrete agent under its registered name', function (): void {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    $tool = AgentAsMcpTool::concrete('echo-agent');

    expect($tool->name())->toBe('echo-agent')
        ->and($tool->description())->toContain('echo-agent');
});

it('takes one required prompt string with the maximum length in its schema', function (): void {
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    /** @var array{type: string, properties: array<string, array<string, mixed>>, required?: list<string>} $schema */
    $schema = AgentAsMcpTool::virtual($agent)->toArray()['inputSchema'];

    expect(array_keys($schema['properties']))->toBe(['prompt'])
        ->and($schema['properties']['prompt']['type'])->toBe('string')
        ->and($schema['properties']['prompt']['maxLength'])->toBe(AgentAsMcpTool::MAX_PROMPT_LENGTH)
        ->and($schema['required'] ?? [])->toBe(['prompt']);
});

it('runs a virtual agent with the prompt and answers its text', function (): void {
    DbAgent::fake(['Hello from the agent.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent), ['prompt' => 'Hi']));

    expect($answer)->toBe(['isError' => false, 'text' => 'Hello from the agent.']);
    DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
});

it('runs a concrete agent with the prompt and answers its text', function (): void {
    EchoAgent::fake(['Echoed.']);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::concrete('echo-agent'), ['prompt' => 'Say it']));

    expect($answer)->toBe(['isError' => false, 'text' => 'Echoed.']);
    EchoAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Say it');
});

it('accepts a prompt at the limit', function (): void {
    DbAgent::fake(['Long read.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent), ['prompt' => str_repeat('a', AgentAsMcpTool::MAX_PROMPT_LENGTH)]));

    expect($answer)->toBe(['isError' => false, 'text' => 'Long read.']);
});

it('refuses a prompt over the limit with the field message', function (): void {
    DbAgent::fake(['Never sent.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent), ['prompt' => str_repeat('a', AgentAsMcpTool::MAX_PROMPT_LENGTH + 1)]));

    expect($answer)->toBe([
        'isError' => true,
        'text' => __('validation.max.string', ['attribute' => 'prompt', 'max' => AgentAsMcpTool::MAX_PROMPT_LENGTH]),
    ]);
    DbAgent::assertNeverPrompted();
});

it('refuses a missing or empty prompt with the field message', function (array $arguments): void {
    DbAgent::fake(['Never sent.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent), $arguments));

    expect($answer)->toBe([
        'isError' => true,
        'text' => __('validation.required', ['attribute' => 'prompt']),
    ]);
    DbAgent::assertNeverPrompted();
})->with([
    'missing' => [[]],
    'empty' => [['prompt' => '']],
]);

it('answers a runtime failure with a fixed message and reports it', function (): void {
    Exceptions::fake();
    DbAgent::fake(fn (): never => throw new RuntimeException('provider down: secret-detail'));
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent), ['prompt' => 'Hi']));

    expect($answer)->toBe(['isError' => true, 'text' => 'The agent run failed.']);
    Exceptions::assertReported(RuntimeException::class);
});

it('answers a cyclic sub-agent graph as a failed run', function (): void {
    Exceptions::fake();
    DbAgent::fake(['Never sent.']);
    $a = VirtualAgentModel::factory()->published()->create(['slug' => 'alpha']);
    $b = VirtualAgentModel::factory()->published()->create(['slug' => 'beta']);
    $a->subAgents()->attach($b);
    DB::table(Tables::name('virtual_agent_sub_agents'))->insert([
        'virtual_agent_id' => $b->getKey(),
        'sub_agent_id' => $a->getKey(),
    ]);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($a), ['prompt' => 'Hi']));

    expect($answer)->toBe(['isError' => true, 'text' => 'The agent run failed.']);
    Exceptions::assertReported(CircularAgentReferenceException::class);
    DbAgent::assertNeverPrompted();
});

it('answers Unauthorized. when the caller may not run the agent, before validating or running', function (array $arguments): void {
    DbAgent::fake(['Never sent.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent, fn (): bool => false), $arguments));

    expect($answer)->toBe(['isError' => true, 'text' => 'Unauthorized.']);
    DbAgent::assertNeverPrompted();
})->with([
    'valid prompt' => [['prompt' => 'Hi']],
    'no prompt' => [[]],
]);

it('runs the agent when the caller may run it', function (): void {
    DbAgent::fake(['Allowed.']);
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    $answer = agentToolAnswer(callAgentAsMcpTool(AgentAsMcpTool::virtual($agent, fn (): bool => true), ['prompt' => 'Hi']));

    expect($answer)->toBe(['isError' => false, 'text' => 'Allowed.']);
});

it('says a server has no published version with its own translated message', function (): void {
    $server = VirtualServerModel::factory()->create();

    $exception = VirtualServerNotPublishedException::forServer($server);

    expect($exception)->toBeInstanceOf(CortexException::class)
        ->and($exception->getMessage())->toBe('This server has no published version.')
        ->and($exception->getMessage())->toBe(__('cortex::virtual-servers.not-published'))
        ->and($exception->getMessage())->not->toBe('Unauthorized.')
        ->and($exception->getMessage())->not->toBe('Not found.')
        ->and($exception->context())->toBe(['server_id' => (string) $server->getKey()]);
});
