<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\Request as AiRequest;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Actions\RecordAgentToolCallAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Data\RecordAgentToolCallData;
use RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordingActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\AcmeServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\GatedAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\CountingAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoCortexTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\PlainAgent;
use RefactorCircus\Cortex\Tests\Fixtures\ThrowingAuditTrail;
use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Support\Surface;
use RefactorCircus\Keystone\Testing\McpTools;
use Workbench\Database\Factories\UserFactory;

beforeEach(function () {
    // Keen adds a history tool to every package's server; these tests call
    // Acme's own tools.
    config(['keen.history.mcp' => false]);

    $this->app->register(AcmeServiceProvider::class);
});

/**
 * The tool an agent is given for a registered name.
 */
function agentToolFor(string $name): Tool
{
    return app(ToolRegistry::class)->get($name);
}

/**
 * @param  array<string, mixed>  $arguments
 */
function invokingAgentTool(Tool $tool, string $id, string $invocation = 'run-1', array $arguments = []): void
{
    event(new InvokingTool($invocation, $id, new PlainAgent, $tool, $arguments));
}

/**
 * @param  array<string, mixed>  $arguments
 */
function agentToolInvoked(Tool $tool, string $id, string $invocation = 'run-1', array $arguments = [], float $time = 1.4): void
{
    event(new ToolInvoked($invocation, $id, new PlainAgent, $tool, $arguments, 'result', $time));
}

/**
 * Call a registered tool as an agent run does: between `InvokingTool` and its
 * `ToolInvoked` or `ToolFailed`.
 *
 * @param  array<string, mixed>  $arguments
 */
function callAgentTool(string $name, array $arguments = [], string $id = 'call-1', string $invocation = 'run-1'): string
{
    $tool = agentToolFor($name);

    invokingAgentTool($tool, $id, $invocation, $arguments);

    try {
        $result = (string) $tool->handle(new AiRequest($arguments));
    } catch (Throwable $exception) {
        event(new ToolFailed($invocation, $id, new PlainAgent, $tool, $arguments, $exception, 2.0));

        throw $exception;
    }

    agentToolInvoked($tool, $id, $invocation, $arguments);

    return $result;
}

/**
 * @return Collection<int, AuditEntryModel>
 */
function agentToolCallEntries(): Collection
{
    return AuditEntryModel::query()
        ->where('source', 'cortex')
        ->where('action', 'agent_tool_call.recorded')
        ->orderBy('id')
        ->get();
}

function enteredSurface(): ?string
{
    return app(Surface::class)->entered();
}

