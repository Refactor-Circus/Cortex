<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\Organization;
use Workbench\Database\Factories\UserFactory;

/*
 * Owned virtual servers over the JSON API (AC 6): every slug-taking route
 * and the list and create take the optional owner pair through
 * `ResolvesOwner`, with NEX-11's rules: 422 for a malformed pair, 403 for an
 * owner that does not exist or that the caller may not reach, 404 only for
 * an owner the caller may reach without a server of that slug; no pair
 * means unowned servers only; `all_owners=true` lists across owners for
 * callers holding the global view ability (NEX-11 D-011, D-015).
 *
 * The admin holds every `cortex.virtual-servers.*` ability globally, which
 * counts for every owner. The owner model has no policy, so its own rule
 * never lets anyone in: a scoped grant is the only other way in.
 */

beforeEach(function (): void {
    $this->permissions = FakePermissions::install();
    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);
    $this->admin = UserFactory::new()->create();

    foreach (['view', 'create', 'update', 'delete', 'connect'] as $ability) {
        $this->permissions->grant($this->admin, 'cortex.virtual-servers.'.$ability);
    }

    $this->permissions->grant($this->admin, 'cortex.virtual-agents.view');

    signInToApi($this->admin);
});

/**
 * @return array{owner_type: string, owner_id: string}
 */
function ovsPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

/**
 * A server with a published version 1 whose content names the server.
 */
function ovsServer(?OwnerModel $owner, string $slug, string $name = 'Server'): VirtualServerModel
{
    $factory = VirtualServerModel::factory()->published($name.' v1');

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug, 'name' => $name]);
}

/**
 * Each listed server as `slug@owner_key`, in order.
 *
 * @return list<string>
 */
function ovsListed(TestResponse $response): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $response->json('data') ?? [];

    return array_map(
        fn (array $row): string => $row['slug'].'@'.Owners::key($row['owner_type'] ?? null, $row['owner_id'] ?? null),
        $rows,
    );
}

/**
 * The slug-taking routes, each called with a slug and an owner pair (in the
 * query for GET and DELETE, in the body for POST and PATCH).
 *
 * @return array<string, Closure(string, array<string, mixed>): TestResponse>
 */
function ovsSlugCalls(): array
{
    return [
        'show' => fn (string $slug, array $pair): TestResponse => test()->getJson(route('cortex.virtual-servers.show', ['server' => $slug, ...$pair])),
        'update' => fn (string $slug, array $pair): TestResponse => test()->patchJson(route('cortex.virtual-servers.update', $slug), ['description' => 'Changed.', ...$pair]),
        'destroy' => fn (string $slug, array $pair): TestResponse => test()->deleteJson(route('cortex.virtual-servers.destroy', ['server' => $slug, ...$pair])),
        'versions.index' => fn (string $slug, array $pair): TestResponse => test()->getJson(route('cortex.virtual-servers.versions.index', ['server' => $slug, ...$pair])),
        'versions.store' => fn (string $slug, array $pair): TestResponse => test()->postJson(route('cortex.virtual-servers.versions.store', $slug), ['content' => 'v2', ...$pair]),
        'versions.show' => fn (string $slug, array $pair): TestResponse => test()->getJson(route('cortex.virtual-servers.versions.show', ['server' => $slug, 'version' => 1, ...$pair])),
        'versions.publish' => fn (string $slug, array $pair): TestResponse => test()->postJson(route('cortex.virtual-servers.versions.publish', ['server' => $slug, 'version' => 1]), $pair),
    ];
}

/**
 * Every server's id, name, description and version count, to show a refused
 * call changed nothing.
 *
 * @return array<string, string>
 */
function ovsState(): array
{
    return VirtualServerModel::query()->withCount('versions')->get()
        ->mapWithKeys(fn (VirtualServerModel $server): array => [(string) $server->getKey() => $server->name.'|'.$server->description.'|'.$server->versions_count.'|'.$server->published_version_id])
        ->sortKeys()->all();
}

