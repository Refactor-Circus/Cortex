<?php

declare(strict_types=1);

use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\CreateConcreteAgentVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\PublishConcreteAgentVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\CreateConcreteAgentVersionData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\CreateMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\DeleteMcpInstructionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\PublishMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\CreateMcpInstructionVersionData;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpInstructionOverrides;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Actions\DeleteToolDescriptionAction;
use RefactorCircus\Cortex\Domains\Tool\Actions\PublishToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentVersionAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\DeleteVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\PublishVirtualAgentVersionAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentVersionData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;

afterEach(function (): void {
    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->delete();
});

function freshAgentInstructions(VirtualAgentModel $agent): string
{
    return app(AgentFactory::class)->make($agent->fresh(['publishedVersion', 'subAgents']))->instructions();
}

/**
 * The agent's prompt key, from the key builder.
 */
function agentCacheKey(VirtualAgentModel $agent): string
{
    return app(PublicationCache::class)->virtualAgentKey($agent->owner_key, (string) $agent->getKey());
}

/**
 * An agent of the owner (or of none) with one published prompt, written
 * through the publishing action.
 */
function publishedAgentOf(?OwnerModel $owner, string $slug, string $prompt): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory();
    $agent = ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug]);

    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: $prompt, publish: true));

    return $agent->fresh() ?? $agent;
}

/**
 * The instructions the agent ran with when the facade ran it by slug. Each
 * run sends its own input, so its recorded prompt is told apart from the
 * runs before it.
 */
function instructionsRunBySlug(string $slug, ?OwnerModel $owner): string
{
    $input = 'run-'.Str::ulid();
    $ran = null;

    DbAgent::fake(['Done.']);

    Cortex::runVirtualAgent($slug, $input, owner: $owner);

    DbAgent::assertPrompted(function ($prompt) use ($input, &$ran): bool {
        if ($prompt->prompt !== $input) {
            return false;
        }

        $ran = (string) $prompt->agent->instructions();

        return true;
    });

    return (string) $ran;
}

describe('AC 19: the key includes the owner', function (): void {
    it('never shares a cached prompt between two owners\' agents with one slug', function (): void {
        $first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);

        $firstAgent = publishedAgentOf($first, 'reviewer', 'First reviews.');
        $secondAgent = publishedAgentOf($second, 'reviewer', 'Second reviews.');
        $unowned = publishedAgentOf(null, 'reviewer', 'Anyone reviews.');

        // Each run warms its own key; none answers with another's prompt.
        expect(instructionsRunBySlug('reviewer', $first))->toBe('First reviews.')
            ->and(instructionsRunBySlug('reviewer', $second))->toBe('Second reviews.')
            ->and(instructionsRunBySlug('reviewer', null))->toBe('Anyone reviews.')
            ->and(instructionsRunBySlug('reviewer', $first))->toBe('First reviews.')
            ->and(instructionsRunBySlug('reviewer', $second))->toBe('Second reviews.');

        $keys = [agentCacheKey($firstAgent), agentCacheKey($secondAgent), agentCacheKey($unowned)];

        expect(array_unique($keys))->toHaveCount(3);

        foreach ($keys as $key) {
            expect(Cache::store('array')->has($key))->toBeTrue();
        }
    });

    it('keys the same agent id differently under each owner key', function (): void {
        $cache = app(PublicationCache::class);
        $id = (string) Str::ulid();

        $keys = [
            $cache->virtualAgentKey('', $id),
            $cache->virtualAgentKey('workspace:1', $id),
            $cache->virtualAgentKey('workspace:2', $id),
        ];

        expect(array_unique($keys))->toHaveCount(3)
            ->and($cache->virtualAgentKey('workspace:1', $id))->toBe($keys[1]);
    });

    it('keeps the key short whatever the owner key holds', function (): void {
        $longest = str_repeat('t', 64).':'.str_repeat('9', 128);

        expect(strlen(app(PublicationCache::class)->virtualAgentKey($longest, (string) Str::ulid())))->toBeLessThanOrEqual(250);
    });
});

