<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerPolicy;
use RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerVersionPolicy;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Cortex\Tests\Fixtures\Policies\OwnerUnawareVirtualServerPolicy;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * Authorization of virtual servers (AC 9): unowned servers ask the global
 * `cortex.virtual-servers.*` abilities; owned servers are asked the
 * owner-aware abilities (`viewAnyOwned`, `createOwned`, `viewOwned`,
 * `updateOwned`, `deleteOwned`, `connectOwned`) with the hybrid rule: the
 * ability in the owner's scope, or `view` / `update` on the owner by the
 * owner's own rule; a global grant counts in every scope (NEX-11 D-015).
 * Keystone's fake permissions grant nothing unless a test says so; the
 * owner's rule is a Gate ability the test switches, which answers guests
 * too, so the policy itself must refuse them.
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
 * A server with a published version, of the owner or of none.
 */
function serverPolicyServer(?OwnerModel $owner, ?string $slug = null): VirtualServerModel
{
    $factory = VirtualServerModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create($slug === null ? [] : ['slug' => $slug]);
}

/**
 * Point `VirtualServerModel` at another policy in `cortex.policies` and
 * register the policies again, as the provider does on boot.
 *
 * @param  class-string  $policy
 */
function serverPolicyUse(string $policy): void
{
    config()->set('cortex.policies.'.VirtualServerModel::class, $policy);

    (fn () => $this->registerPolicies())->call(app()->getProvider(CortexServiceProvider::class));
}

/**
 * Every owner-aware answer for one server (and its owner, when given),
 * through the Gate, including its versions.
 *
 * @return array<string, bool>
 */
function serverPolicyAnswers(?Authenticatable $user, VirtualServerModel $server, ?OwnerModel $owner = null): array
{
    $gate = Gate::forUser($user);
    $version = $server->versions()->firstOrFail();
    $answers = [];

    if ($owner !== null) {
        $answers['viewAnyOwned'] = $gate->allows('viewAnyOwned', [VirtualServerModel::class, $owner]);
        $answers['createOwned'] = $gate->allows('createOwned', [VirtualServerModel::class, $owner]);
    }

    foreach (['viewOwned', 'updateOwned', 'deleteOwned', 'connectOwned'] as $ability) {
        $answers[$ability] = $gate->allows($ability, $server);
    }

    return [
        ...$answers,
        'versions.viewAny' => $gate->allows('viewAny', [VirtualServerVersionModel::class, $server]),
        'versions.view' => $gate->allows('view', $version),
        'versions.create' => $gate->allows('create', [VirtualServerVersionModel::class, $server]),
        'versions.publish' => $gate->allows('publish', $version),
    ];
}

/**
 * The answers for an unowned server and its versions, through the Gate.
 *
 * @return array<string, bool>
 */
function serverPolicyUnownedAnswers(?Authenticatable $user, VirtualServerModel $server): array
{
    $gate = Gate::forUser($user);
    $version = $server->versions()->firstOrFail();

    return [
        'viewAny' => $gate->allows('viewAny', VirtualServerModel::class),
        'create' => $gate->allows('create', VirtualServerModel::class),
        'view' => $gate->allows('view', $server),
        'update' => $gate->allows('update', $server),
        'delete' => $gate->allows('delete', $server),
        'connect' => $gate->allows('connect', $server),
        'versions.viewAny' => $gate->allows('viewAny', [VirtualServerVersionModel::class, $server]),
        'versions.view' => $gate->allows('view', $version),
        'versions.create' => $gate->allows('create', [VirtualServerVersionModel::class, $server]),
        'versions.publish' => $gate->allows('publish', $version),
    ];
}

/**
 * @param  array<string, bool>  $answers
 * @param  list<string>  $true
 * @return array<string, bool>
 */
function serverPolicyExpect(array $answers, array $true): array
{
    $expected = [];

    foreach (array_keys($answers) as $ability) {
        $expected[$ability] = in_array($ability, $true, true);
    }

    return $expected;
}

