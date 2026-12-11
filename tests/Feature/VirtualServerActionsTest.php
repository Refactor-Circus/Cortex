<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\Tool\Support\RenamedTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ListVirtualServersAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ListVirtualServerVersionsAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\PublishVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\ResolvesOwnedVirtualServer;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatingEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionsListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionsListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\DuplicateVirtualServerEntryException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;

/*
 * The virtual server actions (AC 3): create, update (partial, `Missing`),
 * delete, list (one owner, the unowned ones, or every owner), show, and the
 * version actions: create (the next number, read after locking the server
 * row, retried once on a unique violation), list, show and publish (any
 * version of the server, an older one included, D-108; another server's
 * version is not found). Each dispatches its starting and finished events;
 * every change to what a server serves forgets its cached instructions.
 */

beforeEach(function (): void {
    signInToApi();

    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);

    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
});

afterEach(function (): void {
    // The owner migration's down() refuses a slug two owners share.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

function vsaAgent(?OwnerModel $owner, string $slug): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published();

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug]);
}

function vsaServer(?OwnerModel $owner = null, array $attributes = [], ?string $published = 'v1'): VirtualServerModel
{
    $factory = VirtualServerModel::factory();
    $factory = $published === null ? $factory : $factory->published($published);

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create($attributes);
}

/**
 * Put stale instructions in the server's cache entry.
 */
function vsaCacheStale(VirtualServerModel $server): void
{
    $cache = app(PublicationCache::class);

    $cache->remember($cache->virtualServerKey((string) $server->getKey()), fn (): string => 'stale');
}

/**
 * Whether the server's cache entry was forgotten: a read now runs the
 * callback instead of answering the stale value.
 */
function vsaCacheForgotten(VirtualServerModel $server): bool
{
    $cache = app(PublicationCache::class);

    return $cache->remember($cache->virtualServerKey((string) $server->getKey()), fn (): string => 'fresh') === 'fresh';
}

/**
 * @return list<string>
 */
function vsaIds(iterable $models): array
{
    $ids = [];

    foreach ($models as $model) {
        $ids[] = (string) $model->getKey();
    }

    return $ids;
}

it('creates an unowned server with its lists and no published version', function (): void {
    Event::fake([VirtualServerCreatingActionEvent::class, VirtualServerCreatedActionEvent::class]);
    $helper = vsaAgent(null, 'helper');

    $data = new CreateVirtualServerData(
        name: 'Desk',
        slug: 'desk',
        description: 'The front desk.',
        tools: ['echo'],
        virtualAgents: ['helper'],
        concreteAgents: ['echo-agent'],
    );

    $server = app(CreateVirtualServerAction::class)->execute($data);

    expect($server->exists)->toBeTrue()
        ->and($server->name)->toBe('Desk')
        ->and($server->slug)->toBe('desk')
        ->and($server->description)->toBe('The front desk.')
        ->and($server->owner_type)->toBeNull()
        ->and($server->owner_key)->toBe('')
        ->and($server->tools)->toBe(['echo'])
        ->and($server->concrete_agents)->toBe(['echo-agent'])
        ->and(vsaIds($server->virtualAgents))->toBe([(string) $helper->getKey()])
        ->and($server->published_version_id)->toBeNull()
        ->and($server->versions()->count())->toBe(0);

    Event::assertDispatched(VirtualServerCreatingActionEvent::class, fn (VirtualServerCreatingActionEvent $event): bool => $event->data === $data);
    Event::assertDispatched(VirtualServerCreatedActionEvent::class, fn (VirtualServerCreatedActionEvent $event): bool => $event->server->is($server));
});

it('creates an owned server whose agent slugs resolve within the owner first, then among unowned agents', function (): void {
    $owned = vsaAgent($this->ownerA, 'helper');
    vsaAgent(null, 'helper');
    $unowned = vsaAgent(null, 'reviewer');
    vsaAgent($this->ownerB, 'globex-only');

    $server = app(CreateVirtualServerAction::class)->execute(new CreateVirtualServerData(
        name: 'Desk',
        slug: 'desk',
        virtualAgents: ['helper', 'reviewer', 'globex-only'],
        ownerType: $this->ownerA->getMorphClass(),
        ownerId: (string) $this->ownerA->getKey(),
    ));

    expect($server->owner_type)->toBe($this->ownerA->getMorphClass())
        ->and($server->owner_id)->toBe((string) $this->ownerA->getKey())
        ->and($server->owner_key)->toBe($this->ownerA->getMorphClass().':'.$this->ownerA->getKey())
        ->and(vsaIds($server->virtualAgents->sortBy('slug')))->toBe([(string) $owned->getKey(), (string) $unowned->getKey()]);
});

