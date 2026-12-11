<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatingEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatedEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\InvalidVirtualServerOwnerException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Exceptions\ImmutableVersionException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use Workbench\App\Models\Organization;

/*
 * The virtual server models (AC 2): a `{Entity}{Hook}Event` for every
 * Eloquent hook, immutable versions, and the owner on the server: the morph
 * relation, the `ownedBy()` scope on `owner_key`, and the `saving` hook that
 * keeps `owner_key` in step with the pair, as on virtual agents.
 */

/**
 * The Eloquent hooks a model without soft deletes has.
 *
 * @return list<string>
 */
function virtualServerModelHooks(): array
{
    return ['retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating'];
}

/**
 * Record every lifecycle event about one model class, by hook.
 *
 * @param  class-string  $model
 * @return ArrayObject<int, string>
 */
function virtualServerModelSeen(string $model): ArrayObject
{
    /** @var ArrayObject<int, string> $seen */
    $seen = new ArrayObject;

    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use ($model, $seen): void {
        if ($event->model() instanceof $model) {
            $seen->append($event->hook());
        }
    });

    return $seen;
}

beforeEach(function (): void {
    $this->morphMapBefore = Relation::$morphMap;
    $this->organization = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);
});

afterEach(function (): void {
    Relation::$morphMap = $this->morphMapBefore;
});

it('fires an event for every lifecycle hook of a server', function (): void {
    $seen = virtualServerModelSeen(VirtualServerModel::class);

    $server = VirtualServerModel::factory()->create();
    $server->name = 'Renamed';
    $server->save();
    VirtualServerModel::query()->find($server->getKey());
    $server->replicate();
    $server->delete();

    expect(array_values(array_unique($seen->getArrayCopy())))->toEqualCanonicalizing(virtualServerModelHooks());
});

it('fires an event for every lifecycle hook of a version, the refused ones included', function (): void {
    $seen = virtualServerModelSeen(VirtualServerVersionModel::class);

    $version = VirtualServerVersionModel::factory()->create();
    VirtualServerVersionModel::query()->find($version->getKey());
    $version->replicate();

    // The listeners hear the attempt before the model refuses it.
    $version->content = 'Changed.';
    expect(fn () => $version->save())->toThrow(ImmutableVersionException::class);
    expect(fn () => $version->delete())->toThrow(ImmutableVersionException::class);

    // A version is never updated or deleted, so fire those two by hand.
    (fn () => $this->fireModelEvent('updated', false))->call($version);
    (fn () => $this->fireModelEvent('deleted', false))->call($version);

    expect(array_values(array_unique($seen->getArrayCopy())))->toEqualCanonicalizing(virtualServerModelHooks());
});

it('carries the model on the event, under the entity\'s name', function (): void {
    Event::fake([VirtualServerVersionCreatedEvent::class]);

    $server = VirtualServerModel::factory()->published()->create();

    Event::assertDispatched(
        VirtualServerVersionCreatedEvent::class,
        fn (VirtualServerVersionCreatedEvent $event): bool => $event->version->virtual_server_id === $server->id
            && $event->model() === $event->version
            && $event->hook() === 'created',
    );
});

it('lets a creating listener stop a server being created', function (): void {
    Event::listen(VirtualServerCreatingEvent::class, fn (): bool => false);

    $server = new VirtualServerModel(['name' => 'Support', 'slug' => 'support']);

    expect($server->save())->toBeFalse()
        ->and(VirtualServerModel::query()->count())->toBe(0);
});

it('refuses to change or delete a version in place', function (): void {
    $version = VirtualServerVersionModel::factory()->create(['content' => 'Original.']);

    $version->content = 'Changed.';

    expect(fn () => $version->save())->toThrow(ImmutableVersionException::class, 'immutable')
        ->and(fn () => $version->fresh()?->delete())->toThrow(ImmutableVersionException::class, 'immutable')
        ->and($version->fresh()?->content)->toBe('Original.')
        ->and(is_subclass_of(ImmutableVersionException::class, CortexException::class))->toBeTrue();
});

it('deletes its versions and pivot rows with the server', function (): void {
    $server = VirtualServerModel::factory()->published()->create();
    $server->virtualAgents()->attach(VirtualAgentModel::factory()->create());

    $server->delete();

    expect(VirtualServerVersionModel::query()->count())->toBe(0)
        ->and(DB::table(Tables::name('virtual_server_agents'))->count())->toBe(0);
});

it('relates a server to its versions, its published version and its virtual agents', function (): void {
    $server = VirtualServerModel::factory()->published('Use the tools.')->create();
    $agent = VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    $server->virtualAgents()->attach($agent);

    $fresh = $server->fresh();

    expect($fresh?->versions()->count())->toBe(1)
        ->and($fresh?->publishedVersion?->content)->toBe('Use the tools.')
        ->and($fresh?->publishedVersion?->virtualServer?->is($server))->toBeTrue()
        ->and($fresh?->virtualAgents->pluck('slug')->all())->toBe(['reviewer']);
});

it('casts the tool and concrete agent lists, which default to empty', function (): void {
    $server = VirtualServerModel::query()->create(['name' => 'Support', 'slug' => 'support']);

    expect($server->fresh()?->tools)->toBe([])
        ->and($server->fresh()?->concrete_agents)->toBe([]);

    $server->update(['tools' => ['echo', 'acme__lookup'], 'concrete_agents' => ['echo-agent']]);

    expect($server->fresh()?->tools)->toBe(['echo', 'acme__lookup'])
        ->and($server->fresh()?->concrete_agents)->toBe(['echo-agent']);
});

