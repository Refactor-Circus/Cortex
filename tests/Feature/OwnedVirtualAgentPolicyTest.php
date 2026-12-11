<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Cortex\Tests\Fixtures\Policies\LegacySignatureVirtualAgentPolicy;
use RefactorCircus\Cortex\Tests\Fixtures\Policies\OwnerUnawareVirtualAgentPolicy;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * Owner-aware authorization of virtual agents (AC 13, 14, 15, 17): unowned
 * agents keep the v3.0.2 abilities; owned agents are asked the owner-aware
 * ones (`viewAnyOwned`, `createOwned`, `viewOwned`, `runOwned`,
 * `updateOwned`, `deleteOwned`, `publishOwned`) with the hybrid rule: the
 * ability in the owner's scope (Keystone `Permissions`), or `view` /
 * `update` on the owner by the owner's own rule. Keystone's fake permissions
 * grant nothing unless a test says so; the owner's rule is a Gate ability
 * the test switches, which answers guests too, so the policy itself must
 * refuse them.
 */

beforeEach(function (): void {
    FakePermissions::install();

    $this->ownerRule = $rule = new ArrayObject(['view' => false, 'update' => false]);

    foreach (['view', 'update'] as $ability) {
        Gate::define($ability, fn (?Authenticatable $user, mixed $model = null): bool => $model instanceof OwnerModel && $rule[$ability] === true);
    }

    $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->other = OwnerModel::query()->create(['name' => 'Other', 'slug' => 'other']);
    $this->member = new GenericUser(['id' => 1, 'name' => 'Member']);
});

/**
 * A published agent of the owner, or of none. Slugs stay distinct across
 * owners here: the suite rolls the migrations back after each test, and the
 * owner migration's `down()` refuses a slug shared by two owners.
 */
function ownedAgentPolicyAgent(?OwnerModel $owner, ?string $slug = null): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create($slug === null ? [] : ['slug' => $slug]);
}

/**
 * Point `VirtualAgentModel` at another policy in `cortex.policies` and
 * register the policies again, as the provider does on boot.
 *
 * @param  class-string  $policy
 */
function ownedAgentPolicyUse(string $policy): void
{
    config()->set('cortex.policies.'.VirtualAgentModel::class, $policy);

    $provider = app()->getProvider(CortexServiceProvider::class);

    (fn () => $this->registerPolicies())->call($provider);
}

/**
 * Every owner-aware answer for one owned agent and its owner, through the
 * Gate, including its prompt versions.
 *
 * @return array<string, bool>
 */
function ownedAgentPolicyAnswers(?Authenticatable $user, VirtualAgentModel $agent, ?OwnerModel $owner = null): array
{
    $gate = Gate::forUser($user);
    $version = $agent->versions()->firstOrFail();
    $answers = [];

    if ($owner !== null) {
        $answers['viewAnyOwned'] = $gate->allows('viewAnyOwned', [VirtualAgentModel::class, $owner]);
        $answers['createOwned'] = $gate->allows('createOwned', [VirtualAgentModel::class, $owner]);
    }

    foreach (['viewOwned', 'runOwned', 'updateOwned', 'deleteOwned', 'publishOwned'] as $ability) {
        $answers[$ability] = $gate->allows($ability, $agent);
    }

    return [
        ...$answers,
        'versions.viewAny' => $gate->allows('viewAny', [VirtualAgentVersionModel::class, $agent]),
        'versions.view' => $gate->allows('view', $version),
        'versions.create' => $gate->allows('create', [VirtualAgentVersionModel::class, $agent]),
        'versions.publish' => $gate->allows('publish', $version),
    ];
}

/**
 * The v3.0.2 answers for an agent and its versions, through the Gate.
 *
 * @return array<string, bool>
 */
function ownedAgentPolicyUnownedAnswers(?Authenticatable $user, VirtualAgentModel $agent): array
{
    $gate = Gate::forUser($user);
    $version = $agent->versions()->firstOrFail();

    return [
        'viewAny' => $gate->allows('viewAny', VirtualAgentModel::class),
        'create' => $gate->allows('create', VirtualAgentModel::class),
        'view' => $gate->allows('view', $agent),
        'run' => $gate->allows('run', $agent),
        'update' => $gate->allows('update', $agent),
        'delete' => $gate->allows('delete', $agent),
        'versions.viewAny' => $gate->allows('viewAny', [VirtualAgentVersionModel::class, $agent]),
        'versions.view' => $gate->allows('view', $version),
        'versions.create' => $gate->allows('create', [VirtualAgentVersionModel::class, $agent]),
        'versions.publish' => $gate->allows('publish', $version),
    ];
}