/**
 * The checks `view` on the owner opens.
 *
 * @return list<string>
 */
function serverPolicyViewSide(): array
{
    return ['viewAnyOwned', 'viewOwned', 'connectOwned', 'versions.viewAny', 'versions.view'];
}

/**
 * The checks `update` on the owner opens.
 *
 * @return list<string>
 */
function serverPolicyUpdateSide(): array
{
    return ['createOwned', 'updateOwned', 'deleteOwned', 'versions.create', 'versions.publish'];
}

/**
 * @return list<string>
 */
function serverPolicyAbilities(): array
{
    return [
        'cortex.virtual-servers.view',
        'cortex.virtual-servers.create',
        'cortex.virtual-servers.update',
        'cortex.virtual-servers.delete',
        'cortex.virtual-servers.connect',
    ];
}

it('asks the global abilities for unowned servers, whatever any owner allows', function (): void {
    $server = serverPolicyServer(null);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;

    $none = serverPolicyUnownedAnswers($this->member, $server);

    expect($none)->toBe(serverPolicyExpect($none, []))
        ->and(serverPolicyUnownedAnswers(null, $server))->toBe(serverPolicyExpect($none, []));

    // A grant in an owner's scope opens nothing without an owner.
    $permissions = FakePermissions::install();

    foreach (serverPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability, $this->owner);
    }

    expect(serverPolicyUnownedAnswers($this->member, $server))->toBe(serverPolicyExpect($none, []));

    // Each global ability opens exactly its checks.
    $permissions->grant($this->member, 'cortex.virtual-servers.view');

    expect(serverPolicyUnownedAnswers($this->member, $server))
        ->toBe(serverPolicyExpect($none, ['viewAny', 'view', 'versions.viewAny', 'versions.view']));

    $permissions->grant($this->member, 'cortex.virtual-servers.connect');

    expect(serverPolicyUnownedAnswers($this->member, $server))
        ->toBe(serverPolicyExpect($none, ['viewAny', 'view', 'connect', 'versions.viewAny', 'versions.view']));

    $permissions->grant($this->member, 'cortex.virtual-servers.update');

    expect(serverPolicyUnownedAnswers($this->member, $server))
        ->toBe(serverPolicyExpect($none, ['viewAny', 'view', 'connect', 'update', 'versions.viewAny', 'versions.view', 'versions.create', 'versions.publish']));

    $permissions->grant($this->member, 'cortex.virtual-servers.create')
        ->grant($this->member, 'cortex.virtual-servers.delete');

    expect(serverPolicyUnownedAnswers($this->member, $server))->toBe(serverPolicyExpect($none, array_keys($none)))
        ->and(serverPolicyUnownedAnswers(null, $server))->toBe(serverPolicyExpect($none, []));
});

it('answers the per-server owner-aware abilities of an unowned server as their unowned counterparts', function (): void {
    $server = serverPolicyServer(null);
    $permissions = FakePermissions::install();

    expect(serverPolicyAnswers($this->member, $server))->each->toBeFalse();

    $permissions->grant($this->member, 'cortex.virtual-servers.view')
        ->grant($this->member, 'cortex.virtual-servers.connect');

    $answers = serverPolicyAnswers($this->member, $server);

    expect($answers)->toBe(serverPolicyExpect($answers, ['viewOwned', 'connectOwned', 'versions.viewAny', 'versions.view']));

    $permissions->grant($this->member, 'cortex.virtual-servers.update')
        ->grant($this->member, 'cortex.virtual-servers.delete');

    expect(serverPolicyAnswers($this->member, $server))->each->toBeTrue();
});

it('refuses a user with neither the ability in the owner\'s scope nor the owner\'s rule', function (): void {
    $server = serverPolicyServer($this->owner);

    expect(serverPolicyAnswers($this->member, $server, $this->owner))->each->toBeFalse();
});