it('creates a server for an owner, with the slug unique within that owner (AC 6)', function (): void {
    ovsServer(null, 'desk');
    $body = ['name' => 'Desk', 'slug' => 'desk'];

    $this->postJson(route('cortex.virtual-servers.store'), [...$body, ...ovsPair($this->ownerA)])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'desk')
        ->assertJsonPath('data.owner_type', $this->ownerA->getMorphClass())
        ->assertJsonPath('data.owner_id', (string) $this->ownerA->getKey());

    $this->postJson(route('cortex.virtual-servers.store'), [...$body, ...ovsPair($this->ownerB)])->assertCreated();

    $this->postJson(route('cortex.virtual-servers.store'), [...$body, ...ovsPair($this->ownerA)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    $this->postJson(route('cortex.virtual-servers.store'), $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');

    $keys = VirtualServerModel::query()->where('slug', 'desk')->pluck('owner_key')->all();
    sort($keys, SORT_STRING);
    $expected = ['', Owners::keyFor($this->ownerA), Owners::keyFor($this->ownerB)];
    sort($expected, SORT_STRING);

    expect($keys)->toBe($expected);
});

it('takes the owner by its route key or its key and stores its key', function (): void {
    $organization = Organization::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    $this->postJson(route('cortex.virtual-servers.store'), [
        'name' => 'Desk', 'slug' => 'desk',
        'owner_type' => Organization::class, 'owner_id' => 'initech',
    ])->assertCreated()->assertJsonPath('data.owner_id', (string) $organization->getKey());

    expect(VirtualServerModel::query()->sole()->owner_key)->toBe(Owners::keyFor($organization));
});

it('lists an owned server\'s agents of its owner and unowned ones, refusing another owner\'s with 422', function (): void {
    VirtualAgentModel::factory()->published()->ownedBy($this->ownerA)->create(['slug' => 'acme-helper']);
    VirtualAgentModel::factory()->published()->create(['slug' => 'shared-helper']);
    VirtualAgentModel::factory()->published()->ownedBy($this->ownerB)->create(['slug' => 'globex-helper']);

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'desk', 'virtual_agents' => ['acme-helper', 'shared-helper'], ...ovsPair($this->ownerA)])
        ->assertCreated()
        ->assertJsonPath('data.virtual_agents', ['acme-helper', 'shared-helper']);

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Other', 'slug' => 'other', 'virtual_agents' => ['globex-helper'], ...ovsPair($this->ownerA)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('virtual_agents.0');

    $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Other', 'slug' => 'other', 'virtual_agents' => ['acme-helper']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('virtual_agents.0');
});

it('lists the owner\'s servers with the pair and the unowned ones without it (AC 6)', function (): void {
    ovsServer(null, 'shared');
    ovsServer($this->ownerA, 'alpha');
    ovsServer($this->ownerB, 'beta');

    expect(ovsListed($this->getJson(route('cortex.virtual-servers.index'))->assertOk()))->toBe(['shared@'])
        ->and(ovsListed($this->getJson(route('cortex.virtual-servers.index', ovsPair($this->ownerA)))->assertOk()))->toBe(['alpha@'.Owners::keyFor($this->ownerA)])
        ->and(ovsListed($this->getJson(route('cortex.virtual-servers.index', ovsPair($this->ownerB)))->assertOk()))->toBe(['beta@'.Owners::keyFor($this->ownerB)]);

    $empty = OwnerModel::query()->create(['name' => 'Initech', 'slug' => 'initech']);

    $this->getJson(route('cortex.virtual-servers.index', ovsPair($empty)))
        ->assertOk()
        ->assertJsonPath('data', []);
});