describe('criterion 13: the cortex surface', function () {
    it('enters cortex between InvokingTool and ToolInvoked, and restores the surface after', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        expect(enteredSurface())->toBeNull();

        invokingAgentTool($tool, 'call-1');

        expect(enteredSurface())->toBe('cortex');

        agentToolInvoked($tool, 'call-1');

        expect(enteredSurface())->toBeNull();
    });

    it('enters cortex until ToolFailed too', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        invokingAgentTool($tool, 'call-1');

        expect(enteredSurface())->toBe('cortex');

        event(new ToolFailed('run-1', 'call-1', new PlainAgent, $tool, [], new RuntimeException('Boom.'), 1.0));

        expect(enteredSurface())->toBeNull();
    });

    it('answers cortex to a pulled tool reached through its MCP request inside the window, and mcp outside it', function () {
        $probe = agentToolFor('acme__probe-acme-tool');

        expect((string) $probe->handle(new AiRequest([])))->toBe('mcp');

        invokingAgentTool($probe, 'call-1');
        $inside = (string) $probe->handle(new AiRequest([]));
        agentToolInvoked($probe, 'call-1');

        expect($inside)->toBe('cortex')
            ->and((string) $probe->handle(new AiRequest([])))->toBe('mcp');
    });

    it('restores the surface it found, not just the outermost one', function () {
        app(Surface::class)->enter('web');

        callAgentTool('acme__echo-acme-tool', ['message' => 'hi']);

        expect(enteredSurface())->toBe('web');
    });

    it('keeps cortex entered across a nested call until the parent closes', function () {
        $parent = agentToolFor('acme__echo-acme-tool');
        $child = agentToolFor('acme__probe-acme-tool');

        invokingAgentTool($parent, 'parent', 'run-parent');
        expect(enteredSurface())->toBe('cortex');

        invokingAgentTool($child, 'child', 'run-child');
        expect(enteredSurface())->toBe('cortex');

        agentToolInvoked($child, 'child', 'run-child');
        expect(enteredSurface())->toBe('cortex');

        agentToolInvoked($parent, 'parent', 'run-parent');
        expect(enteredSurface())->toBeNull();
    });

    it('leaves the surface untouched for a closing event it saw no InvokingTool for', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        app(Surface::class)->enter('web');

        agentToolInvoked($tool, 'never-opened');
        event(new ToolFailed('run-1', 'never-failed', new PlainAgent, $tool, [], new RuntimeException('Boom.'), 1.0));

        expect(enteredSurface())->toBe('web')
            ->and(agentToolCallEntries())->toHaveCount(0);
    });

    it('leaves the surface untouched for a tool that is not registered', function () {
        $tool = new EchoTool;

        invokingAgentTool($tool, 'call-1');

        expect(enteredSurface())->toBeNull();

        app(Surface::class)->enter('web');
        agentToolInvoked($tool, 'call-1');

        expect(enteredSurface())->toBe('web');
    });

    it('drops a frame whose closing event never came on the run\'s next InvokingTool', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        invokingAgentTool($tool, 'lost');
        invokingAgentTool($tool, 'next');

        expect(enteredSurface())->toBe('cortex');

        agentToolInvoked($tool, 'next');

        expect(enteredSurface())->toBeNull();

        // The lost call's late closing event finds no frame.
        app(Surface::class)->enter('web');
        agentToolInvoked($tool, 'lost');

        expect(enteredSurface())->toBe('web')
            ->and(agentToolCallEntries()->pluck('context.tool_invocation_id')->all())->toBe(['next']);
    });

    it('leaves a frame entered after the one that closes', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        invokingAgentTool($tool, 'outer', 'run-outer');
        invokingAgentTool($tool, 'inner', 'run-inner');
        agentToolInvoked($tool, 'outer', 'run-outer');

        expect(enteredSurface())->toBeNull();
    });

    it('restores the surface when RecordAgentToolCallAction throws, and reports it', function () {
        Exceptions::fake();
        Event::listen(AgentToolCallRecordingActionEvent::class, function (): void {
            throw new RuntimeException('Recording failed.');
        });

        expect(callAgentTool('acme__echo-acme-tool', ['message' => 'hi']))->toBe('acme: hi')
            ->and(enteredSurface())->toBeNull();

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Recording failed.');
    });

    it('restores the surface when Keen throws on the closing event, and reports it (D-009)', function () {
        Exceptions::fake();
        app()->instance(AuditTrail::class, new ThrowingAuditTrail);

        expect(callAgentTool('acme__echo-acme-tool', ['message' => 'hi']))->toBe('acme: hi')
            ->and(enteredSurface())->toBeNull()
            ->and(agentToolCallEntries())->toHaveCount(0);

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The audit trail is down.');
    });
});

describe('criterion 14: which calls count', function () {
    it('neither changes the surface nor records a call to a tool that is not registered', function () {
        $tool = new EchoTool;

        invokingAgentTool($tool, 'call-1', arguments: ['message' => 'hi']);
        $surface = enteredSurface();
        agentToolInvoked($tool, 'call-1', arguments: ['message' => 'hi']);

        expect($surface)->toBeNull()
            ->and(AuditEntryModel::query()->where('source', 'cortex')->count())->toBe(0);
    });

    it('denies a pulled tool to a guest and to a user without the ability, as over MCP', function () {
        $overMcp = fn () => McpTools::call(AcmeServer::class, GatedAcmeTool::class, ['message' => 'hi'], checkSchema: false);

        expect(callAgentTool('acme__gated-acme-tool', ['message' => 'hi']))->toContain('Unauthorized.');
        $overMcp()->assertHasErrors(['Unauthorized.']);

        $this->actingAs(UserFactory::new()->create());

        expect(callAgentTool('acme__gated-acme-tool', ['message' => 'hi'], 'call-2'))->toContain('Unauthorized.');
        $overMcp()->assertHasErrors(['Unauthorized.']);

        Gate::define(GatedAcmeTool::ABILITY, fn (): bool => true);

        expect(callAgentTool('acme__gated-acme-tool', ['message' => 'hi'], 'call-3'))->toBe('gated: hi');
        $overMcp()->assertHasNoErrors()->assertSee('gated: hi');
    });

    it('builds each registered tool once to learn its name, and again for a new registry', function () {
        config(['cortex.tools' => ['counting-acme-tool' => CountingAcmeTool::class]]);
        app()->forgetInstance(ToolRegistry::class);

        $tool = new McpServerTool(new CountingAcmeTool);
        CountingAcmeTool::$built = 0;

        foreach (['call-1', 'call-2', 'call-3'] as $id) {
            invokingAgentTool($tool, $id);
            agentToolInvoked($tool, $id);
        }

        expect(CountingAcmeTool::$built)->toBe(1)
            ->and(agentToolCallEntries()->pluck('context.tool')->all())->toBe(['counting-acme-tool', 'counting-acme-tool', 'counting-acme-tool']);

        app()->forgetInstance(ToolRegistry::class);

        invokingAgentTool($tool, 'call-4');
        agentToolInvoked($tool, 'call-4');

        expect(CountingAcmeTool::$built)->toBe(2);
    });
});

