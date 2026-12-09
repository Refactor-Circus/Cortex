<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\TextResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\RunConcreteAgentAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\RunConcreteAgentData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;

beforeEach(function () {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

function runEntry(string $action): AuditEntryModel
{
    return AuditEntryModel::query()->where('source', 'cortex')->where('action', $action)->sole();
}

it('makes both run events Keen Auditable', function () {
    expect(is_subclass_of(VirtualAgentRanActionEvent::class, Auditable::class))->toBeTrue()
        ->and(is_subclass_of(ConcreteAgentRanActionEvent::class, Auditable::class))->toBeTrue();
});

describe('criterion 16: virtual agent runs', function () {
    it('writes one virtual_agent.ran entry about the agent, with the run\'s ids, provider, model and usage', function () {
        DbAgent::fake([new TextResponse('Hello.', new TextUsage(12, 7), new Meta('openai', 'gpt-test'))]);
        $agent = VirtualAgentModel::factory()->published()->create();

        $response = app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

        $entry = runEntry('virtual_agent.ran');

        expect($entry->subject_type)->toBe($agent->getMorphClass())
            ->and($entry->subject_id)->toBe((string) $agent->getKey())
            ->and($entry->context)->toMatchArray([
                'invocation_id' => $response->invocationId,
                'provider' => 'openai',
                'model' => 'gpt-test',
                'prompt_tokens' => 12,
                'completion_tokens' => 7,
            ])
            ->and($entry->context)->not->toHaveKeys(['cache_read_tokens', 'reasoning_tokens', 'data', 'response']);
    });

    it('records the cache-read and reasoning tokens when the provider reports them', function () {
        DbAgent::fake([new TextResponse('Hello.', new TextUsage(12, 7, cacheReadInputTokens: 4, reasoningTokens: 3), new Meta('openai', 'gpt-test'))]);
        $agent = VirtualAgentModel::factory()->published()->create();

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

        expect(runEntry('virtual_agent.ran')->context)->toMatchArray([
            'prompt_tokens' => 12,
            'completion_tokens' => 7,
            'cache_read_tokens' => 4,
            'reasoning_tokens' => 3,
        ]);
    });

    it('records a null provider and model when the response lacks them', function () {
        DbAgent::fake([new TextResponse('Hello.', new TextUsage, new Meta)]);
        $agent = VirtualAgentModel::factory()->published()->create();

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

        $context = runEntry('virtual_agent.ran')->context;

        expect($context)->toHaveKeys(['provider', 'model'])
            ->and($context['provider'])->toBeNull()
            ->and($context['model'])->toBeNull()
            ->and($context['prompt_tokens'])->toBe(0)
            ->and($context['completion_tokens'])->toBe(0);
    });

    it('never records the input or the response text', function () {
        DbAgent::fake(['response-'.str_repeat('x', 8)]);
        $agent = VirtualAgentModel::factory()->published()->create();

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('input-'.str_repeat('y', 8)));

        $serialized = json_encode(runEntry('virtual_agent.ran')->getAttributes(), JSON_THROW_ON_ERROR);

        expect($serialized)->not->toContain('response-xxxxxxxx')
            ->and($serialized)->not->toContain('input-yyyyyyyy');
    });
});

describe('criterion 16: concrete agent runs', function () {
    it('writes one concrete_agent.ran entry with the agent, the run\'s id and usage', function () {
        EchoAgent::fake([new TextResponse('Echoed.', new TextUsage(5, 2, reasoningTokens: 1), new Meta('anthropic', 'claude-test'))]);

        $response = app(RunConcreteAgentAction::class)->execute('echo-agent', new RunConcreteAgentData('Hi'));

        $entry = runEntry('concrete_agent.ran');

        expect($entry->subject_type)->toBeNull()
            ->and($entry->context)->toMatchArray([
                'agent' => 'echo-agent',
                'invocation_id' => $response->invocationId,
                'prompt_tokens' => 5,
                'completion_tokens' => 2,
                'reasoning_tokens' => 1,
            ])
            ->and($entry->context)->not->toHaveKeys(['cache_read_tokens', 'data', 'response']);
    });

    it('never records the input or the response text', function () {
        EchoAgent::fake(['response-'.str_repeat('x', 8)]);

        app(RunConcreteAgentAction::class)->execute('echo-agent', new RunConcreteAgentData('input-'.str_repeat('y', 8)));

        $serialized = json_encode(runEntry('concrete_agent.ran')->getAttributes(), JSON_THROW_ON_ERROR);

        expect($serialized)->not->toContain('response-xxxxxxxx')
            ->and($serialized)->not->toContain('input-yyyyyyyy');
    });
});

describe('D-009: a failed audit write', function () {
    it('is reported, and both runs still answer', function () {
        Exceptions::fake();
        DbAgent::fake(['Hello.']);
        EchoAgent::fake(['Echoed.']);
        $agent = VirtualAgentModel::factory()->published()->create();

        // Keen's tables are missing, as before its migrations ran.
        Schema::drop((new AuditEntryModel)->getTable());

        expect(app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'))->text)->toBe('Hello.')
            ->and(app(RunConcreteAgentAction::class)->execute('echo-agent', new RunConcreteAgentData('Hi'))->text)->toBe('Echoed.');

        Exceptions::assertReportedCount(2);
    });
});

describe('criterion 18: the off switch', function () {
    it('records no run with cortex.audit.enabled off, and both runs still answer', function () {
        config(['cortex.audit.enabled' => false]);
        DbAgent::fake(['Hello.']);
        EchoAgent::fake(['Echoed.']);
        $agent = VirtualAgentModel::factory()->published()->create();

        expect(app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'))->text)->toBe('Hello.')
            ->and(app(RunConcreteAgentAction::class)->execute('echo-agent', new RunConcreteAgentData('Hi'))->text)->toBe('Echoed.')
            ->and(AuditEntryModel::query()->where('source', 'cortex')->count())->toBe(0);
    });

    it('keeps the run entries when keen.ignore lists only the tool-call event', function () {
        config(['keen.ignore' => [AgentToolCallRecordedActionEvent::class]]);
        DbAgent::fake(['Hello.']);
        $agent = VirtualAgentModel::factory()->published()->create();

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

        expect(runEntry('virtual_agent.ran'))->toBeInstanceOf(AuditEntryModel::class);
    });
});
