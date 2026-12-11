<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\RedirectDomain\Actions\CreateRedirectDomainAction;
use RefactorCircus\Cortex\Domains\RedirectDomain\Data\CreateRedirectDomainData;
use RefactorCircus\Cortex\Domains\RedirectDomain\Mcp\Tools\CreateRedirectDomainTool;
use RefactorCircus\Cortex\Domains\RedirectDomain\Mcp\Tools\DeleteRedirectDomainTool;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Support\Policies\AllowsForOwner;
use RefactorCircus\Cortex\Support\Policies\Policy;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerPolicyFixture;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\Organization;

/**
 * For a domain with an owner, the bundled RedirectDomainPolicy also asks the
 * owner's own policy: a signed-in user who may `update` the owner may list,
 * add and remove its domains without the `cortex.redirect-domains.*`
 * abilities. The owner here is the workbench organization with the fixture
 * as its policy, standing in for a host's own owner policy. Every case runs over
 * the Gate, the JSON API and MCP, with Keystone's fake permissions granting
 * no ability unless the test says so.
 */
beforeEach(function (): void {
    signInToApi();

    FakePermissions::install();

    OwnerPolicyFixture::reset();

    Gate::policy(Organization::class, OwnerPolicyFixture::class);
});

afterEach(function (): void {
    OwnerPolicyFixture::reset();
});

function ownedPolicyOwner(): Organization
{
    $slug = 'org-'.Str::lower(Str::random(8));

    return Organization::query()->create(['name' => $slug, 'slug' => $slug]);
}

function ownedPolicyDomain(?Organization $owner, string $domain = 'claude.ai'): RedirectDomainModel
{
    return app(CreateRedirectDomainAction::class)->execute(new CreateRedirectDomainData(domain: $domain), $owner);
}

/**
 * The input naming an owner, as the JSON API and MCP take it.
 *
 * @return array{owner_type: string, owner_id: string}
 */
function ownedPolicyOwnerInput(Organization $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

function ownedPolicyUser(): GenericUser
{
    return new GenericUser(['id' => 1, 'name' => 'Owner admin', 'email' => 'admin@example.com']);
}

it('refuses a guest creating or deleting an owned domain, even when the owner policy would allow it', function (): void {
    $owner = ownedPolicyOwner();
    $domain = ownedPolicyDomain($owner);

    expect(Gate::forUser(null)->allows('create', [RedirectDomainModel::class, $owner]))->toBeFalse()
        ->and(Gate::forUser(null)->allows('delete', $domain))->toBeFalse()
        ->and(Gate::forUser(null)->allows('viewAny', [RedirectDomainModel::class, $owner]))->toBeFalse();

    // A guest gets 401 over HTTP (auth:api turns it away before the
    // policy), a refused signed-in user 403.
    signOutOfApi();

    $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertUnauthorized();
    $this->deleteJson(route('cortex.redirect-domains.destroy', $domain->id))->assertUnauthorized();

    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertHasErrors(['Unauthorized.']);
    mcpTool(DeleteRedirectDomainTool::class, ['id' => $domain->id])->assertHasErrors(['Unauthorized.']);

    expect(RedirectDomainModel::query()->pluck('domain')->all())->toBe(['https://claude.ai']);
});

it('refuses a signed-in user the owner policy does not let update the owner', function (): void {
    OwnerPolicyFixture::$allowsUpdate = false;
    $owner = ownedPolicyOwner();
    $domain = ownedPolicyDomain($owner);
    $user = ownedPolicyUser();
    $this->actingAs($user);

    expect(Gate::forUser($user)->allows('create', [RedirectDomainModel::class, $owner]))->toBeFalse()
        ->and(Gate::forUser($user)->allows('delete', $domain))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAny', [RedirectDomainModel::class, $owner]))->toBeFalse();

    $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertForbidden();
    $this->deleteJson(route('cortex.redirect-domains.destroy', $domain->id))->assertForbidden();

    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertHasErrors(['Unauthorized.']);
    mcpTool(DeleteRedirectDomainTool::class, ['id' => $domain->id])->assertHasErrors(['Unauthorized.']);

    expect(RedirectDomainModel::query()->pluck('domain')->all())->toBe(['https://claude.ai'])
        ->and(OwnerPolicyFixture::$asked)->toBeGreaterThan(0);
});

it('allows a signed-in user the owner policy lets update the owner', function (): void {
    $owner = ownedPolicyOwner();
    $user = ownedPolicyUser();
    $this->actingAs($user);

    $gateDomain = ownedPolicyDomain($owner, 'gate.example.com');

    expect(Gate::forUser($user)->allows('create', [RedirectDomainModel::class, $owner]))->toBeTrue()
        ->and(Gate::forUser($user)->allows('delete', $gateDomain))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewAny', [RedirectDomainModel::class, $owner]))->toBeTrue();

    $id = $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertCreated()
        ->assertJsonPath('data.owner_id', (string) $owner->getKey())
        ->json('data.id');
    $this->deleteJson(route('cortex.redirect-domains.destroy', $id))->assertNoContent();

    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'claude.ai', ...ownedPolicyOwnerInput($owner)])->assertOk();
    $mcp = RedirectDomainModel::query()->where('domain', 'https://claude.ai')->sole();

    expect($mcp->owner_id)->toBe((string) $owner->getKey());

    mcpTool(DeleteRedirectDomainTool::class, ['id' => $mcp->id])->assertOk();

    expect(RedirectDomainModel::query()->pluck('domain')->all())->toBe(['https://gate.example.com']);
});