it('lets the owner\'s view rule alone view and connect to its servers, and its update rule alone change them', function (): void {
    $server = serverPolicyServer($this->owner);
    $this->ownerRule['view'] = true;

    $answers = serverPolicyAnswers($this->member, $server, $this->owner);

    expect($answers)->toBe(serverPolicyExpect($answers, serverPolicyViewSide()));

    $this->ownerRule['view'] = false;
    $this->ownerRule['update'] = true;

    expect(serverPolicyAnswers($this->member, $server, $this->owner))
        ->toBe(serverPolicyExpect($answers, serverPolicyUpdateSide()));
});

it('lets the abilities in the owner\'s scope alone act on that owner\'s servers only', function (): void {
    $server = serverPolicyServer($this->owner);
    $foreign = serverPolicyServer($this->other);
    $unowned = serverPolicyServer(null);
    $permissions = FakePermissions::install();

    // One ability at a time opens exactly its checks.
    $permissions->grant($this->member, 'cortex.virtual-servers.connect', $this->owner);
    $answers = serverPolicyAnswers($this->member, $server, $this->owner);

    expect($answers)->toBe(serverPolicyExpect($answers, ['connectOwned']));

    $permissions->grant($this->member, 'cortex.virtual-servers.view', $this->owner);

    expect(serverPolicyAnswers($this->member, $server, $this->owner))
        ->toBe(serverPolicyExpect($answers, serverPolicyViewSide()));

    $permissions->grant($this->member, 'cortex.virtual-servers.update', $this->owner);

    expect(serverPolicyAnswers($this->member, $server, $this->owner))
        ->toBe(serverPolicyExpect($answers, [...serverPolicyViewSide(), 'updateOwned', 'versions.create', 'versions.publish']));

    $permissions->grant($this->member, 'cortex.virtual-servers.create', $this->owner)
        ->grant($this->member, 'cortex.virtual-servers.delete', $this->owner);

    expect(serverPolicyAnswers($this->member, $server, $this->owner))->each->toBeTrue()
        ->and(serverPolicyAnswers($this->member, $foreign, $this->other))->each->toBeFalse()
        ->and(serverPolicyUnownedAnswers($this->member, $unowned))->each->toBeFalse();
});

it('lets a holder of the global abilities act on every owner\'s servers (NEX-11 D-015)', function (): void {
    $server = serverPolicyServer($this->owner);
    $foreign = serverPolicyServer($this->other);
    $permissions = FakePermissions::install();

    foreach (serverPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability);
    }

    expect(serverPolicyAnswers($this->member, $server, $this->owner))->each->toBeTrue()
        ->and(serverPolicyAnswers($this->member, $foreign, $this->other))->each->toBeTrue();
});

it('refuses guests every server, owned or not, even when the owner\'s rule lets them in', function (): void {
    $server = serverPolicyServer($this->owner);
    $unowned = serverPolicyServer(null);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;

    expect(Gate::forUser(null)->allows('view', $this->owner))->toBeTrue()
        ->and(serverPolicyAnswers(null, $server, $this->owner))->each->toBeFalse()
        ->and(serverPolicyUnownedAnswers(null, $unowned))->each->toBeFalse();
});

it('refuses everyone a server whose owner row is gone or whose owner type names no model', function (): void {
    $orphan = serverPolicyServer($this->owner);
    $unmapped = serverPolicyServer($this->other, 'unmapped');
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (serverPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability)->grant($this->member, $ability, $this->owner);
    }

    $this->owner->delete();
    $unmapped->owner_type = 'retired-alias';
    $unmapped->save();

    expect(serverPolicyAnswers($this->member, $orphan->fresh() ?? $orphan))->each->toBeFalse()
        ->and(serverPolicyAnswers($this->member, $unmapped->fresh() ?? $unmapped))->each->toBeFalse();
});

