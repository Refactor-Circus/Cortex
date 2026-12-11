<?php

declare(strict_types=1);

use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The virtual server version routes (AC 4, AC 9): list (an empty page too),
 * create (the next number, published only when asked), show and publish
 * (any version of the server, an older one included, D-108). A version
 * number only another server has is not found under this one (404), and
 * adding a version to a server the caller may not update is refused (403).
 */

beforeEach(function (): void {
    $this->user = signInToApi();
});

function vsvServer(string $slug, ?string $published = 'v1'): VirtualServerModel
{
    $factory = VirtualServerModel::factory();

    return ($published === null ? $factory : $factory->published($published))->create(['slug' => $slug]);
}

it('lists no versions of a server without any, then its versions newest first', function (): void {
    vsvServer('desk', null);

    $this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);

    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v1'])->assertCreated();
    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2'])->assertCreated();

    $this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))
        ->assertOk()
        ->assertJsonPath('data.*.version', [2, 1])
        ->assertJsonPath('data.*.content', ['v2', 'v1']);
});

it('creates the next version without publishing it by default', function (): void {
    vsvServer('desk');

    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2'])
        ->assertCreated()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.content', 'v2');

    $this->getJson(route('cortex.virtual-servers.show', 'desk'))->assertJsonPath('data.published_version', 1);
});

it('publishes a new version straight away when asked', function (): void {
    vsvServer('desk');

    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2', 'publish' => true])
        ->assertCreated()
        ->assertJsonPath('data.version', 2);

    $this->getJson(route('cortex.virtual-servers.show', 'desk'))->assertJsonPath('data.published_version', 2);
});

it('validates the version content', function (): void {
    vsvServer('desk');

    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');

    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2', 'publish' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('publish');
});

it('shows a version, and answers 404 for a number the server has not', function (): void {
    vsvServer('desk', 'Serve the desk.');

    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 1]))
        ->assertOk()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.content', 'Serve the desk.');

    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 9]))->assertNotFound();
    $this->getJson(route('cortex.virtual-servers.versions.show', ['nope', 1]))->assertNotFound();
});

it('publishes any version of the server, an older one included', function (): void {
    vsvServer('desk');
    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2'])->assertCreated();

    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 2]))
        ->assertOk()
        ->assertJsonPath('data.slug', 'desk')
        ->assertJsonPath('data.published_version', 2);

    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 1]))
        ->assertOk()
        ->assertJsonPath('data.published_version', 1);

    $this->getJson(route('cortex.virtual-servers.show', 'desk'))->assertJsonPath('data.published_version', 1);
});

it('answers 404 for a version only another server has, on show and publish', function (): void {
    $desk = vsvServer('desk');
    vsvServer('other');
    $this->postJson(route('cortex.virtual-servers.versions.store', 'other'), ['content' => 'other v2'])->assertCreated();
    $this->postJson(route('cortex.virtual-servers.versions.store', 'other'), ['content' => 'other v3'])->assertCreated();

    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 3]))->assertNotFound();
    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 3]))->assertNotFound();

    expect($desk->refresh()->publishedVersion?->version)->toBe(1)
        ->and($desk->versions()->count())->toBe(1);

    $this->postJson(route('cortex.virtual-servers.versions.publish', ['other', 3]))
        ->assertOk()
        ->assertJsonPath('data.published_version', 3);
});

it('refuses with 403 a version create or publish on a server the caller may view but not update', function (): void {
    $permissions = FakePermissions::install();
    $permissions->grant($this->user, 'cortex.virtual-servers.view');
    $server = vsvServer('desk');

    $this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))->assertOk();
    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 1]))->assertOk();
    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2'])->assertForbidden();
    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 1]))->assertForbidden();

    expect($server->versions()->count())->toBe(1);
});

it('answers a guest 401 on every version route', function (): void {
    $server = vsvServer('desk');
    signOutOfApi();

    $this->getJson(route('cortex.virtual-servers.versions.index', 'desk'))->assertUnauthorized();
    $this->postJson(route('cortex.virtual-servers.versions.store', 'desk'), ['content' => 'v2'])->assertUnauthorized();
    $this->getJson(route('cortex.virtual-servers.versions.show', ['desk', 1]))->assertUnauthorized();
    $this->postJson(route('cortex.virtual-servers.versions.publish', ['desk', 1]))->assertUnauthorized();

    expect($server->versions()->count())->toBe(1);
});