describe('the owner pair on every slug-taking route (AC 6)', function (): void {
    beforeEach(function (): void {
        $this->owned = ovsServer($this->ownerA, 'desk', 'Owned desk');
        $this->unowned = ovsServer(null, 'desk', 'Shared desk');
        ovsServer($this->ownerB, 'globex-desk', 'Globex desk');
    });

    it('reaches the server of the owner named, or the unowned one without a pair', function (string $name): void {
        foreach ([[ovsPair($this->ownerA), $this->owned, $this->unowned], [[], $this->unowned, $this->owned]] as [$pair, $reached, $other]) {
            $before = $other->refresh()->only(['name', 'description', 'published_version_id']);
            $count = $other->versions()->count();

            $response = ovsSlugCalls()[$name]('desk', $pair);

            expect($response->status())->toBeLessThan(300, $name.' answered '.$response->status());

            if ($name === 'show') {
                expect($response->json('data.id'))->toBe((string) $reached->getKey());
            }

            // The other server is left alone.
            expect(VirtualServerModel::query()->whereKey($other->getKey())->exists())->toBeTrue()
                ->and($other->refresh()->only(['name', 'description', 'published_version_id']))->toBe($before)
                ->and($other->versions()->count())->toBe($count);

            if ($name === 'destroy') {
                break;
            }
        }
    })->with(array_keys(ovsSlugCalls()));

    it('answers 422 for a malformed pair', function (string $name, array $pair, string $field): void {
        $before = ovsState();

        ovsSlugCalls()[$name]('desk', $pair)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        expect(ovsState())->toBe($before);
    })->with(array_keys(ovsSlugCalls()))->with([
        'type without id' => [['owner_type' => OwnerModel::class], 'owner_id'],
        'id without type' => [['owner_id' => '01JABCDEFGHJKMNPQRSTVWXYZ0'], 'owner_type'],
        'unknown type' => [['owner_type' => 'NotAModel', 'owner_id' => '1'], 'owner_type'],
        'id over its maximum' => [['owner_type' => OwnerModel::class, 'owner_id' => str_repeat('x', Owners::ID_LENGTH + 1)], 'owner_id'],
    ]);

    it('answers 403 for an owner that does not exist', function (string $name): void {
        $before = ovsState();

        ovsSlugCalls()[$name]('desk', ['owner_type' => OwnerModel::class, 'owner_id' => (string) Str::ulid()])->assertForbidden();

        expect(ovsState())->toBe($before);
    })->with(array_keys(ovsSlugCalls()));

    it('answers 403 for an owner the caller may not reach, whether it has the slug or not', function (string $name): void {
        $member = UserFactory::new()->create();

        foreach (['view', 'create', 'update', 'delete'] as $ability) {
            $this->permissions->grant($member, 'cortex.virtual-servers.'.$ability, $this->ownerA);
        }

        signInToApi($member);
        $before = ovsState();

        ovsSlugCalls()[$name]('globex-desk', ovsPair($this->ownerB))->assertForbidden();
        ovsSlugCalls()[$name]('nope', ovsPair($this->ownerB))->assertForbidden();

        expect(ovsState())->toBe($before);

        // The scoped grants reach the owner they name.
        expect(ovsSlugCalls()[$name]('desk', ovsPair($this->ownerA))->status())->toBeLessThan(300);
    })->with(array_keys(ovsSlugCalls()));

    it('answers 404 for an owner the caller may reach without a server of that slug', function (string $name): void {
        $before = ovsState();

        ovsSlugCalls()[$name]('desk', ovsPair($this->ownerB))->assertNotFound();
        ovsSlugCalls()[$name]('globex-desk', [])->assertNotFound();

        expect(ovsState())->toBe($before);
    })->with(array_keys(ovsSlugCalls()));
});