it('refuses code-built data whose lists share an MCP name, writing nothing', function (): void {
    app(ToolRegistry::class)->register('helper-tool', new RenamedTool(new EchoTool, 'helper'));
    vsaAgent(null, 'helper');

    expect(fn () => app(CreateVirtualServerAction::class)->execute(new CreateVirtualServerData(
        name: 'Desk',
        slug: 'desk',
        tools: ['helper-tool'],
        virtualAgents: ['helper'],
    )))->toThrow(DuplicateVirtualServerEntryException::class, '[helper]')
        ->and(VirtualServerModel::query()->count())->toBe(0);
});

it('updates only the fields given and forgets the cached instructions', function (): void {
    Event::fake([VirtualServerUpdatingActionEvent::class, VirtualServerUpdatedActionEvent::class]);
    $helper = vsaAgent(null, 'helper');
    $server = vsaServer(null, ['name' => 'Desk', 'slug' => 'desk', 'description' => 'Old.', 'tools' => ['echo'], 'concrete_agents' => ['echo-agent']]);
    $server->virtualAgents()->attach($helper);
    vsaCacheStale($server);

    $data = new UpdateVirtualServerData(name: 'Front desk');
    $updated = app(UpdateVirtualServerAction::class)->execute($server, $data);

    expect($updated->name)->toBe('Front desk')
        ->and($updated->slug)->toBe('desk')
        ->and($updated->description)->toBe('Old.')
        ->and($updated->tools)->toBe(['echo'])
        ->and($updated->concrete_agents)->toBe(['echo-agent'])
        ->and(vsaIds($updated->virtualAgents))->toBe([(string) $helper->getKey()])
        ->and($updated->publishedVersion?->content)->toBe('v1')
        ->and(vsaCacheForgotten($server))->toBeTrue();

    Event::assertDispatched(VirtualServerUpdatingActionEvent::class, fn (VirtualServerUpdatingActionEvent $event): bool => $event->data === $data && $event->server->is($server));
    Event::assertDispatched(VirtualServerUpdatedActionEvent::class);
});

it('replaces the lists given and clears a description given as null', function (): void {
    $server = vsaServer(null, ['description' => 'Old.', 'tools' => ['echo'], 'concrete_agents' => ['echo-agent']]);
    $server->virtualAgents()->attach(vsaAgent(null, 'helper'));
    $reviewer = vsaAgent(null, 'reviewer');

    $updated = app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(
        description: null,
        tools: [],
        virtualAgents: ['reviewer'],
        concreteAgents: [],
    ));

    expect($updated->description)->toBeNull()
        ->and($updated->tools)->toBe([])
        ->and($updated->concrete_agents)->toBe([])
        ->and(vsaIds($updated->virtualAgents))->toBe([(string) $reviewer->getKey()]);
});

it('deletes a server with its versions and agent links, keeping the agents', function (): void {
    Event::fake([VirtualServerDeletingActionEvent::class, VirtualServerDeletedActionEvent::class]);
    $helper = vsaAgent(null, 'helper');
    $server = vsaServer();
    $server->virtualAgents()->attach($helper);
    $kept = vsaServer(null, ['slug' => 'kept']);
    vsaCacheStale($server);

    app(DeleteVirtualServerAction::class)->execute($server);

    expect(VirtualServerModel::query()->whereKey($server->getKey())->exists())->toBeFalse()
        ->and(VirtualServerVersionModel::query()->where('virtual_server_id', $server->getKey())->count())->toBe(0)
        ->and(VirtualServerVersionModel::query()->where('virtual_server_id', $kept->getKey())->count())->toBe(1)
        ->and(DB::table(Tables::name('virtual_server_agents'))->count())->toBe(0)
        ->and(VirtualAgentModel::query()->whereKey($helper->getKey())->exists())->toBeTrue()
        ->and(vsaCacheForgotten($server))->toBeTrue();

    Event::assertDispatched(VirtualServerDeletingActionEvent::class);
    Event::assertDispatched(VirtualServerDeletedActionEvent::class);
});

it('lists the unowned servers, one owner\'s, or every owner\'s', function (): void {
    Event::fake([VirtualServersListingActionEvent::class, VirtualServersListedActionEvent::class]);
    $unowned = vsaServer(null, ['slug' => 'b-unowned']);
    $acme = vsaServer($this->ownerA, ['slug' => 'a-acme']);
    $globex = vsaServer($this->ownerB, ['slug' => 'c-globex']);
    $list = app(ListVirtualServersAction::class);

    $all = $list->execute(new ListVirtualServersData(allOwners: true));
    $byType = $list->execute(new ListVirtualServersData(allOwners: true, ownerType: $this->ownerA->getMorphClass()));

    expect(vsaIds($list->execute()->items()))->toBe([(string) $unowned->getKey()])
        ->and(vsaIds($list->execute(new ListVirtualServersData, $this->ownerA)->items()))->toBe([(string) $acme->getKey()])
        ->and(vsaIds($all->items()))->toBe([(string) $acme->getKey(), (string) $unowned->getKey(), (string) $globex->getKey()])
        ->and($all->total())->toBe(3)
        ->and(vsaIds($byType->items()))->toBe([(string) $acme->getKey(), (string) $globex->getKey()])
        ->and($all->items()[0]->relationLoaded('virtualAgents'))->toBeTrue()
        ->and($all->items()[0]->relationLoaded('publishedVersion'))->toBeTrue()
        ->and($list->execute(new ListVirtualServersData(perPage: 2, allOwners: true))->count())->toBe(2);

    Event::assertDispatched(VirtualServersListingActionEvent::class);
    Event::assertDispatched(VirtualServersListedActionEvent::class);
});

