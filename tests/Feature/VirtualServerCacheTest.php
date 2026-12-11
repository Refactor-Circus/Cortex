<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\PublishVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use Workbench\Database\Factories\UserFactory;

/*
 * A virtual server's instructions are its published version's content,
 * cached through PublicationCache under the server's id (AC 12, 13): the
 * first request after a publish gets the new content, re-publishing an
 * older version serves it again, update and delete forget the entry, and an
 * unpublished state is never cached past a later publish.
 *
 * The test host grants signed-in users every `cortex.*` ability.
 */

beforeEach(function (): void {
    Cache::store('array')->flush();

    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

    (fn () => $this->registerServeRoute())->call(app()->getProvider(VirtualServerServiceProvider::class));

    $this->actingAs(UserFactory::new()->create(), 'api');
});

function vsCacheKey(VirtualServerModel $server): string
{
    return app(PublicationCache::class)->virtualServerKey($server->id);
}

function vsCacheInitialize(VirtualServerModel $server): TestResponse
{
    return test()->postJson(route(VirtualServerServiceProvider::SERVE_ROUTE, ['server' => $server->id]), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'cache-test', 'version' => '1.0.0']],
    ]);
}

function vsCacheInstructions(VirtualServerModel $server): ?string
{
    /** @var string|null */
    return vsCacheInitialize($server)->assertOk()->json('result.instructions');
}

function vsCacheVersion(VirtualServerModel $server, string $content, bool $publish = true): void
{
    app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData($content, $publish));
}

it('caches the published instructions under the server id', function (): void {
    $server = VirtualServerModel::factory()->create();
    vsCacheVersion($server, 'First instructions.');
    vsCacheVersion($server, 'Second instructions.', publish: false);

    expect(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse()
        ->and(vsCacheInstructions($server))->toBe('First instructions.')
        ->and(Cache::store('array')->get(vsCacheKey($server)))->toBe('First instructions.');

    // Moving the pointer behind the actions' back: the cached content is served.
    DB::table(Tables::name('virtual_servers'))->where('id', $server->id)->update([
        'published_version_id' => $server->versions()->where('version', 2)->value('id'),
    ]);

    expect(vsCacheInstructions($server))->toBe('First instructions.');
});

it('serves new content on the first request after a publish', function (): void {
    $server = VirtualServerModel::factory()->create();
    vsCacheVersion($server, 'First instructions.');

    expect(vsCacheInstructions($server))->toBe('First instructions.');

    vsCacheVersion($server, 'Second instructions.');

    expect(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse()
        ->and(vsCacheInstructions($server))->toBe('Second instructions.');
});

it('forgets the entry and serves the older content when an older version is re-published', function (): void {
    $server = VirtualServerModel::factory()->create();
    vsCacheVersion($server, 'First instructions.', publish: false);
    vsCacheVersion($server, 'Second instructions.', publish: false);

    $publish = app(PublishVirtualServerVersionAction::class);

    $publish->execute($server, 2);

    expect(vsCacheInstructions($server))->toBe('Second instructions.')
        ->and(Cache::store('array')->has(vsCacheKey($server)))->toBeTrue();

    $publish->execute($server, 1);

    expect(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse()
        ->and(vsCacheInstructions($server))->toBe('First instructions.');
});

it('forgets the entry when the server is updated', function (): void {
    $server = VirtualServerModel::factory()->published('Cached instructions.')->create();

    expect(vsCacheInstructions($server))->toBe('Cached instructions.')
        ->and(Cache::store('array')->has(vsCacheKey($server)))->toBeTrue();

    app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(name: 'Renamed'));

    expect(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse()
        ->and(vsCacheInstructions($server))->toBe('Cached instructions.');
});

it('forgets the entry when the server is deleted', function (): void {
    $server = VirtualServerModel::factory()->published('Cached instructions.')->create();

    expect(vsCacheInstructions($server))->toBe('Cached instructions.')
        ->and(Cache::store('array')->has(vsCacheKey($server)))->toBeTrue();

    app(DeleteVirtualServerAction::class)->execute($server);

    expect(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse();
});

it('never caches an unpublished state past a later publish', function (): void {
    $server = VirtualServerModel::factory()->create();
    vsCacheVersion($server, 'Late instructions.', publish: false);

    expect(vsCacheInitialize($server)->assertStatus(400)->json('error.message'))->toBe(__('cortex::virtual-servers.not-published'))
        ->and(Cache::store('array')->has(vsCacheKey($server)))->toBeFalse();

    // Published behind the actions' back, so nothing is forgotten: still served at once.
    DB::table(Tables::name('virtual_servers'))->where('id', $server->id)->update([
        'published_version_id' => $server->versions()->where('version', 1)->value('id'),
    ]);

    expect(vsCacheInstructions($server))->toBe('Late instructions.');
});