describe('AC 19: invalidation through the key builder', function (): void {
    it('invalidates the prompt on publish', function (bool $owned): void {
        $owner = $owned ? OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']) : null;
        $agent = publishedAgentOf($owner, 'reviewer', 'v1 instructions');
        $key = agentCacheKey($agent);

        expect(freshAgentInstructions($agent))->toBe('v1 instructions')
            ->and(Cache::store('array')->has($key))->toBeTrue();

        app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'v2 instructions'));

        expect(freshAgentInstructions($agent))->toBe('v1 instructions');

        app(PublishVirtualAgentVersionAction::class)->execute($agent->fresh() ?? $agent, 2);

        expect(Cache::store('array')->has($key))->toBeFalse()
            ->and(freshAgentInstructions($agent))->toBe('v2 instructions');
    })->with(['owned' => [true], 'unowned' => [false]]);

    it('invalidates the prompt on delete', function (bool $owned): void {
        $owner = $owned ? OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']) : null;
        $agent = publishedAgentOf($owner, 'reviewer', 'v1 instructions');
        $key = agentCacheKey($agent);

        expect(freshAgentInstructions($agent))->toBe('v1 instructions')
            ->and(Cache::store('array')->has($key))->toBeTrue();

        app(DeleteVirtualAgentAction::class)->execute($agent);

        expect(Cache::store('array')->has($key))->toBeFalse();
    })->with(['owned' => [true], 'unowned' => [false]]);

    it('leaves the other owner\'s prompt cached when one owner publishes', function (): void {
        $first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);
        $firstAgent = publishedAgentOf($first, 'reviewer', 'First v1.');
        $secondAgent = publishedAgentOf($second, 'reviewer', 'Second v1.');

        freshAgentInstructions($firstAgent);
        freshAgentInstructions($secondAgent);

        app(CreateVirtualAgentVersionAction::class)->execute($firstAgent, new CreateVirtualAgentVersionData(content: 'First v2.', publish: true));

        expect(Cache::store('array')->has(agentCacheKey($firstAgent)))->toBeFalse()
            ->and(Cache::store('array')->has(agentCacheKey($secondAgent)))->toBeTrue()
            ->and(freshAgentInstructions($firstAgent))->toBe('First v2.')
            ->and(freshAgentInstructions($secondAgent))->toBe('Second v1.');
    });
});

it('caches the published prompt until a new version is published', function () {
    $agent = VirtualAgentModel::factory()->create();
    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'v1 instructions', publish: true));

    expect(freshAgentInstructions($agent))->toBe('v1 instructions');

    // A write that bypasses the publishing actions is not seen — the cached
    // copy keeps serving until an action invalidates it.
    $rogue = $agent->versions()->create(['version' => 2, 'content' => 'rogue instructions']);
    $agent->published_version_id = $rogue->getKey();
    $agent->save();

    expect(freshAgentInstructions($agent))->toBe('v1 instructions');

    app(PublishVirtualAgentVersionAction::class)->execute($agent->fresh(), 2);

    expect(freshAgentInstructions($agent))->toBe('rogue instructions');
});

it('keeps the cached prompt until the publish commits, and after a rollback', function () {
    $agent = VirtualAgentModel::factory()->create();
    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'v1 instructions', publish: true));
    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'v2 instructions'));

    expect(freshAgentInstructions($agent))->toBe('v1 instructions');

    $key = agentCacheKey($agent);

    try {
        DB::transaction(function () use ($agent, $key): void {
            app(PublishVirtualAgentVersionAction::class)->execute($agent->fresh(), 2);

            expect(Cache::store('array')->has($key))->toBeTrue();

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
        //
    }

    expect(Cache::store('array')->has($key))->toBeTrue()
        ->and(freshAgentInstructions($agent))->toBe('v1 instructions');

    DB::transaction(function () use ($agent, $key): void {
        app(PublishVirtualAgentVersionAction::class)->execute($agent->fresh(), 2);

        expect(Cache::store('array')->has($key))->toBeTrue();
    });

    expect(freshAgentInstructions($agent))->toBe('v2 instructions');
});

it('caches concrete agent overrides until one is published', function () {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    $freshInstructions = function (): string {
        app()->forgetScopedInstances();

        return (string) app(EchoAgent::class)->instructions();
    };

    app(CreateConcreteAgentVersionAction::class)->execute('echo-agent', new CreateConcreteAgentVersionData(content: 'first', publish: true));

    expect($freshInstructions())->toBe('first');

    // Direct write bypassing the actions: cache keeps serving the old map.
    $override = ConcreteAgentOverrideModel::query()->where('agent', 'echo-agent')->firstOrFail();
    $rogue = $override->versions()->create(['version' => 2, 'content' => 'rogue']);
    $override->published_version_id = $rogue->getKey();
    $override->save();

    expect($freshInstructions())->toBe('first');

    app(PublishConcreteAgentVersionAction::class)->execute($override->fresh(), 2);

    expect($freshInstructions())->toBe('rogue');
});

it('caches the tool description override map until a version is published', function () {
    $registry = app(ToolRegistry::class);
    $registry->register('echo', EchoTool::class);

    app(CreateToolDescriptionVersionAction::class)->execute('echo', new CreateToolDescriptionVersionData(content: 'first', publish: true));

    $freshDescription = function () use ($registry): string {
        app()->forgetScopedInstances();

        return (string) $registry->get('echo')->description();
    };

    expect($freshDescription())->toBe('first');

    // Direct write bypassing the actions: cache keeps serving the old map.
    $description = ToolDescriptionModel::query()->where('tool', 'echo')->firstOrFail();
    $rogue = $description->versions()->create(['version' => 2, 'content' => 'rogue']);
    $description->published_version_id = $rogue->getKey();
    $description->save();

    expect($freshDescription())->toBe('first');

    app(PublishToolDescriptionVersionAction::class)->execute($description->fresh(), 2);

    expect($freshDescription())->toBe('rogue');
});