describe('criterion 15: tool calls audited', function () {
    it('writes one entry per call with the call\'s context', function () {
        callAgentTool('acme__echo-acme-tool', ['message' => 'hi', 'alpha' => 1], 'call-1', 'run-1');

        $entries = agentToolCallEntries();

        expect($entries)->toHaveCount(1);

        $entry = $entries->sole();

        expect($entry->surface)->toBe('cortex')
            ->and($entry->subject_type)->toBeNull()
            ->and($entry->context)->toMatchArray([
                'tool' => 'acme__echo-acme-tool',
                'package' => 'acme',
                'invocation_id' => 'run-1',
                'tool_invocation_id' => 'call-1',
                'agent' => PlainAgent::class,
                'failed' => false,
                'argument_keys' => ['alpha', 'message'],
            ])
            ->and($entry->context)->not->toHaveKey('error')
            ->and($entry->context['duration_ms'])->toBeInt()->toBeGreaterThanOrEqual(0);
    });

    it('records a failed call with its exception class', function () {
        $tool = agentToolFor('acme__echo-acme-tool');

        invokingAgentTool($tool, 'call-1', arguments: ['message' => 'hi']);
        event(new ToolFailed('run-1', 'call-1', new PlainAgent, $tool, ['message' => 'hi'], new LogicException('Nope.'), -3.0));

        $context = agentToolCallEntries()->sole()->context;

        expect($context['failed'])->toBeTrue()
            ->and($context['error'])->toBe(LogicException::class)
            ->and($context['duration_ms'])->toBe(0);
    });

    it('names the registered name, and no package, for a tool registered through config', function () {
        config(['cortex.tools' => ['echo-cortex' => EchoCortexTool::class]]);
        app()->forgetInstance(ToolRegistry::class);

        callAgentTool('echo-cortex', ['message' => 'hi']);

        expect(agentToolCallEntries()->sole()->context)->toMatchArray(['tool' => 'echo-cortex', 'package' => null]);
    });

    it('never records an argument value', function () {
        $sentinel = 'sentinel-'.bin2hex(random_bytes(8));

        callAgentTool('acme__echo-acme-tool', ['message' => $sentinel]);

        $entry = agentToolCallEntries()->sole();

        expect(json_encode($entry->getAttributes(), JSON_THROW_ON_ERROR))->not->toContain($sentinel)
            ->and(json_encode($entry->toArray(), JSON_THROW_ON_ERROR))->not->toContain($sentinel);
    });

    it('dispatches the action\'s starting and finished events', function () {
        Event::fake([AgentToolCallRecordingActionEvent::class, AgentToolCallRecordedActionEvent::class]);

        $data = new RecordAgentToolCallData(
            tool: 'echo-acme-tool',
            package: 'acme',
            invocationId: 'run-1',
            toolInvocationId: 'call-1',
            agent: PlainAgent::class,
            failed: false,
            error: null,
            durationMs: 3,
            argumentKeys: ['message'],
        );

        app(RecordAgentToolCallAction::class)->execute($data);

        Event::assertDispatched(AgentToolCallRecordingActionEvent::class, fn (AgentToolCallRecordingActionEvent $event): bool => $event->data === $data);
        Event::assertDispatched(AgentToolCallRecordedActionEvent::class, fn (AgentToolCallRecordedActionEvent $event): bool => $event->data === $data);

        expect(new AgentToolCallRecordingActionEvent($data))->toBeInstanceOf(ActionStartingEvent::class);
    });
});

describe('criterion 18: the off switch', function () {
    it('records no tool call with cortex.audit.enabled off, and the call still works', function () {
        config(['cortex.audit.enabled' => false]);

        expect(callAgentTool('acme__echo-acme-tool', ['message' => 'hi']))->toBe('acme: hi')
            ->and(AuditEntryModel::query()->where('source', 'cortex')->count())->toBe(0);
    });

    it('drops only the tool-call entries when keen.ignore lists them', function () {
        config(['keen.ignore' => [AgentToolCallRecordedActionEvent::class]]);

        callAgentTool('acme__echo-acme-tool', ['message' => 'hi']);
        app(CreateToolDescriptionVersionAction::class)->execute('echo-acme-tool', new CreateToolDescriptionVersionData(content: 'Echo.'));

        expect(agentToolCallEntries())->toHaveCount(0)
            ->and(AuditEntryModel::query()->where('source', 'cortex')->where('action', 'tool_description_version.created')->count())->toBe(1);
    });
});