it('answers the unowned abilities of an owned server by the global ability alone', function (): void {
    $server = serverPolicyServer($this->owner);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (serverPolicyAbilities() as $ability) {
        $permissions->grant($this->member, $ability, $this->owner);
    }

    $gate = Gate::forUser($this->member);

    expect($gate->allows('view', $server))->toBeFalse()
        ->and($gate->allows('update', $server))->toBeFalse()
        ->and($gate->allows('delete', $server))->toBeFalse()
        ->and($gate->allows('connect', $server))->toBeFalse();
});

it('keeps viewAny and create without an owner, and lists and creates within one through the owner-aware abilities', function (): void {
    $policy = new ReflectionClass(VirtualServerPolicy::class);

    expect($policy->getMethod('viewAny')->getNumberOfParameters())->toBe(1)
        ->and($policy->getMethod('create')->getNumberOfParameters())->toBe(1)
        ->and($policy->getMethod('viewAnyOwned')->getNumberOfRequiredParameters())->toBe(2)
        ->and($policy->getMethod('createOwned')->getNumberOfRequiredParameters())->toBe(2);

    $this->ownerRule['view'] = true;
    $gate = Gate::forUser($this->member);

    expect($gate->allows('viewAnyOwned', [VirtualServerModel::class, $this->owner]))->toBeTrue()
        ->and($gate->allows('createOwned', [VirtualServerModel::class, $this->owner]))->toBeFalse()
        ->and($gate->allows('viewAny', VirtualServerModel::class))->toBeFalse();

    $this->ownerRule['update'] = true;

    expect($gate->allows('createOwned', [VirtualServerModel::class, $this->owner]))->toBeTrue()
        ->and($gate->allows('create', VirtualServerModel::class))->toBeFalse();
});

it('refuses every owned-server ability through an owner-unaware host policy, while unowned servers still pass (D-102)', function (string $ability): void {
    serverPolicyUse(OwnerUnawareVirtualServerPolicy::class);

    $server = serverPolicyServer($this->owner);
    $unowned = serverPolicyServer(null);
    $this->ownerRule['view'] = true;
    $this->ownerRule['update'] = true;
    $permissions = FakePermissions::install();

    foreach (serverPolicyAbilities() as $granted) {
        $permissions->grant($this->member, $granted)->grant($this->member, $granted, $this->owner);
    }

    $arguments = in_array($ability, ['viewAnyOwned', 'createOwned'], true) ? [VirtualServerModel::class, $this->owner] : [$server];

    expect(Gate::getPolicyFor(VirtualServerModel::class))->toBeInstanceOf(OwnerUnawareVirtualServerPolicy::class)
        ->and(Gate::forUser($this->member)->allows($ability, $arguments))->toBeFalse()
        ->and(Gate::forUser(null)->allows($ability, $arguments))->toBeFalse()
        ->and(serverPolicyAnswers($this->member, $server, $this->owner))->each->toBeFalse()
        ->and(serverPolicyUnownedAnswers($this->member, $unowned))->each->toBeTrue();
})->with(['viewAnyOwned', 'createOwned', 'viewOwned', 'updateOwned', 'deleteOwned', 'connectOwned']);

it('defers version checks to the server: the unowned abilities without an owner, the owner-aware ones with one', function (): void {
    $server = serverPolicyServer($this->owner, 'support');
    $unowned = serverPolicyServer(null, 'shared');

    /** @var list<string> $asked */
    $asked = [];

    Gate::after(function (?Authenticatable $user, string $ability, mixed $result, array $arguments) use (&$asked): void {
        if (($arguments[0] ?? null) instanceof VirtualServerModel) {
            $asked[] = $ability.' '.$arguments[0]->slug;
        }
    });

    $serverVersion = $server->versions()->firstOrFail();
    $unownedVersion = $unowned->versions()->firstOrFail();
    $gate = Gate::forUser($this->member);

    $gate->allows('viewAny', [VirtualServerVersionModel::class, $server]);
    $gate->allows('view', $serverVersion);
    $gate->allows('create', [VirtualServerVersionModel::class, $server]);
    $gate->allows('publish', $serverVersion);

    $gate->allows('viewAny', [VirtualServerVersionModel::class, $unowned]);
    $gate->allows('view', $unownedVersion);
    $gate->allows('create', [VirtualServerVersionModel::class, $unowned]);
    $gate->allows('publish', $unownedVersion);

    expect($asked)->toBe([
        'viewOwned support',
        'viewOwned support',
        'updateOwned support',
        'updateOwned support',
        'view shared',
        'view shared',
        'update shared',
        'update shared',
    ]);
});

