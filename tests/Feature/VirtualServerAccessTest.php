<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualMcpServer;
use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * Who reaches a virtual server over the serve route (AC 10, 11): every MCP
 * request (`initialize`, `tools/list`, `tools/call`) resolves the server by
 * ULID and asks `connect` (`connectOwned` for an owned server) for the
 * caller. An unknown or malformed ULID, a refused caller (a guest the policy
 * refuses included) and a server whose owner is gone all answer the same
 * 404 (D-106); a guest the auth middleware stops gets its 401.
 *
 * Keystone's fake permissions grant nothing unless a test says so.
 */

beforeEach(function (): void {
    Cache::store('array')->flush();

    $this->permissions = FakePermissions::install();
    $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->other = OwnerModel::query()->create(['name' => 'Other', 'slug' => 'other']);
    $this->member = UserFactory::new()->create();

    virtualAccessServe(['api', 'auth:api']);
});

/**
 * Serve virtual servers behind this middleware list.
 *
 * @param  list<string>  $middleware
 */
function virtualAccessServe(array $middleware): void
{
    config()->set('cortex.mcp.virtual.enabled', true);
    config()->set('cortex.mcp.virtual.middleware', $middleware);

    (fn () => $this->registerServeRoute())->call(app()->getProvider(VirtualServerServiceProvider::class));
}

/**
 * A legacy (pre-2026) JSON-RPC message of each request type a client sends.
 *
 * @return array<string, mixed>
 */
function virtualAccessMessage(string $method): array
{
    return match ($method) {
        'initialize' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => new stdClass,
            'clientInfo' => ['name' => 'access-test', 'version' => '1.0.0'],
        ]],
        'tools/list' => ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => new stdClass],
        'tools/call' => ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => [
            'name' => 'anything',
            'arguments' => new stdClass,
        ]],
        default => throw new InvalidArgumentException($method),
    };
}

/**
 * Send one MCP message to the server the id names.
 */
function virtualAccessSend(string $server, string $method): TestResponse
{
    return test()->postJson(route(VirtualServerServiceProvider::SERVE_ROUTE, ['server' => $server]), virtualAccessMessage($method));
}

/**
 * Assert the server was served: a JSON-RPC answer, not the 404.
 */
function virtualAccessExpectServed(TestResponse $response, string $method): void
{
    expect($response->status())->not->toBe(404)
        ->and($response->json('jsonrpc'))->toBe('2.0');

    if ($method !== 'tools/call') {
        $response->assertOk();
    }
}

/**
 * Assert the one 404 every unreachable server answers.
 */
function virtualAccessExpectNotFound(TestResponse $response): void
{
    $response->assertNotFound();

    expect($response->getContent())->toBe(VirtualMcpServer::notFound()->getContent());
}

/**
 * Record the connect checks asked of the Gate about virtual servers.
 *
 * @return ArrayObject<int, string>
 */
function virtualAccessRecordConnects(): ArrayObject
{
    $asked = new ArrayObject;

    Gate::after(function (?Authenticatable $user, string $ability, mixed $result, array $arguments) use ($asked): void {
        if (in_array($ability, ['connect', 'connectOwned'], true) && ($arguments[0] ?? null) instanceof VirtualServerModel) {
            $asked[] = $ability.' '.$arguments[0]->slug;
        }
    });

    return $asked;
}

function virtualAccessRequestTypes(): array
{
    return ['initialize' => ['initialize'], 'tools/list' => ['tools/list'], 'tools/call' => ['tools/call']];
}

it('checks connect for an unowned server on every request type', function (string $method): void {
    $server = VirtualServerModel::factory()->published()->create(['slug' => 'shared']);
    $asked = virtualAccessRecordConnects();

    $this->actingAs($this->member, 'api');

    virtualAccessExpectNotFound(virtualAccessSend($server->id, $method));

    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    virtualAccessExpectServed(virtualAccessSend($server->id, $method), $method);

    expect($asked->getArrayCopy())->toBe(['connect shared', 'connect shared']);
})->with(virtualAccessRequestTypes());

it('checks connectOwned for an owned server on every request type, in the owner\'s scope or globally', function (string $method): void {
    $server = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create(['slug' => 'support']);
    $asked = virtualAccessRecordConnects();

    $this->actingAs($this->member, 'api');

    // A grant in another owner's scope opens nothing here.
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect', $this->other);

    virtualAccessExpectNotFound(virtualAccessSend($server->id, $method));

    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect', $this->owner);

    virtualAccessExpectServed(virtualAccessSend($server->id, $method), $method);

    // A global grant counts in every owner's scope (NEX-11 D-015).
    $global = UserFactory::new()->create();
    FakePermissions::install()->grant($global, 'cortex.virtual-servers.connect');

    $this->actingAs($global, 'api');

    virtualAccessExpectServed(virtualAccessSend($server->id, $method), $method);

    expect($asked->getArrayCopy())->toBe(['connectOwned support', 'connectOwned support', 'connectOwned support']);
})->with(virtualAccessRequestTypes());

it('serves initialize and tools/list to a caller with connect', function (): void {
    $server = VirtualServerModel::factory()->published()->create(['name' => 'Support desk']);
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $this->actingAs($this->member, 'api');

    virtualAccessSend($server->id, 'initialize')
        ->assertOk()
        ->assertJsonPath('id', 1)
        ->assertJsonPath('result.serverInfo.name', 'Support desk');

    expect(virtualAccessSend($server->id, 'tools/list')->assertOk()->json('result.tools'))->toBeArray();
});