it('shows a server with its published version and agents loaded', function (): void {
    Event::fake([VirtualServerShowingActionEvent::class, VirtualServerShownActionEvent::class]);
    $server = vsaServer();

    $shown = app(ShowVirtualServerAction::class)->execute(VirtualServerModel::query()->findOrFail($server->getKey()));

    expect($shown->relationLoaded('publishedVersion'))->toBeTrue()
        ->and($shown->relationLoaded('virtualAgents'))->toBeTrue()
        ->and($shown->publishedVersion?->version)->toBe(1);

    Event::assertDispatched(VirtualServerShowingActionEvent::class);
    Event::assertDispatched(VirtualServerShownActionEvent::class);
});

it('numbers versions after the highest, publishing only when asked', function (): void {
    Event::fake([VirtualServerVersionCreatingActionEvent::class, VirtualServerVersionCreatedActionEvent::class]);
    $server = vsaServer();
    vsaCacheStale($server);
    $create = app(CreateVirtualServerVersionAction::class);

    $data = new CreateVirtualServerVersionData(content: 'v2');
    $v2 = $create->execute($server, $data);
    $stillCached = ! vsaCacheForgotten($server);
    $v3 = $create->execute($server, new CreateVirtualServerVersionData(content: 'v3', publish: true));

    expect($v2->version)->toBe(2)
        ->and($v3->version)->toBe(3)
        ->and($stillCached)->toBeTrue()
        ->and($server->refresh()->publishedVersion?->version)->toBe(3)
        ->and(VirtualServerVersionModel::query()->where('virtual_server_id', $server->getKey())->count())->toBe(3);

    Event::assertDispatched(VirtualServerVersionCreatingActionEvent::class, fn (VirtualServerVersionCreatingActionEvent $event): bool => $event->data === $data);
    Event::assertDispatched(VirtualServerVersionCreatedActionEvent::class, 2);
});

it('forgets the cached instructions when it publishes a new version', function (): void {
    $server = vsaServer();
    vsaCacheStale($server);

    app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'v2', publish: true));

    expect(vsaCacheForgotten($server))->toBeTrue();
});