it('applies the pair rules to the list and to create (AC 6)', function (): void {
    $index = fn (array $query): TestResponse => $this->getJson(route('cortex.virtual-servers.index', $query));
    $store = fn (array $pair): TestResponse => $this->postJson(route('cortex.virtual-servers.store'), ['name' => 'Desk', 'slug' => 'desk', ...$pair]);
    $missing = ['owner_type' => OwnerModel::class, 'owner_id' => (string) Str::ulid()];

    $index(['owner_type' => OwnerModel::class])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    $store(['owner_type' => 'NotAModel', 'owner_id' => '1'])->assertUnprocessable()->assertJsonValidationErrors('owner_type');
    $index($missing)->assertForbidden();
    $store($missing)->assertForbidden();

    $member = UserFactory::new()->create();
    $this->permissions->grant($member, 'cortex.virtual-servers.view', $this->ownerA);
    $this->permissions->grant($member, 'cortex.virtual-servers.create', $this->ownerA);
    signInToApi($member);

    $index(ovsPair($this->ownerB))->assertForbidden();
    $store(ovsPair($this->ownerB))->assertForbidden();
    $index([])->assertForbidden();
    $store([])->assertForbidden();
    $index(ovsPair($this->ownerA))->assertOk();
    $store(ovsPair($this->ownerA))->assertCreated();

    expect(VirtualServerModel::query()->sole()->owner_key)->toBe(Owners::keyFor($this->ownerA));
});

describe('all_owners (AC 6)', function (): void {
    beforeEach(function (): void {
        ovsServer(null, 'shared');
        ovsServer($this->ownerA, 'alpha');
        ovsServer($this->ownerB, 'beta');
    });

    it('answers a guest 401', function (): void {
        signOutOfApi();

        $this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true']))->assertUnauthorized();
    });

    it('refuses a caller without the global view ability, even with a scoped one', function (): void {
        $member = UserFactory::new()->create();
        $this->permissions->grant($member, 'cortex.virtual-servers.view', $this->ownerA);
        signInToApi($member);

        $this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true']))->assertForbidden();
    });

    it('lists every owner\'s servers and the unowned ones for a caller with the global view ability', function (): void {
        expect(ovsListed($this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true']))->assertOk()))
            ->toBe(['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB), 'shared@']);

        // false is the default: the unowned servers only.
        expect(ovsListed($this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'false']))->assertOk()))->toBe(['shared@']);
    });

    it('refuses a value that is not a boolean, and an owner_id beside it, with 422', function (): void {
        $this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'maybe']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('all_owners');

        $this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true', ...ovsPair($this->ownerA)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('owner_id');
    });

    it('filters by owner_type alone, and answers an empty page for a type no server has', function (): void {
        expect(ovsListed($this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true', 'owner_type' => OwnerModel::class]))->assertOk()))
            ->toBe(['alpha@'.Owners::keyFor($this->ownerA), 'beta@'.Owners::keyFor($this->ownerB)]);

        $this->getJson(route('cortex.virtual-servers.index', ['all_owners' => 'true', 'owner_type' => Organization::class]))
            ->assertOk()
            ->assertJsonPath('data', []);
    });
});

it('takes the owner on update as a lookup key only, never a change of owner', function (): void {
    $server = ovsServer($this->ownerA, 'desk', 'Desk');
    ovsServer(null, 'shared', 'Shared');

    $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['name' => 'Renamed', ...ovsPair($this->ownerA)])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.owner_id', (string) $this->ownerA->getKey());

    $this->patchJson(route('cortex.virtual-servers.update', ['server' => 'desk', ...ovsPair($this->ownerA)]), ['description' => 'From the query.'])
        ->assertOk()
        ->assertJsonPath('data.description', 'From the query.');

    $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['name' => 'Moved', ...ovsPair($this->ownerB)])->assertNotFound();
    $this->patchJson(route('cortex.virtual-servers.update', 'desk'), ['name' => 'Moved'])->assertNotFound();
    $this->patchJson(route('cortex.virtual-servers.update', 'shared'), ['name' => 'Moved', ...ovsPair($this->ownerA)])->assertNotFound();

    $server->refresh();

    expect($server->name)->toBe('Renamed')
        ->and($server->owner_key)->toBe(Owners::keyFor($this->ownerA))
        ->and(VirtualServerModel::query()->where('slug', 'shared')->sole()->owner_key)->toBe('')
        ->and(VirtualServerModel::query()->where('name', 'Moved')->exists())->toBeFalse();
});
