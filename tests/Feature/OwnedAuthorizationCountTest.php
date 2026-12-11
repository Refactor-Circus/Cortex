<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListRunnableAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\SearchAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * Search and the runnable agents of one owner make a fixed number of
 * authorization calls, however many agents the owner has (AC 16): the one
 * Gate `view` on the owner inside `viewAnyOwned`, one lookup of the ability
 * in the owner's scope, and no `view` or `run` per agent. A `Gate::before`
 * probe counts the Gate's calls; a spy bound as Keystone's `Permissions`
 * counts the scope lookups, which are not Gate calls.
 */

beforeEach(function (): void {
    $fake = FakePermissions::install();
    $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->member = UserFactory::new()->create();
    $fake->grant($this->member, 'cortex.virtual-agents.view', $this->owner);
    $fake->grant($this->member, 'cortex.virtual-agents.run', $this->owner);

    $this->scopeLookups = $lookups = new ArrayObject;

    app()->instance(Permissions::class, new class($fake, $lookups) implements Permissions
    {
        public function __construct(private readonly FakePermissions $fake, private readonly ArrayObject $lookups) {}

        public function allows(?Authenticatable $user, string $ability, mixed $scope = null): bool
        {
            $this->lookups[] = [$ability, $scope === null ? null : $scope::class];

            return $this->fake->allows($user, $ability, $scope);
        }

        public function scopesWith(?Authenticatable $user, string $ability, string $scopeType): ?array
        {
            return $this->fake->scopesWith($user, $ability, $scopeType);
        }

        public function abilities(?Authenticatable $user, mixed $scope = null): ?array
        {
            return $this->fake->abilities($user, $scope);
        }

        public function isSuperAdmin(?Authenticatable $user): bool
        {
            return $this->fake->isSuperAdmin($user);
        }

        public function forget(?Authenticatable $user = null): void
        {
            $this->fake->forget($user);
        }
    });

    $this->gateCalls = $calls = new ArrayObject;

    Gate::before(function (?Authenticatable $user, string $ability, array $arguments) use ($calls): ?bool {
        $calls[] = [$ability, isset($arguments[0]) ? (is_object($arguments[0]) ? $arguments[0]::class : $arguments[0]) : null];

        return null;
    });

    signInToApi($this->member);
});

afterEach(function (): void {
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * The calls one request makes once the owner has `$count` agents.
 *
 * @return array{gate: list<array{0: string, 1: string|null}>, scope: list<array{0: string, 1: string|null}>, results: int}
 */
function ovaCountCalls(int $count, Closure $request): array
{
    $test = test();
    $existing = VirtualAgentModel::query()->ownedBy($test->owner)->count();

    for ($index = $existing; $index < $count; $index++) {
        VirtualAgentModel::factory()->ownedBy($test->owner)->create(['slug' => sprintf('counted-%02d', $index), 'name' => sprintf('Counted %02d', $index)]);
    }

    $test->gateCalls->exchangeArray([]);
    $test->scopeLookups->exchangeArray([]);

    $results = $request();

    return [
        'gate' => $test->gateCalls->getArrayCopy(),
        'scope' => array_values(array_filter($test->scopeLookups->getArrayCopy(), fn (array $lookup): bool => $lookup[1] !== null)),
        'results' => $results,
    ];
}

it('makes the same authorization calls for one owned agent as for twenty-five', function (string $surface, string $operation): void {
    $pair = ['owner_type' => $this->owner->getMorphClass(), 'owner_id' => (string) $this->owner->getKey()];

    $request = function () use ($surface, $operation, $pair): int {
        if ($surface === 'http') {
            $response = $operation === 'search'
                ? test()->getJson(route('cortex.search.index', ['q' => 'counted', ...$pair]))
                : test()->getJson(route('cortex.runnable-agents.index', $pair));

            return count($response->assertOk()->json('data'));
        }

        $response = $operation === 'search'
            ? mcpTool(SearchAgentsTool::class, ['q' => 'counted', ...$pair])
            : mcpTool(ListRunnableAgentsTool::class, $pair);

        $content = (fn (): ?array => $this->structuredContent())->call($response->assertOk());

        return count($content['data'] ?? []);
    };

    $one = ovaCountCalls(1, $request);
    $many = ovaCountCalls(25, $request);

    // Search answers at most five virtual agents, the runnable agents all.
    expect($one['results'])->toBe(1)
        ->and($many['results'])->toBe($operation === 'search' ? 5 : 25)
        ->and($many['gate'])->toBe($one['gate'])
        ->and($many['scope'])->toBe($one['scope']);

    // The single Gate `view` on the owner is the one inside viewAnyOwned,
    // and the scope is looked up once.
    $ownerViews = array_filter($one['gate'], fn (array $call): bool => $call === ['view', OwnerModel::class]);

    expect(array_values(array_filter($one['gate'], fn (array $call): bool => $call[0] === 'viewAnyOwned')))->toBe([['viewAnyOwned', VirtualAgentModel::class]])
        ->and(count($ownerViews))->toBe(1)
        ->and($one['scope'])->toBe([['cortex.virtual-agents.view', OwnerModel::class]]);

    // Never a check of view or run per agent.
    $perAgent = array_filter(
        $many['gate'],
        fn (array $call): bool => $call[1] === VirtualAgentModel::class && in_array($call[0], ['view', 'run', 'viewOwned', 'runOwned'], true),
    );

    expect($perAgent)->toBe([]);
})->with(['http', 'mcp'])->with(['search', 'runnable']);