it('lets a user granted the abilities in the owner\'s scope manage its domains without updating the owner', function (): void {
    OwnerPolicyFixture::$allowsUpdate = false;
    $owner = ownedPolicyOwner();
    $other = ownedPolicyOwner();
    $user = ownedPolicyUser();
    $this->actingAs($user);

    FakePermissions::install()->grant($user, 'cortex.redirect-domains.view', $owner)
        ->grant($user, 'cortex.redirect-domains.create', $owner)
        ->grant($user, 'cortex.redirect-domains.delete', $owner);

    expect(Gate::forUser($user)->allows('viewAny', [RedirectDomainModel::class, $owner]))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewAny', [RedirectDomainModel::class, $other]))->toBeFalse()
        ->and(Gate::forUser($user)->allows('create', [RedirectDomainModel::class, $other]))->toBeFalse()
        ->and(Gate::forUser($user)->allows('create', RedirectDomainModel::class))->toBeFalse();

    $id = $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com', ...ownedPolicyOwnerInput($owner)])
        ->assertCreated()
        ->json('data.id');
    $this->getJson(route('cortex.redirect-domains.index', ownedPolicyOwnerInput($owner)))->assertOk();
    $this->deleteJson(route('cortex.redirect-domains.destroy', $id))->assertNoContent();

    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'claude.ai', ...ownedPolicyOwnerInput($owner)])->assertOk();
    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'gemini.google.com', ...ownedPolicyOwnerInput($other)])
        ->assertHasErrors(['Unauthorized.']);

    expect(RedirectDomainModel::query()->pluck('domain')->all())->toBe(['https://claude.ai']);
});

it('lets only users granted the abilities globally manage domains without an owner', function (): void {
    $user = ownedPolicyUser();
    $this->actingAs($user);
    $gateDomain = ownedPolicyDomain(null, 'gate.example.com');

    expect(Gate::forUser(null)->allows('viewAny', RedirectDomainModel::class))->toBeFalse()
        ->and(Gate::forUser(null)->allows('create', RedirectDomainModel::class))->toBeFalse()
        ->and(Gate::forUser(null)->allows('delete', $gateDomain))->toBeFalse()
        ->and(Gate::forUser($user)->allows('create', RedirectDomainModel::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('delete', $gateDomain))->toBeFalse();

    $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com'])->assertForbidden();
    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'claude.ai'])->assertHasErrors(['Unauthorized.']);

    FakePermissions::install()->grant($user, 'cortex.redirect-domains.view')
        ->grant($user, 'cortex.redirect-domains.create')
        ->grant($user, 'cortex.redirect-domains.delete');

    $this->getJson(route('cortex.redirect-domains.index'))->assertOk();
    $id = $this->postJson(route('cortex.redirect-domains.store'), ['domain' => 'chatgpt.com'])
        ->assertCreated()
        ->assertJsonPath('data.owner_type', null)
        ->json('data.id');
    $this->deleteJson(route('cortex.redirect-domains.destroy', $id))->assertNoContent();

    mcpTool(CreateRedirectDomainTool::class, ['domain' => 'claude.ai'])->assertOk();
    $mcp = RedirectDomainModel::query()->where('domain', 'https://claude.ai')->sole();
    mcpTool(DeleteRedirectDomainTool::class, ['id' => $mcp->id])->assertOk();

    expect(RedirectDomainModel::query()->pluck('domain')->all())->toBe(['https://gate.example.com'])
        ->and(OwnerPolicyFixture::$asked)->toBe(0);
});