/**
 * @param  list<string>  $true
 * @return array<string, bool>
 */
function ownedAgentPolicyExpect(array $answers, array $true): array
{
    $expected = [];

    foreach (array_keys($answers) as $ability) {
        $expected[$ability] = in_array($ability, $true, true);
    }

    return $expected;
}

/**
 * The checks `view` on the owner, or `.view` / `.run` in its scope, opens.
 *
 * @return list<string>
 */
function ownedAgentPolicyViewSide(): array
{
    return ['viewAnyOwned', 'viewOwned', 'runOwned', 'versions.viewAny', 'versions.view'];
}

/**
 * The checks `update` on the owner opens.
 *
 * @return list<string>
 */
function ownedAgentPolicyUpdateSide(): array
{
    return ['createOwned', 'updateOwned', 'deleteOwned', 'publishOwned', 'versions.create', 'versions.publish'];
}

/**
 * @return list<string>
 */
function ownedAgentPolicyAbilities(): array
{
    return [
        'cortex.virtual-agents.view',
        'cortex.virtual-agents.create',
        'cortex.virtual-agents.update',
        'cortex.virtual-agents.delete',
        'cortex.virtual-agents.run',
    ];
}

it('leaves unowned agents to the v3.0.2 abilities, whatever any owner allows', function (): void {
    $agent = ownedAgentPolicyAgent(null);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;

    $none = ownedAgentPolicyUnownedAnswers($this->member, $agent);

    expect($none)->toBe(ownedAgentPolicyExpect($none, []))
        ->and(ownedAgentPolicyUnownedAnswers(null, $agent))->toBe(ownedAgentPolicyExpect($none, []));

    // A grant in an owner's scope opens nothing without an owner.
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability, $this->owner);
    }

    expect(ownedAgentPolicyUnownedAnswers($this->member, $agent))->toBe(ownedAgentPolicyExpect($none, []));

    // Each global ability opens exactly its v3.0.2 checks.
    $permissions->grant($this->member, 'cortex.virtual-agents.view');

    expect(ownedAgentPolicyUnownedAnswers($this->member, $agent))
        ->toBe(ownedAgentPolicyExpect($none, ['viewAny', 'view', 'versions.viewAny', 'versions.view']));

    $permissions->grant($this->member, 'cortex.virtual-agents.run')
        ->grant($this->member, 'cortex.virtual-agents.update');

    expect(ownedAgentPolicyUnownedAnswers($this->member, $agent))
        ->toBe(ownedAgentPolicyExpect($none, ['viewAny', 'view', 'run', 'update', 'versions.viewAny', 'versions.view', 'versions.create', 'versions.publish']));

    $permissions->grant($this->member, 'cortex.virtual-agents.create')
        ->grant($this->member, 'cortex.virtual-agents.delete');

    expect(ownedAgentPolicyUnownedAnswers($this->member, $agent))->toBe(ownedAgentPolicyExpect($none, array_keys($none)))
        ->and(ownedAgentPolicyUnownedAnswers(null, $agent))->toBe(ownedAgentPolicyExpect($none, []));
});

it('answers the per-agent owner-aware abilities of an unowned agent as their v3.0.2 counterparts', function (): void {
    $agent = ownedAgentPolicyAgent(null);
    $permissions = FakePermissions::install();

    expect(ownedAgentPolicyAnswers($this->member, $agent))->each->toBeFalse();

    $permissions->grant($this->member, 'cortex.virtual-agents.view')
        ->grant($this->member, 'cortex.virtual-agents.update');

    $answers = ownedAgentPolicyAnswers($this->member, $agent);

    expect($answers)->toBe(ownedAgentPolicyExpect($answers, [
        'viewOwned', 'updateOwned', 'publishOwned', 'versions.viewAny', 'versions.view', 'versions.create', 'versions.publish',
    ]));
});

it('refuses a user with neither the ability in the owner\'s scope nor the owner\'s rule', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeFalse();
});

