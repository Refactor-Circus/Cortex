<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\Tool\Exceptions\ToolNotFoundException;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentVersionAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentVersionData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\CircularAgentReferenceException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\ForeignSubAgentException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\VirtualAgentNotPublishedException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;

/**
 * The sub-agents a built agent offers, by name and description.
 *
 * @return list<array{0: string, 1: string}>
 */
function runtimeSubAgents(VirtualAgentModel $agent): array
{
    $tools = collect(app(AgentFactory::class)->make($agent->fresh() ?? $agent)->tools())
        ->filter(fn (mixed $tool): bool => $tool instanceof DbAgent)
        ->map(fn (DbAgent $tool): array => [$tool->name(), $tool->description()]);

    return array_values($tools->all());
}

it('builds an agent from its published prompt version', function () {
    $agent = VirtualAgentModel::factory()->published('Published.')->create();
    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'Draft.'));

    expect((string) app(AgentFactory::class)->make($agent->fresh())->instructions())->toBe('Published.');
});

it('throws when the agent has no published version', function () {
    $agent = VirtualAgentModel::factory()->create();

    app(AgentFactory::class)->make($agent);
})->throws(VirtualAgentNotPublishedException::class);

it('resolves registered tools and sub-agents onto the runtime agent', function () {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    $agent = VirtualAgentModel::factory()->published()->create(['tools' => ['echo']]);
    $agent->subAgents()->attach(VirtualAgentModel::factory()->published()->create(['slug' => 'researcher']));

    $tools = iterator_to_array(collect(app(AgentFactory::class)->make($agent)->tools())->getIterator());

    expect($tools)->toHaveCount(2)
        ->and($tools[0])->toBeInstanceOf(EchoTool::class)
        ->and($tools[1])->toBeInstanceOf(DbAgent::class)
        ->and($tools[1]->name())->toBe('researcher');
});

it('throws for unregistered tool names', function () {
    $agent = VirtualAgentModel::factory()->published()->create(['tools' => ['missing']]);

    app(AgentFactory::class)->make($agent);
})->throws(ToolNotFoundException::class);

it('guards against circular sub-agent graphs at build time', function () {
    $a = VirtualAgentModel::factory()->published()->create();
    $b = VirtualAgentModel::factory()->published()->create();
    $a->subAgents()->attach($b);
    DB::table(Tables::name('virtual_agent_sub_agents'))->insert([
        'virtual_agent_id' => $b->getKey(),
        'sub_agent_id' => $a->getKey(),
    ]);

    app(AgentFactory::class)->make($a);
})->throws(CircularAgentReferenceException::class);

it('exposes provider, model, and settings to the ai sdk', function () {
    $agent = VirtualAgentModel::factory()->published()->create([
        'provider' => 'anthropic',
        'model' => 'claude-sonnet-5',
        'settings' => ['temperature' => 0.3, 'max_steps' => 5, 'max_tokens' => 1000, 'top_p' => 0.9],
    ]);

    $runtime = app(AgentFactory::class)->make($agent);

    expect($runtime->provider())->toBe('anthropic')
        ->and($runtime->model())->toBe('claude-sonnet-5')
        ->and($runtime->temperature())->toBe(0.3)
        ->and($runtime->maxSteps())->toBe(5)
        ->and($runtime->maxTokens())->toBe(1000)
        ->and($runtime->topP())->toBe(0.9);
});

it('offers itself to a parent agent under its slug and description', function () {
    $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'researcher', 'description' => 'Finds things.']);

    $runtime = app(AgentFactory::class)->make($agent);

    expect($runtime->name())->toBe('researcher')
        ->and($runtime->description())->toBe('Finds things.');
});

it('runs an agent through the run action', function () {
    DbAgent::fake(['Hello from the agent.']);
    $agent = VirtualAgentModel::factory()->published()->create();

    $response = app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

    expect($response->text)->toBe('Hello from the agent.');
    DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi');
});

it('runs an agent through the manager by slug', function () {
    DbAgent::fake(['Managed.']);
    VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

    expect(Cortex::runVirtualAgent('helper', 'Hi')->text)->toBe('Managed.');
});