arch('the owner policy helper is a trait outside the domain folders')
    ->expect(AllowsForOwner::class)
    ->toBeTrait()
    ->not->toUse('RefactorCircus\Cortex\Domains');

arch('the bundled policies get the owner helper from Cortex\'s policy base')
    ->expect(Policy::class)
    ->toUseTrait(AllowsForOwner::class);

/**
 * A policy that is neither RedirectDomainPolicy nor VirtualAgentPolicy,
 * asking the owner helper as either of them would.
 */
function ownedPolicyThrowaway(): object
{
    return new class extends Policy
    {
        public function manage(?Authenticatable $user, ?Model $owner = null): bool
        {
            return $this->allowsForOwner($user, 'cortex.redirect-domains.create', $owner, 'update');
        }
    };
}

it('gives a throwaway policy the same hybrid answers through the owner helper', function (): void {
    $policy = ownedPolicyThrowaway();
    $owner = ownedPolicyOwner();
    $other = ownedPolicyOwner();
    $user = ownedPolicyUser();

    $answers = function (?Authenticatable $user, ?Model $owner) use ($policy): array {
        return [
            'throwaway' => $policy->manage($user, $owner),
            'redirect domains' => Gate::forUser($user)->allows('create', [RedirectDomainModel::class, $owner]),
        ];
    };

    // A guest, whatever the owner policy says.
    expect($answers(null, $owner))->toBe(['throwaway' => false, 'redirect domains' => false])
        ->and($answers(null, null))->toBe(['throwaway' => false, 'redirect domains' => false]);

    // The owner policy alone.
    expect($answers($user, $owner))->toBe(['throwaway' => true, 'redirect domains' => true]);

    OwnerPolicyFixture::$allowsUpdate = false;

    // Neither.
    expect($answers($user, $owner))->toBe(['throwaway' => false, 'redirect domains' => false])
        ->and($answers($user, null))->toBe(['throwaway' => false, 'redirect domains' => false]);

    // The ability in the owner's scope alone: that owner only.
    $permissions = FakePermissions::install()->grant($user, 'cortex.redirect-domains.create', $owner);

    expect($answers($user, $owner))->toBe(['throwaway' => true, 'redirect domains' => true])
        ->and($answers($user, $other))->toBe(['throwaway' => false, 'redirect domains' => false])
        ->and($answers($user, null))->toBe(['throwaway' => false, 'redirect domains' => false]);

    // Both.
    OwnerPolicyFixture::$allowsUpdate = true;

    expect($answers($user, $owner))->toBe(['throwaway' => true, 'redirect domains' => true]);

    // The ability globally covers every owner and none.
    OwnerPolicyFixture::$allowsUpdate = false;
    $permissions->grant($user, 'cortex.redirect-domains.create');

    expect($answers($user, $other))->toBe(['throwaway' => true, 'redirect domains' => true])
        ->and($answers($user, null))->toBe(['throwaway' => true, 'redirect domains' => true]);
});

it('refuses deleting a domain whose owner row no longer exists', function (): void {
    $owner = ownedPolicyOwner();
    $domain = ownedPolicyDomain($owner);
    $owner->delete();
    $user = ownedPolicyUser();
    $this->actingAs($user);

    expect(Gate::forUser($user)->allows('delete', $domain->fresh()))->toBeFalse();

    $this->deleteJson(route('cortex.redirect-domains.destroy', $domain->id))->assertForbidden();
    mcpTool(DeleteRedirectDomainTool::class, ['id' => $domain->id])->assertHasErrors(['Unauthorized.']);

    expect(RedirectDomainModel::query()->whereKey($domain->id)->exists())->toBeTrue()
        ->and(OwnerPolicyFixture::$asked)->toBe(0);
});
