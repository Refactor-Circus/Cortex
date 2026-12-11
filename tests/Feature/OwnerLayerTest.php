<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse as HttpResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use RefactorCircus\Cortex\Domains\RedirectDomain\Mcp\Tools\CreateRedirectDomainTool;
use RefactorCircus\Cortex\Domains\RedirectDomain\Mcp\Tools\ListRedirectDomainsTool;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\Organization;
use Workbench\App\Models\User;
use Workbench\App\Policies\OrganizationPolicy;

/*
 * The shared owner layer (AC 3): `ownerRules()` and `owner()` on both
 * request bases, asked here through the redirect-domain list and create,
 * over HTTP and MCP. Syntax first (422, MCP: the validation error), then
 * authorization and existence, which answer alike (403, MCP
 * `Unauthorized.`), so a missing owner cannot be told from an owner the
 * caller may not reach.
 */

beforeEach(function (): void {
    $this->morphMapBefore = Relation::$morphMap;
    $this->user = signInToApi();
    $this->permissions = FakePermissions::install();
    $this->organization = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);
});

afterEach(function (): void {
    Relation::$morphMap = $this->morphMapBefore;
});

/**
 * The whole JSON-RPC answer to a tool call, to compare two refusals.
 *
 * @return array<string, mixed>
 */
function ownerLayerMcpAnswer(McpResponse $response): array
{
    /** @var array<string, mixed> */
    return (fn (): array => $this->response->toArray())->call($response);
}

/**
 * @return array{0: int, 1: mixed}
 */
function ownerLayerHttpAnswer(HttpResponse $response): array
{
    return [$response->status(), $response->json()];
}

function ownerLayerList(array $pair): HttpResponse
{
    return test()->getJson(route('cortex.redirect-domains.index', $pair));
}

it('resolves an owner by morph alias or model class name, by route key or key', function (): void {
    Relation::morphMap(['workspace' => Organization::class]);

    expect(Owners::modelClass('workspace'))->toBe(Organization::class)
        ->and(Owners::modelClass(Organization::class))->toBe(Organization::class)
        ->and(Owners::modelClass(stdClass::class))->toBeNull()
        ->and(Owners::modelClass('roster.organization'))->toBeNull()
        ->and(Owners::modelClass('workspace:team'))->toBeNull()
        ->and(Owners::modelClass(''))->toBeNull()
        ->and(Owners::find('workspace', 'acme')?->is($this->organization))->toBeTrue()
        ->and(Owners::find(Organization::class, (string) $this->organization->getKey())?->is($this->organization))->toBeTrue()
        ->and(Owners::find(Organization::class, 'nobody'))->toBeNull()
        ->and(Owners::find('roster.organization', 'acme'))->toBeNull()
        ->and(Owners::key(null, null))->toBe('')
        ->and(Owners::key('workspace', '12'))->toBe('workspace:12')
        ->and(Owners::keyFor(null))->toBe('')
        ->and(Owners::keyFor($this->organization))->toBe('workspace:'.$this->organization->getKey());
});

it('answers an owner the caller may reach', function (): void {
    ownerLayerList(['owner_type' => Organization::class, 'owner_id' => 'acme'])->assertOk();
    mcpTool(ListRedirectDomainsTool::class, ['owner_type' => Organization::class, 'owner_id' => 'acme'])->assertOk();
});

it('refuses malformed owner input with a validation error, over http and mcp', function (array $pair, string $field): void {
    // Syntax is checked before authorization: a caller who could reach no
    // owner at all still gets the validation error.
    OrganizationPolicy::$deniesUpdate = true;

    ownerLayerList($pair)->assertUnprocessable()->assertJsonValidationErrors($field);

    $mcp = mcpTool(ListRedirectDomainsTool::class, $pair)->assertHasErrors();

    expect(json_encode(ownerLayerMcpAnswer($mcp)))->not->toContain('Unauthorized.');
})->with([
    'type without id' => [['owner_type' => Organization::class], 'owner_id'],
    'id without type' => [['owner_id' => 'acme'], 'owner_type'],
    'a screen name, not a morph type' => [['owner_type' => 'roster.organization', 'owner_id' => 'acme'], 'owner_type'],
    'a class that is no model' => [['owner_type' => stdClass::class, 'owner_id' => 'acme'], 'owner_type'],
    'an unknown class' => [['owner_type' => 'Nope\\Missing', 'owner_id' => 'acme'], 'owner_type'],
    'a type containing the separator' => [['owner_type' => 'team:workspace', 'owner_id' => 'acme'], 'owner_type'],
    'a type over 64 characters' => [['owner_type' => str_repeat('t', Owners::TYPE_LENGTH + 1), 'owner_id' => 'acme'], 'owner_type'],
    'an id over 128 characters' => [['owner_type' => Organization::class, 'owner_id' => str_repeat('9', Owners::ID_LENGTH + 1)], 'owner_id'],
]);