describe('AC 18: the facade resolves within an owner', function (): void {
    beforeEach(function (): void {
        $this->first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $this->second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);

        VirtualAgentModel::factory()->published('Anyone reviews.')->create(['slug' => 'reviewer', 'description' => 'Unowned.']);
        VirtualAgentModel::factory()->published('First reviews.')->ownedBy($this->first)->create(['slug' => 'reviewer', 'description' => 'First.']);
        VirtualAgentModel::factory()->published('First drafts.')->ownedBy($this->first)->create(['slug' => 'drafter']);
    });

    afterEach(function (): void {
        // The owner migration's down() refuses a slug two owners share.
        DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->delete();
    });

    it('builds the owner\'s agent with owner:, and the unowned one without', function (): void {
        expect(Cortex::virtualAgent('reviewer', owner: $this->first)->instructions())->toBe('First reviews.')
            ->and(Cortex::virtualAgent('reviewer', owner: $this->first)->description())->toBe('First.')
            ->and(Cortex::virtualAgent('reviewer')->instructions())->toBe('Anyone reviews.')
            ->and(Cortex::virtualAgent('reviewer', owner: null)->instructions())->toBe('Anyone reviews.');
    });

    it('keeps positional calls working as in v3.0.2', function (): void {
        DbAgent::fake(['Positional.']);

        expect(Cortex::runVirtualAgent('reviewer', 'Hi')->text)->toBe('Positional.');

        DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Hi' && $prompt->agent->instructions() === 'Anyone reviews.');
    });

    it('runs the owner\'s agent with owner:', function (): void {
        DbAgent::fake(['Owned.']);

        expect(Cortex::runVirtualAgent('reviewer', 'Review this.', owner: $this->first)->text)->toBe('Owned.');

        DbAgent::assertPrompted(fn ($prompt): bool => $prompt->prompt === 'Review this.' && $prompt->agent->instructions() === 'First reviews.');
    });

    it('finds no owned agent without owner:', function (): void {
        Cortex::virtualAgent('drafter');
    })->throws(ModelNotFoundException::class);

    it('finds no agent of another owner, nor the unowned one, under an owner without that slug', function (): void {
        expect(fn () => Cortex::virtualAgent('drafter', owner: $this->second))->toThrow(ModelNotFoundException::class)
            ->and(fn () => Cortex::virtualAgent('reviewer', owner: $this->second))->toThrow(ModelNotFoundException::class)
            ->and(fn () => Cortex::runVirtualAgent('reviewer', 'Hi', owner: $this->second))->toThrow(ModelNotFoundException::class);
    });

    it('documents the owner: argument on the facade', function (): void {
        $docblock = (string) (new ReflectionClass(Cortex::class))->getDocComment();

        expect($docblock)->toContain('virtualAgent(string $slug, ?\Illuminate\Database\Eloquent\Model $owner = null)')
            ->and($docblock)->toContain('runVirtualAgent(string $slug, string $input, ?\Illuminate\Database\Eloquent\Model $owner = null)');
    });
});

describe('AC 11: sub-agents at run time', function (): void {
    beforeEach(function (): void {
        $this->first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $this->second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);
    });

    afterEach(function (): void {
        DB::table(Tables::name('virtual_agent_sub_agents'))->delete();
        DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->delete();
    });

    it('runs the owner\'s sub-agent over the unowned one with the same slug', function (): void {
        VirtualAgentModel::factory()->published()->create(['slug' => 'researcher', 'description' => 'Unowned.']);
        $owned = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'researcher', 'description' => 'First.']);
        $parent = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'lead']);
        $parent->subAgents()->attach($owned);

        expect(runtimeSubAgents($parent))->toBe([['researcher', 'First.']]);
    });

    it('falls back to the unowned sub-agent when the owner has none', function (): void {
        $unowned = VirtualAgentModel::factory()->published()->create(['slug' => 'researcher', 'description' => 'Unowned.']);
        $parent = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'lead']);
        $parent->subAgents()->attach($unowned);

        expect(runtimeSubAgents($parent))->toBe([['researcher', 'Unowned.']]);
    });

    it('refuses to run another owner\'s agent as a sub-agent, however the link was written', function (): void {
        $foreign = VirtualAgentModel::factory()->published()->ownedBy($this->second)->create(['slug' => 'researcher']);
        $parent = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'lead']);

        // A write that bypasses the actions' sub-agent rules.
        DB::table(Tables::name('virtual_agent_sub_agents'))->insert(['virtual_agent_id' => $parent->getKey(), 'sub_agent_id' => $foreign->getKey()]);

        app(AgentFactory::class)->make($parent->fresh() ?? $parent);
    })->throws(ForeignSubAgentException::class);

    it('refuses to run an owned agent as a sub-agent of an unowned one (D-017)', function (): void {
        $owned = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'researcher']);
        $parent = VirtualAgentModel::factory()->published()->create(['slug' => 'lead']);

        DB::table(Tables::name('virtual_agent_sub_agents'))->insert(['virtual_agent_id' => $parent->getKey(), 'sub_agent_id' => $owned->getKey()]);

        app(AgentFactory::class)->make($parent->fresh() ?? $parent);
    })->throws(ForeignSubAgentException::class);

    it('refuses an owned agent reached through an unowned sub-agent of another owner\'s agent', function (): void {
        $owned = VirtualAgentModel::factory()->published()->ownedBy($this->second)->create(['slug' => 'researcher']);
        $shared = VirtualAgentModel::factory()->published()->create(['slug' => 'shared']);
        $parent = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'lead']);
        $parent->subAgents()->attach($shared);

        DB::table(Tables::name('virtual_agent_sub_agents'))->insert(['virtual_agent_id' => $shared->getKey(), 'sub_agent_id' => $owned->getKey()]);

        app(AgentFactory::class)->make($parent->fresh() ?? $parent);
    })->throws(ForeignSubAgentException::class);
});