it('resolves its tables through cortex.tables', function (): void {
    config()->set('cortex.tables', ['virtual_servers' => 'crm_servers']);

    expect((new VirtualServerModel)->getTable())->toBe('crm_servers')
        ->and((new VirtualServerVersionModel)->getTable())->toBe('cortex_virtual_server_versions')
        ->and((new VirtualServerModel)->virtualAgents()->getTable())->toBe('cortex_virtual_server_agents');
});

it('keys an owned server by its owner and an unowned one by the empty key', function (): void {
    $owned = VirtualServerModel::factory()->ownedBy($this->organization)->create(['slug' => 'support']);
    $unowned = VirtualServerModel::factory()->create(['slug' => 'support']);

    expect($owned->owner_key)->toBe(Organization::class.':'.$this->organization->getKey())
        ->and($owned->fresh()?->owner_key)->toBe(Organization::class.':'.$this->organization->getKey())
        ->and($owned->owner?->is($this->organization))->toBeTrue()
        ->and($unowned->fresh()?->owner_key)->toBe('')
        ->and($unowned->owner)->toBeNull();
});

it('keys an owner by its morph alias when it has one', function (): void {
    Relation::morphMap(['workspace' => Organization::class]);

    $server = VirtualServerModel::factory()->ownedBy($this->organization)->create();

    expect($server->owner_type)->toBe('workspace')
        ->and($server->owner_key)->toBe('workspace:'.$this->organization->getKey())
        ->and($server->fresh()?->owner?->is($this->organization))->toBeTrue();
});

it('recomputes the owner key when the owner type or id changes', function (): void {
    $other = Organization::query()->create(['name' => 'Other', 'slug' => 'other']);
    $server = VirtualServerModel::factory()->ownedBy($this->organization)->create();

    $server->owner_id = (string) $other->getKey();
    $server->save();

    expect($server->fresh()?->owner_key)->toBe(Organization::class.':'.$other->getKey());

    $server->owner_type = 'workspace';
    $server->save();

    expect($server->fresh()?->owner_key)->toBe('workspace:'.$other->getKey());

    $server->owner_type = null;
    $server->owner_id = null;
    $server->save();

    expect($server->fresh()?->owner_key)->toBe('');
});

it('recomputes a forged owner key on save', function (): void {
    $server = VirtualServerModel::factory()->ownedBy($this->organization)->create();

    $server->owner_key = 'forged';
    $server->save();

    expect($server->fresh()?->owner_key)->toBe(Owners::keyFor($this->organization));
});

it('refuses half an owner pair', function (array $pair): void {
    $server = VirtualServerModel::factory()->make(['slug' => 'half']);
    $server->forceFill($pair);

    expect(fn () => $server->save())->toThrow(InvalidVirtualServerOwnerException::class, 'both owner_type and owner_id')
        ->and(VirtualServerModel::query()->where('slug', 'half')->exists())->toBeFalse()
        ->and(is_subclass_of(InvalidVirtualServerOwnerException::class, CortexException::class))->toBeTrue();
})->with([
    'type alone' => [['owner_type' => 'workspace', 'owner_id' => null]],
    'id alone' => [['owner_type' => null, 'owner_id' => '12']],
]);

it('refuses an owner type containing the key separator', function (): void {
    $server = VirtualServerModel::factory()->make(['slug' => 'colon']);
    $server->forceFill(['owner_type' => 'team:workspace', 'owner_id' => '12']);

    expect(fn () => $server->save())->toThrow(InvalidVirtualServerOwnerException::class, 'may not contain')
        ->and(VirtualServerModel::query()->where('slug', 'colon')->exists())->toBeFalse();
});

it('keeps the owner pair and key out of mass assignment', function (): void {
    expect((new VirtualServerModel)->getFillable())->not->toContain('owner_key')
        ->not->toContain('owner_type')
        ->not->toContain('owner_id');

    $server = VirtualServerModel::query()->create([
        'name' => 'Support',
        'slug' => 'support',
        'owner_type' => 'workspace',
        'owner_id' => '12',
        'owner_key' => 'workspace:12',
    ]);

    expect($server->fresh()?->owner_key)->toBe('')
        ->and($server->fresh()?->owner_type)->toBeNull();
});

it('scopes servers to one owner, or to none', function (): void {
    $other = Organization::query()->create(['name' => 'Other', 'slug' => 'other']);

    VirtualServerModel::factory()->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($this->organization)->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($this->organization)->create(['slug' => 'sales']);
    VirtualServerModel::factory()->ownedBy($other)->create(['slug' => 'support']);

    expect(VirtualServerModel::query()->ownedBy($this->organization)->orderBy('slug')->pluck('slug')->all())->toBe(['sales', 'support'])
        ->and(VirtualServerModel::query()->ownedBy($other)->pluck('slug')->all())->toBe(['support'])
        ->and(VirtualServerModel::query()->ownedBy(null)->sole()->owner_type)->toBeNull();
});

it('does not recompute the owner key on writes that bypass the model', function (): void {
    $server = VirtualServerModel::factory()->ownedBy($this->organization)->create();
    $table = Tables::name('virtual_servers');

    VirtualServerModel::query()->whereKey($server->getKey())->update(['owner_id' => 'moved']);

    expect($server->fresh()?->owner_key)->toBe(Owners::keyFor($this->organization));

    DB::table($table)->insert([
        'id' => (string) Str::ulid(),
        'name' => 'Raw',
        'slug' => 'raw',
        'owner_type' => 'workspace',
        'owner_id' => '12',
    ]);

    expect(VirtualServerModel::query()->where('slug', 'raw')->sole()->owner_key)->toBe('');
});