it('retries a version create once when another writer took the number', function (): void {
    $server = vsaServer();
    $attempts = 0;

    Event::listen(VirtualServerVersionCreatingEvent::class, function (VirtualServerVersionCreatingEvent $event) use (&$attempts): void {
        if (++$attempts === 1) {
            // Another writer commits the same number first.
            DB::table(Tables::name('virtual_server_versions'))->insert([
                'id' => (string) Str::ulid(),
                'virtual_server_id' => $event->version->virtual_server_id,
                'version' => $event->version->version,
                'content' => 'racer',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    $version = app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'v2'));

    expect($attempts)->toBe(2)
        ->and($version->version)->toBe(2)
        ->and($version->content)->toBe('v2');
});

it('gives up after one retry when the number is taken again', function (): void {
    $server = vsaServer();
    $attempts = 0;

    Event::listen(VirtualServerVersionCreatingEvent::class, function (VirtualServerVersionCreatingEvent $event) use (&$attempts): void {
        $attempts++;

        DB::table(Tables::name('virtual_server_versions'))->insert([
            'id' => (string) Str::ulid(),
            'virtual_server_id' => $event->version->virtual_server_id,
            'version' => $event->version->version,
            'content' => 'racer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    expect(fn () => app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'v2')))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and($attempts)->toBe(2)
        ->and(VirtualServerVersionModel::query()->where('virtual_server_id', $server->getKey())->count())->toBe(1);
});

it('publishes any version of the server, an older one included, and forgets the cache', function (): void {
    Event::fake([VirtualServerVersionPublishingActionEvent::class, VirtualServerVersionPublishedActionEvent::class]);
    $server = vsaServer();
    $create = app(CreateVirtualServerVersionAction::class);
    $create->execute($server, new CreateVirtualServerVersionData(content: 'v2'));
    $publish = app(PublishVirtualServerVersionAction::class);

    // The action answers the server it was given, so read each published
    // version before the next publish moves the pointer again.
    $v2 = $publish->execute($server, 2)->publishedVersion;
    vsaCacheStale($server);
    $v1 = $publish->execute($server, 1)->publishedVersion;

    expect($v2?->version)->toBe(2)
        ->and($v1?->version)->toBe(1)
        ->and($v1?->content)->toBe('v1')
        ->and($server->refresh()->publishedVersion?->version)->toBe(1)
        ->and(vsaCacheForgotten($server))->toBeTrue();

    Event::assertDispatched(VirtualServerVersionPublishingActionEvent::class, fn (VirtualServerVersionPublishingActionEvent $event): bool => $event->version === 1);
    Event::assertDispatched(VirtualServerVersionPublishedActionEvent::class, 2);
});

it('does not publish or show a version number only another server has', function (): void {
    $server = vsaServer(null, ['slug' => 'desk']);
    $other = vsaServer(null, ['slug' => 'other']);
    $create = app(CreateVirtualServerVersionAction::class);
    $create->execute($other, new CreateVirtualServerVersionData(content: 'other v2'));
    $create->execute($other, new CreateVirtualServerVersionData(content: 'other v3'));

    expect(fn () => app(PublishVirtualServerVersionAction::class)->execute($server, 3))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(ShowVirtualServerVersionAction::class)->execute($server, 3))->toThrow(ModelNotFoundException::class)
        ->and($server->refresh()->publishedVersion?->version)->toBe(1);
});

it('lists a server\'s versions newest first and shows one', function (): void {
    Event::fake([
        VirtualServerVersionsListingActionEvent::class, VirtualServerVersionsListedActionEvent::class,
        VirtualServerVersionShowingActionEvent::class, VirtualServerVersionShownActionEvent::class,
    ]);
    $server = vsaServer();
    app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'v2'));
    vsaServer(null, ['slug' => 'other']);

    $page = app(ListVirtualServerVersionsAction::class)->execute($server);
    $first = app(ListVirtualServerVersionsAction::class)->execute($server, new ListVirtualServerVersionsData(perPage: 1));

    expect(array_map(fn (VirtualServerVersionModel $version): int => $version->version, $page->items()))->toBe([2, 1])
        ->and($first->total())->toBe(2)
        ->and($first->count())->toBe(1)
        ->and(app(ShowVirtualServerVersionAction::class)->execute($server, 2)->content)->toBe('v2');

    Event::assertDispatched(VirtualServerVersionsListingActionEvent::class);
    Event::assertDispatched(VirtualServerVersionsListedActionEvent::class);
    Event::assertDispatched(VirtualServerVersionShowingActionEvent::class);
    Event::assertDispatched(VirtualServerVersionShownActionEvent::class);
});

/**
 * A request-like object using the owner concern, naming a server by slug
 * within an owner, and refusing as a request does.
 */
function vsaResolver(string $slug, ?Model $owner): object
{
    return new class($slug, $owner)
    {
        use ResolvesOwnedVirtualServer;

        public function __construct(private readonly string $slug, private readonly ?Model $named) {}

        public function resolve(): VirtualServerModel
        {
            return $this->server();
        }

        public function may(string $ability): bool
        {
            return $this->allowsOnServer($ability);
        }

        protected function serverSlug(): mixed
        {
            return $this->slug;
        }

        protected function owner(): ?Model
        {
            return $this->named;
        }

        protected function refuseOwner(): never
        {
            throw new AuthorizationException('Refused.');
        }

        protected function allows(string $ability, Model|string $subject, array $arguments = []): bool
        {
            return Gate::allows($ability, [$subject, ...$arguments]);
        }
    };
}

it('resolves a server by slug within the owner the request names', function (): void {
    $unowned = vsaServer(null, ['slug' => 'desk']);
    $acme = vsaServer($this->ownerA, ['slug' => 'desk']);

    expect(vsaResolver('desk', null)->resolve()->is($unowned))->toBeTrue()
        ->and(vsaResolver('desk', $this->ownerA)->resolve()->is($acme))->toBeTrue()
        ->and(vsaResolver('desk', $this->ownerA)->may('view'))->toBeTrue()
        ->and(fn () => vsaResolver('desk', $this->ownerB)->resolve())->toThrow(ModelNotFoundException::class)
        ->and(fn () => vsaResolver('nope', null)->resolve())->toThrow(ModelNotFoundException::class);
});

it('refuses, rather than answers not found, an owner the caller may not list the servers of', function (): void {
    vsaServer($this->ownerA, ['slug' => 'desk']);
    signOutOfApi();
    auth()->forgetGuards();

    expect(fn () => vsaResolver('nope', $this->ownerA)->resolve())->toThrow(AuthorizationException::class);
});