it('refuses a tools/call once connect is revoked after tools/list', function (): void {
    $server = VirtualServerModel::factory()->published()->create();
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $this->actingAs($this->member, 'api');

    virtualAccessExpectServed(virtualAccessSend($server->id, 'initialize'), 'initialize');
    virtualAccessExpectServed(virtualAccessSend($server->id, 'tools/list'), 'tools/list');

    // Revoked: a fresh store without the grant.
    FakePermissions::install();

    virtualAccessExpectNotFound(virtualAccessSend($server->id, 'tools/call'));
    virtualAccessExpectNotFound(virtualAccessSend($server->id, 'tools/list'));
});

it('checks connect on a direct tools/call with no prior list', function (): void {
    $server = VirtualServerModel::factory()->published()->create(['slug' => 'direct']);
    $owned = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create(['slug' => 'owned-direct']);
    $asked = virtualAccessRecordConnects();

    $this->actingAs($this->member, 'api');

    // A client that skips initialize and tools/list is still refused.
    virtualAccessExpectNotFound(virtualAccessSend($server->id, 'tools/call'));
    virtualAccessExpectNotFound(virtualAccessSend($owned->id, 'tools/call'));

    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    virtualAccessExpectServed(virtualAccessSend($server->id, 'tools/call'), 'tools/call');
    virtualAccessExpectServed(virtualAccessSend($owned->id, 'tools/call'), 'tools/call');

    expect($asked->getArrayCopy())->toBe(['connect direct', 'connectOwned owned-direct', 'connect direct', 'connectOwned owned-direct']);
});

it('answers a guest the auth middleware stops with the middleware\'s 401', function (string $method): void {
    $server = VirtualServerModel::factory()->published()->create();
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    virtualAccessSend($server->id, $method)
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.'])
        ->assertHeader('WWW-Authenticate');
})->with(virtualAccessRequestTypes());

it('answers a guest that reaches the policy and is refused connect with the 404, never a served server', function (string $method): void {
    // Permissive middleware that does not authenticate: the policy refuses the guest.
    virtualAccessServe(['web']);

    $server = VirtualServerModel::factory()->published()->create();
    $owned = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create();

    virtualAccessExpectNotFound(virtualAccessSend($server->id, $method));
    virtualAccessExpectNotFound(virtualAccessSend($owned->id, $method));
})->with(virtualAccessRequestTypes());

it('answers unknown, malformed, refused, guest-refused and orphaned-owner servers with identical 404 bodies', function (string $method): void {
    virtualAccessServe(['web']);

    $server = VirtualServerModel::factory()->published()->create();
    $orphan = VirtualServerModel::factory()->published()->ownedBy($this->other)->create();
    $holder = UserFactory::new()->create();

    // Every grant there is, globally and in the owner's scope: the orphan still answers 404.
    $this->permissions->grant($holder, 'cortex.virtual-servers.connect')
        ->grant($holder, 'cortex.virtual-servers.view')
        ->grant($holder, 'cortex.virtual-servers.connect', $this->other);

    $this->other->delete();

    $responses = [];

    // A guest the policy refuses.
    $responses['guest refused'] = virtualAccessSend($server->id, $method);

    $this->actingAs($holder);

    $responses['unknown'] = virtualAccessSend(strtolower((string) Str::ulid()), $method);
    $responses['malformed'] = virtualAccessSend('not-a-ulid', $method);
    $responses['malformed, ULID length'] = virtualAccessSend(str_repeat('u', 26), $method);
    $responses['orphaned owner'] = virtualAccessSend($orphan->id, $method);

    // The same server a holder of connect is served.
    virtualAccessExpectServed(virtualAccessSend($server->id, $method), $method);

    $this->actingAs($this->member);

    $responses['refused'] = virtualAccessSend($server->id, $method);

    $bodies = [];

    foreach ($responses as $case => $response) {
        expect($response->status())->toBe(404, $case);

        $bodies[$case] = $response->getContent();
    }

    expect(array_unique($bodies))->toHaveCount(1)
        ->and(json_decode((string) reset($bodies), true))->toBe(['message' => 'Not found.']);
})->with(virtualAccessRequestTypes());

it('answers 404 for a server whose owner is gone even to a global connect holder, and warns once', function (): void {
    Log::spy();

    $server = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create();
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $this->actingAs($this->member, 'api');

    virtualAccessExpectServed(virtualAccessSend($server->id, 'initialize'), 'initialize');

    $this->owner->delete();

    foreach (['initialize', 'tools/list', 'tools/call'] as $method) {
        virtualAccessExpectNotFound(virtualAccessSend($server->id, $method));
    }

    // With Cortex's authorization off every signed-in user passes the policy; the orphan still does not.
    config()->set('cortex.authorization.enabled', false);

    virtualAccessExpectNotFound(virtualAccessSend($server->id, 'tools/call'));

    Log::shouldHaveReceived('warning')
        ->with(VirtualMcpServer::ORPHANED_OWNER_WARNING, Mockery::on(fn (array $context): bool => $context['server'] === $server->id))
        ->once();
});

it('answers 404 for a server whose owner type no longer names a model', function (): void {
    $server = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create();
    $this->permissions->grant($this->member, 'cortex.virtual-servers.connect');

    $server->owner_type = 'retired-alias';
    $server->save();

    $this->actingAs($this->member, 'api');

    virtualAccessExpectNotFound(virtualAccessSend($server->id, 'initialize'));
});