it('lets the owner\'s view rule alone view and run its agents, and its update rule alone change them', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $this->ownerRule['view'] = true;

    $answers = ownedAgentPolicyAnswers($this->member, $agent, $this->owner);

    expect($answers)->toBe(ownedAgentPolicyExpect($answers, ownedAgentPolicyViewSide()));

    $this->ownerRule['view'] = false;
    $this->ownerRule['update'] = true;

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))
        ->toBe(ownedAgentPolicyExpect($answers, ownedAgentPolicyUpdateSide()));
});

it('lets the abilities in the owner\'s scope alone act on that owner\'s agents only', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $foreign = ownedAgentPolicyAgent($this->other);
    $unowned = ownedAgentPolicyAgent(null);
    $permissions = FakePermissions::install();

    // One ability at a time opens exactly its checks.
    $permissions->grant($this->member, 'cortex.virtual-agents.run', $this->owner);
    $answers = ownedAgentPolicyAnswers($this->member, $agent, $this->owner);

    expect($answers)->toBe(ownedAgentPolicyExpect($answers, ['runOwned']));

    $permissions->grant($this->member, 'cortex.virtual-agents.view', $this->owner);

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))
        ->toBe(ownedAgentPolicyExpect($answers, ownedAgentPolicyViewSide()));

    $permissions->grant($this->member, 'cortex.virtual-agents.update', $this->owner);

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))
        ->toBe(ownedAgentPolicyExpect($answers, [...ownedAgentPolicyViewSide(), 'updateOwned', 'publishOwned', 'versions.create', 'versions.publish']));

    $permissions->grant($this->member, 'cortex.virtual-agents.create', $this->owner)
        ->grant($this->member, 'cortex.virtual-agents.delete', $this->owner);

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeTrue()
        ->and(ownedAgentPolicyAnswers($this->member, $foreign, $this->other))->each->toBeFalse()
        ->and(ownedAgentPolicyUnownedAnswers($this->member, $unowned))->each->toBeFalse();
});

it('allows a user with both the abilities in the owner\'s scope and the owner\'s rule', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability, $this->owner);
    }

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeTrue();
});

it('lets a holder of the global abilities act on every owner\'s agents (D-015)', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $foreign = ownedAgentPolicyAgent($this->other);
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability);
    }

    expect(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeTrue()
        ->and(ownedAgentPolicyAnswers($this->member, $foreign, $this->other))->each->toBeTrue();
});

it('refuses guests every owned agent, even when the owner\'s rule lets them in', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;

    expect(Gate::forUser(null)->allows('view', $this->owner))->toBeTrue()
        ->and(ownedAgentPolicyAnswers(null, $agent, $this->owner))->each->toBeFalse();
});

it('refuses everyone an agent whose owner row is gone or whose owner type names no model', function (): void {
    $orphan = ownedAgentPolicyAgent($this->owner);
    $unmapped = ownedAgentPolicyAgent($this->other, 'unmapped');
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability)->grant($this->member, $ability, $this->owner);
    }

    $this->owner->delete();
    $unmapped->owner_type = 'retired-alias';
    $unmapped->save();

    expect(ownedAgentPolicyAnswers($this->member, $orphan->fresh() ?? $orphan))->each->toBeFalse()
        ->and(ownedAgentPolicyAnswers($this->member, $unmapped->fresh() ?? $unmapped))->each->toBeFalse();
});

it('answers the v3.0.2 abilities of an owned agent by the global ability alone', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability, $this->owner);
    }

    $gate = Gate::forUser($this->member);

    expect($gate->allows('view', $agent))->toBeFalse()
        ->and($gate->allows('run', $agent))->toBeFalse()
        ->and($gate->allows('update', $agent))->toBeFalse()
        ->and($gate->allows('delete', $agent))->toBeFalse();
});