it('reads straight from the database when caching is disabled', function () {
    config()->set('cortex.cache.enabled', false);

    $agent = VirtualAgentModel::factory()->create();
    app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'v1 instructions', publish: true));

    expect(freshAgentInstructions($agent))->toBe('v1 instructions');

    // Even a rogue write bypassing the actions is visible immediately.
    $rogue = $agent->versions()->create(['version' => 2, 'content' => 'rogue instructions']);
    $agent->published_version_id = $rogue->getKey();
    $agent->save();

    expect(freshAgentInstructions($agent))->toBe('rogue instructions');
});

it('invalidates the override map when an override is deleted', function () {
    $registry = app(ToolRegistry::class);
    $registry->register('echo', EchoTool::class);

    app(CreateToolDescriptionVersionAction::class)->execute('echo', new CreateToolDescriptionVersionData(content: 'override', publish: true));

    app()->forgetScopedInstances();
    expect((string) $registry->get('echo')->description())->toBe('override');

    app(DeleteToolDescriptionAction::class)->execute(ToolDescriptionModel::query()->where('tool', 'echo')->firstOrFail());

    app()->forgetScopedInstances();
    expect((string) $registry->get('echo')->description())->toBe('Echoes back the given message.');
});

it('caches the mcp instruction override map until a version is published', function () {
    app(CreateMcpInstructionVersionAction::class)->execute('cortex', new CreateMcpInstructionVersionData(content: 'first', publish: true));

    $freshInstructions = function (): ?string {
        app()->forgetScopedInstances();

        return app(McpInstructionOverrides::class)->for('cortex');
    };

    expect($freshInstructions())->toBe('first');

    // Direct write bypassing the actions: cache keeps serving the old map.
    $instruction = McpInstructionModel::query()->where('server', 'cortex')->firstOrFail();
    $rogue = $instruction->versions()->create(['version' => 2, 'content' => 'rogue']);
    $instruction->published_version_id = $rogue->getKey();
    $instruction->save();

    expect($freshInstructions())->toBe('first');

    app(PublishMcpInstructionVersionAction::class)->execute($instruction->fresh(), 2);

    expect($freshInstructions())->toBe('rogue');
});

it('shares a redis hash tag between each cache key and its flexible created twin', function () {
    $cache = app(PublicationCache::class);

    $keys = [
        $cache->toolDescriptionsKey(),
        $cache->mcpInstructionsKey(),
        $cache->concreteAgentsKey(),
        agentCacheKey(VirtualAgentModel::factory()->create()),
        agentCacheKey(VirtualAgentModel::factory()->ownedBy(OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']))->create()),
    ];

    foreach ($keys as $key) {
        // Redis cluster hashes only the first {...} segment of a key, so the
        // key and its flexible() created twin must expose an identical tag.
        preg_match('/\{[^}]+\}/', $key, $keyTag);
        preg_match('/\{[^}]+\}/', 'illuminate:cache:flexible:created:'.$key, $twinTag);

        expect($keyTag)->not->toBeEmpty()
            ->and($twinTag[0])->toBe($keyTag[0]);
    }
});

it('falls back to the callback when the cache backend fails', function () {
    config()->set('cortex.cache.store', 'redis');

    $store = Mockery::mock(RedisStore::class);
    $repository = Mockery::mock(Repository::class);
    $repository->shouldReceive('getStore')->andReturn($store);
    $repository->shouldReceive('flexible')->andThrow(
        new TypeError('array_map(): Argument #2 ($array) must be of type array, false given'),
    );

    Cache::shouldReceive('store')->with('redis')->andReturn($repository);

    expect(app(PublicationCache::class)->remember('key', fn (): string => 'from-db'))->toBe('from-db');
});

it('invalidates the mcp instruction map when an override is deleted', function () {
    app(CreateMcpInstructionVersionAction::class)->execute('cortex', new CreateMcpInstructionVersionData(content: 'override', publish: true));

    app()->forgetScopedInstances();
    expect(app(McpInstructionOverrides::class)->for('cortex'))->toBe('override');

    app(DeleteMcpInstructionAction::class)->execute(McpInstructionModel::query()->where('server', 'cortex')->firstOrFail());

    app()->forgetScopedInstances();
    expect(app(McpInstructionOverrides::class)->for('cortex'))->toBeNull();
});