it('refuses creating a version on a server the caller may view but not update', function (): void {
    $server = serverPolicyServer(null);
    $owned = serverPolicyServer($this->owner);
    $permissions = FakePermissions::install()
        ->grant($this->member, 'cortex.virtual-servers.view')
        ->grant($this->member, 'cortex.virtual-servers.view', $this->owner);

    $gate = Gate::forUser($this->member);

    expect($gate->allows('viewAny', [VirtualServerVersionModel::class, $server]))->toBeTrue()
        ->and($gate->allows('create', [VirtualServerVersionModel::class, $server]))->toBeFalse()
        ->and($gate->allows('viewAny', [VirtualServerVersionModel::class, $owned]))->toBeTrue()
        ->and($gate->allows('create', [VirtualServerVersionModel::class, $owned]))->toBeFalse();

    $permissions->grant($this->member, 'cortex.virtual-servers.update');

    expect($gate->allows('create', [VirtualServerVersionModel::class, $server]))->toBeTrue()
        ->and($gate->allows('create', [VirtualServerVersionModel::class, $owned]))->toBeTrue();
});

it('falls back to the bundled policies and tables for keys a published config leaves out', function (): void {
    // A config published before v3.2: no virtual server policies or tables.
    /** @var array<string, string> $policies */
    $policies = config('cortex.policies');

    config()->set('cortex.policies', Arr::except($policies, [VirtualServerModel::class, VirtualServerVersionModel::class]));
    config()->set('cortex.tables', Arr::except(Tables::DEFAULTS, ['virtual_servers', 'virtual_server_versions', 'virtual_server_agents']));

    // A Gate that has not seen any policy yet, as on a fresh boot.
    app()->forgetInstance(GateContract::class);
    Gate::clearResolvedInstance(GateContract::class);

    (fn () => $this->registerPolicies())->call(app()->getProvider(CortexServiceProvider::class));

    $server = serverPolicyServer(null);

    FakePermissions::install()->grant($this->member, 'cortex.virtual-servers.view');

    expect(Gate::getPolicyFor(VirtualServerModel::class))->toBeInstanceOf(VirtualServerPolicy::class)
        ->and(Gate::getPolicyFor(VirtualServerVersionModel::class))->toBeInstanceOf(VirtualServerVersionPolicy::class)
        ->and(Gate::getPolicyFor(VirtualAgentModel::class))->toBeInstanceOf(VirtualAgentPolicy::class)
        ->and(Gate::forUser($this->member)->allows('view', $server))->toBeTrue()
        ->and(Gate::forUser($this->member)->allows('view', $server->versions()->firstOrFail()))->toBeTrue()
        ->and(Gate::forUser($this->member)->allows('update', $server))->toBeFalse()
        ->and($server->getTable())->toBe('cortex_virtual_servers')
        ->and($server->versions()->firstOrFail()->getTable())->toBe('cortex_virtual_server_versions')
        ->and($server->virtualAgents()->getTable())->toBe('cortex_virtual_server_agents');
});

it('lets a published config point a model at the host\'s own policy over the bundled default', function (): void {
    serverPolicyUse(OwnerUnawareVirtualServerPolicy::class);

    expect(Gate::getPolicyFor(VirtualServerModel::class))->toBeInstanceOf(OwnerUnawareVirtualServerPolicy::class)
        ->and(Gate::getPolicyFor(VirtualServerVersionModel::class))->toBeInstanceOf(VirtualServerVersionPolicy::class);
});