it('keeps viewAny and create without an owner, and lists and creates within one through the new abilities (D-014)', function (): void {
    $policy = new ReflectionClass(VirtualAgentPolicy::class);

    expect($policy->getMethod('viewAny')->getNumberOfParameters())->toBe(1)
        ->and($policy->getMethod('create')->getNumberOfParameters())->toBe(1)
        ->and($policy->getMethod('viewAnyOwned')->getNumberOfRequiredParameters())->toBe(2)
        ->and($policy->getMethod('createOwned')->getNumberOfRequiredParameters())->toBe(2);

    $this->ownerRule['view'] = true;
    $gate = Gate::forUser($this->member);

    expect($gate->allows('viewAnyOwned', [VirtualAgentModel::class, $this->owner]))->toBeTrue()
        ->and($gate->allows('createOwned', [VirtualAgentModel::class, $this->owner]))->toBeFalse()
        ->and($gate->allows('viewAny', VirtualAgentModel::class))->toBeFalse();

    $this->ownerRule['update'] = true;

    expect($gate->allows('createOwned', [VirtualAgentModel::class, $this->owner]))->toBeTrue()
        ->and($gate->allows('create', VirtualAgentModel::class))->toBeFalse();
});

it('loads a host subclass overriding the v3.0.2 signatures, which inherits the owner-aware abilities', function (): void {
    ownedAgentPolicyUse(LegacySignatureVirtualAgentPolicy::class);

    $agent = ownedAgentPolicyAgent($this->owner);
    $unowned = ownedAgentPolicyAgent(null);

    expect(Gate::getPolicyFor(VirtualAgentModel::class))->toBeInstanceOf(LegacySignatureVirtualAgentPolicy::class)
        ->and(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeFalse();

    $this->ownerRule['view'] = true;
    $answers = ownedAgentPolicyAnswers($this->member, $agent, $this->owner);

    expect($answers)->toBe(ownedAgentPolicyExpect($answers, ownedAgentPolicyViewSide()));

    FakePermissions::install()->grant($this->member, 'cortex.virtual-agents.view');

    expect(Gate::forUser($this->member)->allows('viewAny', VirtualAgentModel::class))->toBeTrue()
        ->and(Gate::forUser($this->member)->allows('view', $unowned))->toBeTrue()
        ->and(Gate::forUser($this->member)->allows('update', $unowned))->toBeFalse();
});

it('refuses every owned-agent operation through an owner-unaware host policy, while unowned agents still pass', function (): void {
    ownedAgentPolicyUse(OwnerUnawareVirtualAgentPolicy::class);

    $agent = ownedAgentPolicyAgent($this->owner);
    $unowned = ownedAgentPolicyAgent(null);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (ownedAgentPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability)->grant($this->member, $ability, $this->owner);
    }

    expect(Gate::getPolicyFor(VirtualAgentModel::class))->toBeInstanceOf(OwnerUnawareVirtualAgentPolicy::class)
        ->and(ownedAgentPolicyAnswers($this->member, $agent, $this->owner))->each->toBeFalse()
        ->and(ownedAgentPolicyAnswers(null, $agent, $this->owner))->each->toBeFalse()
        ->and(ownedAgentPolicyUnownedAnswers($this->member, $unowned))->each->toBeTrue();
});

it('defers version checks to the agent: the v3.0.2 abilities without an owner, the owner-aware ones with one', function (): void {
    $agent = ownedAgentPolicyAgent($this->owner, 'reviewer');
    $unowned = ownedAgentPolicyAgent(null, 'shared');

    /** @var list<string> $asked */
    $asked = [];

    Gate::after(function (?Authenticatable $user, string $ability, mixed $result, array $arguments) use (&$asked): void {
        if (($arguments[0] ?? null) instanceof VirtualAgentModel) {
            $asked[] = $ability.' '.$arguments[0]->slug;
        }
    });

    $agentVersion = $agent->versions()->firstOrFail();
    $unownedVersion = $unowned->versions()->firstOrFail();
    $gate = Gate::forUser($this->member);

    $gate->allows('viewAny', [VirtualAgentVersionModel::class, $agent]);
    $gate->allows('view', $agentVersion);
    $gate->allows('create', [VirtualAgentVersionModel::class, $agent]);
    $gate->allows('publish', $agentVersion);

    $gate->allows('viewAny', [VirtualAgentVersionModel::class, $unowned]);
    $gate->allows('view', $unownedVersion);
    $gate->allows('create', [VirtualAgentVersionModel::class, $unowned]);
    $gate->allows('publish', $unownedVersion);

    expect($asked)->toBe([
        'viewOwned reviewer',
        'viewOwned reviewer',
        'updateOwned reviewer',
        'publishOwned reviewer',
        'view shared',
        'view shared',
        'update shared',
        'update shared',
    ]);
});
