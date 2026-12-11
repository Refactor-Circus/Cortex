<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\InvalidVirtualAgentOwnerException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use Workbench\App\Models\Organization;

/*
 * The owner on the virtual agent model (AC 2): the morph relation, the
 * `ownedBy()` scope on `owner_key`, and the `saving` hook that keeps
 * `owner_key` in step with the pair.
 */

beforeEach(function (): void {
    $this->morphMapBefore = Relation::$morphMap;
    $this->organization = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);
});

afterEach(function (): void {
    Relation::$morphMap = $this->morphMapBefore;
});

it('keys an owned agent by its owner and an unowned one by the empty key', function (): void {
    $owned = VirtualAgentModel::factory()->ownedBy($this->organization)->create(['slug' => 'reviewer']);
    $unowned = VirtualAgentModel::factory()->create(['slug' => 'reviewer']);

    expect($owned->owner_key)->toBe(Organization::class.':'.$this->organization->getKey())
        ->and($owned->fresh()?->owner_key)->toBe(Organization::class.':'.$this->organization->getKey())
        ->and($owned->owner?->is($this->organization))->toBeTrue()
        ->and($unowned->fresh()?->owner_key)->toBe('')
        ->and($unowned->owner)->toBeNull();
});

it('keys an owner by its morph alias when it has one', function (): void {
    Relation::morphMap(['workspace' => Organization::class]);

    $agent = VirtualAgentModel::factory()->ownedBy($this->organization)->create();

    expect($agent->owner_type)->toBe('workspace')
        ->and($agent->owner_key)->toBe('workspace:'.$this->organization->getKey())
        ->and($agent->fresh()?->owner?->is($this->organization))->toBeTrue();
});

it('recomputes the owner key when the owner type or id changes', function (): void {
    $other = Organization::query()->create(['name' => 'Other', 'slug' => 'other']);
    $agent = VirtualAgentModel::factory()->ownedBy($this->organization)->create();

    $agent->owner_id = (string) $other->getKey();
    $agent->save();

    expect($agent->fresh()?->owner_key)->toBe(Organization::class.':'.$other->getKey());

    $agent->owner_type = 'workspace';
    $agent->save();

    expect($agent->fresh()?->owner_key)->toBe('workspace:'.$other->getKey());

    $agent->owner_type = null;
    $agent->owner_id = null;
    $agent->save();

    expect($agent->fresh()?->owner_key)->toBe('');
});

it('recomputes a forged owner key on save', function (): void {
    $agent = VirtualAgentModel::factory()->ownedBy($this->organization)->create();

    $agent->owner_key = 'forged';
    $agent->save();

    expect($agent->fresh()?->owner_key)->toBe(Owners::keyFor($this->organization));
});

it('refuses half an owner pair', function (array $pair): void {
    $agent = VirtualAgentModel::factory()->make(['slug' => 'half']);
    $agent->forceFill($pair);

    expect(fn () => $agent->save())->toThrow(InvalidVirtualAgentOwnerException::class)
        ->and(VirtualAgentModel::query()->where('slug', 'half')->exists())->toBeFalse()
        ->and(is_subclass_of(InvalidVirtualAgentOwnerException::class, CortexException::class))->toBeTrue();
})->with([
    'type alone' => [['owner_type' => 'workspace', 'owner_id' => null]],
    'id alone' => [['owner_type' => null, 'owner_id' => '12']],
]);

it('refuses an owner type containing the key separator', function (): void {
    $agent = VirtualAgentModel::factory()->make(['slug' => 'colon']);
    $agent->forceFill(['owner_type' => 'team:workspace', 'owner_id' => '12']);

    expect(fn () => $agent->save())->toThrow(InvalidVirtualAgentOwnerException::class, 'may not contain')
        ->and(VirtualAgentModel::query()->where('slug', 'colon')->exists())->toBeFalse();
});

it('keeps the owner key out of mass assignment', function (): void {
    expect((new VirtualAgentModel)->getFillable())->not->toContain('owner_key');

    $agent = VirtualAgentModel::query()->create([
        'name' => 'Reviewer',
        'slug' => 'reviewer',
        'owner_key' => 'workspace:12',
    ]);

    expect($agent->fresh()?->owner_key)->toBe('');
});

it('scopes agents to one owner, or to none', function (): void {
    $other = Organization::query()->create(['name' => 'Other', 'slug' => 'other']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($this->organization)->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($this->organization)->create(['slug' => 'writer']);
    VirtualAgentModel::factory()->ownedBy($other)->create(['slug' => 'reviewer']);

    expect(VirtualAgentModel::query()->ownedBy($this->organization)->orderBy('slug')->pluck('slug')->all())->toBe(['reviewer', 'writer'])
        ->and(VirtualAgentModel::query()->ownedBy($other)->pluck('slug')->all())->toBe(['reviewer'])
        ->and(VirtualAgentModel::query()->ownedBy(null)->sole()->owner_type)->toBeNull();
});

it('fits the longest allowed owner pair in the owner key column', function (): void {
    $alias = str_repeat('w', Owners::TYPE_LENGTH);
    Relation::morphMap([$alias => Organization::class]);

    $agent = VirtualAgentModel::factory()->make();
    $agent->forceFill(['owner_type' => $alias, 'owner_id' => str_repeat('9', Owners::ID_LENGTH)]);
    $agent->save();

    expect(mb_strlen($agent->fresh()->owner_key ?? ''))->toBe(Owners::TYPE_LENGTH + 1 + Owners::ID_LENGTH)
        ->and(mb_strlen($agent->owner_key))->toBeLessThanOrEqual(Owners::KEY_LENGTH);
});

it('does not recompute the owner key on writes that bypass the model', function (): void {
    $agent = VirtualAgentModel::factory()->ownedBy($this->organization)->create();
    $table = Tables::name('virtual_agents');

    // A query-builder update changes the pair but leaves the key stale.
    VirtualAgentModel::query()->whereKey($agent->getKey())->update(['owner_id' => 'moved']);
    DB::table($table)->where('id', $agent->getKey())->update(['owner_type' => 'workspace']);

    expect($agent->fresh()?->owner_key)->toBe(Owners::keyFor($this->organization));

    // An insert gets the column default whatever pair it names.
    DB::table($table)->insert([
        'id' => (string) Str::ulid(),
        'name' => 'Raw',
        'slug' => 'raw',
        'owner_type' => 'workspace',
        'owner_id' => '12',
        'tools' => '[]',
        'concrete_sub_agents' => '[]',
    ]);

    expect(VirtualAgentModel::query()->where('slug', 'raw')->sole()->owner_key)->toBe('');
});