it('takes a pair at the maximum lengths as well formed', function (): void {
    $alias = str_repeat('w', Owners::TYPE_LENGTH);
    Relation::morphMap([$alias => Organization::class]);
    $pair = ['owner_type' => $alias, 'owner_id' => str_repeat('9', Owners::ID_LENGTH)];

    // Well formed, so it gets past validation to the (missing) owner.
    ownerLayerList($pair)->assertForbidden();
    mcpTool(ListRedirectDomainsTool::class, $pair)->assertHasErrors(['Unauthorized.']);
});

it('answers a missing owner exactly as an owner the caller may not reach, over http and mcp', function (): void {
    $missing = ['owner_type' => Organization::class, 'owner_id' => 'nobody'];
    $existing = ['owner_type' => Organization::class, 'owner_id' => 'acme'];

    // The bodies a client gets: with debug on, each would carry its own
    // stack trace, which differs by the calling line alone.
    config()->set('app.debug', false);

    $httpMissing = ownerLayerHttpAnswer(ownerLayerList($missing)->assertForbidden());
    $mcpMissing = ownerLayerMcpAnswer(mcpTool(ListRedirectDomainsTool::class, $missing)->assertHasErrors(['Unauthorized.']));

    OrganizationPolicy::$deniesUpdate = true;

    $httpUnauthorized = ownerLayerHttpAnswer(ownerLayerList($existing)->assertForbidden());
    $mcpUnauthorized = ownerLayerMcpAnswer(mcpTool(ListRedirectDomainsTool::class, $existing)->assertHasErrors(['Unauthorized.']));

    expect($httpMissing)->toBe($httpUnauthorized)
        ->and($mcpMissing)->toBe($mcpUnauthorized);

    // A syntax error is the only answer that differs.
    $httpInvalid = ownerLayerHttpAnswer(ownerLayerList(['owner_type' => Organization::class])->assertUnprocessable());
    $mcpInvalid = ownerLayerMcpAnswer(mcpTool(ListRedirectDomainsTool::class, ['owner_type' => Organization::class])->assertHasErrors());

    expect($httpInvalid)->not->toBe($httpUnauthorized)
        ->and($mcpInvalid)->not->toBe($mcpUnauthorized);
});

it('refuses a missing owner even to a caller holding the ability everywhere, and creates nothing', function (): void {
    $this->permissions->grant($this->user, 'cortex.redirect-domains.view')
        ->grant($this->user, 'cortex.redirect-domains.create');

    $missing = ['owner_type' => Organization::class, 'owner_id' => 'nobody'];

    ownerLayerList($missing)->assertForbidden();
    $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'claude.ai', ...$missing])->assertForbidden();

    mcpTool(ListRedirectDomainsTool::class, $missing)->assertHasErrors(['Unauthorized.']);
    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'claude.ai', ...$missing])->assertHasErrors(['Unauthorized.']);

    expect(RedirectDomainModel::query()->count())->toBe(0);
});

it('resolves an owner once per request', function (): void {
    $this->permissions->grant($this->user, 'cortex.redirect-domains.create', $this->organization);

    // Keen reads the action's subject back for its audit snapshot, which is
    // not the owner layer's lookup: count the request's queries alone.
    config()->set('cortex.audit.enabled', false);

    $queries = 0;
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'organizations')) {
            $queries++;
        }
    });

    $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'claude.ai', 'owner_type' => Organization::class, 'owner_id' => 'acme'])
        ->assertCreated();

    // One lookup by route key, though authorize() and persist() both ask.
    expect($queries)->toBe(1);
});

it('treats a well-formed owner of another model type alike', function (): void {
    // The agent's class name is longer than an owner type may be (64), so it
    // is named by a morph alias, as a host names its owner models.
    Relation::morphMap(['agent' => VirtualAgentModel::class]);
    $agent = VirtualAgentModel::factory()->create();
    $user = User::query()->findOrFail($this->user->getAuthIdentifier());

    ownerLayerList(['owner_type' => $agent->getMorphClass(), 'owner_id' => (string) $agent->getKey()])->assertForbidden();
    ownerLayerList(['owner_type' => $user->getMorphClass(), 'owner_id' => (string) $user->getKey()])->assertOk();
});
