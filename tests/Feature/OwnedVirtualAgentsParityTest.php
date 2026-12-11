<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse as HttpResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\DeleteVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListRunnableAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentVersionsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\PublishVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\RunVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\SearchAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * HTTP and MCP parity for every changed operation (AC 27): the list,
 * search, the runnable agents, create and every slug-taking operation, each
 * with an owner, with no owner and with a foreign owner, answer alike over
 * both surfaces, and as the owner rule says:
 *
 * - owner: a member granted every virtual-agent ability in owner A's scope
 *   names A, and gets in;
 * - no owner: an admin holding the abilities globally names none, and gets
 *   in to the unowned agents;
 * - foreign owner: the member names owner B, whose agent of that slug they
 *   may not reach, and is refused (403, MCP `Unauthorized.`), never 404.
 */

beforeEach(function (): void {
    $permissions = FakePermissions::install();
    $this->ownerA = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $this->ownerB = OwnerModel::query()->create(['name' => 'Globex', 'slug' => 'globex']);
    $this->admin = UserFactory::new()->create();
    $this->member = UserFactory::new()->create();

    foreach (['view', 'create', 'update', 'delete', 'run'] as $ability) {
        $permissions->grant($this->admin, 'cortex.virtual-agents.'.$ability);
        $permissions->grant($this->member, 'cortex.virtual-agents.'.$ability, $this->ownerA);
    }

    DbAgent::fake(fn (): string => 'Done.');
});

afterEach(function (): void {
    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share: make them unique.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->update(['slug' => DB::raw("slug || '--' || id")]);
});

/**
 * @return array{owner_type: string, owner_id: string}
 */
function ovaParityPair(OwnerModel $owner): array
{
    return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $owner->getKey()];
}

function ovaParityOutcome(HttpResponse|McpResponse $response): string
{
    if ($response instanceof HttpResponse) {
        return match (true) {
            $response->status() < 300 => 'ok',
            in_array($response->status(), [401, 403], true) => 'refused',
            $response->status() === 404 => 'not found',
            $response->status() === 422 => 'invalid',
            default => 'status '.$response->status(),
        };
    }

    /** @var list<string> $errors */
    $errors = (fn (): array => $this->errors())->call($response);

    return match (true) {
        $errors === [] => 'ok',
        str_contains(implode("\n", $errors), 'Unauthorized.') => 'refused',
        str_contains(implode("\n", $errors), 'Not found.') => 'not found',
        default => 'invalid',
    };
}

/**
 * The `data` of an answer, the JSON body's or the tool's structured content's.
 */
function ovaParityData(HttpResponse|McpResponse $response): mixed
{
    if ($response instanceof HttpResponse) {
        return $response->json('data');
    }

    $content = (fn (): ?array => $this->structuredContent())->call($response);

    return $content['data'] ?? null;
}

/**
 * Each operation, called over one surface with a slug of its own, an owner
 * pair (or none), and whether its answer's data should match the other
 * surface's (reads) or only its outcome (writes, whose ids and versions
 * differ).
 *
 * @return array<string, array{reads: bool, http: Closure, mcp: Closure}>
 */
function ovaParityOperations(): array
{
    $route = fn (string $name, array $parameters = []): string => route('cortex.'.$name, $parameters);
    $create = fn (string $slug): array => ['name' => 'Made '.$slug, 'slug' => $slug, 'instructions' => 'Made.'];

    return [
        'list' => [
            'reads' => true,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('virtual-agents.index', $pair)),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(ListVirtualAgentsTool::class, $pair),
        ],
        'search' => [
            'reads' => true,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('search.index', ['q' => 'parity', ...$pair])),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(SearchAgentsTool::class, ['q' => 'parity', ...$pair]),
        ],
        'runnable' => [
            'reads' => true,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('runnable-agents.index', $pair)),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(ListRunnableAgentsTool::class, $pair),
        ],
        'create' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->postJson($route('virtual-agents.store'), [...$create('made-'.$slug), ...$pair]),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(CreateVirtualAgentTool::class, [...$create('made-'.$slug), ...$pair]),
        ],
        'show' => [
            'reads' => true,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('virtual-agents.show', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(ShowVirtualAgentTool::class, ['slug' => $slug, ...$pair]),
        ],
        'update' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->patchJson($route('virtual-agents.update', ['agent' => $slug]), ['description' => 'Changed.', ...$pair]),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(UpdateVirtualAgentTool::class, ['slug' => $slug, 'description' => 'Changed.', ...$pair]),
        ],
        'delete' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->deleteJson($route('virtual-agents.destroy', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(DeleteVirtualAgentTool::class, ['slug' => $slug, ...$pair]),
        ],
        'run' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->postJson($route('virtual-agents.run', ['agent' => $slug]), ['input' => 'Hi', ...$pair]),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(RunVirtualAgentTool::class, ['slug' => $slug, 'input' => 'Hi', ...$pair]),
        ],
        'versions.index' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('virtual-agents.versions.index', ['agent' => $slug, ...$pair])),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(ListVirtualAgentVersionsTool::class, ['slug' => $slug, ...$pair]),
        ],
        'versions.store' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->postJson($route('virtual-agents.versions.store', ['agent' => $slug]), ['content' => 'New.', ...$pair]),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(CreateVirtualAgentVersionTool::class, ['slug' => $slug, 'content' => 'New.', ...$pair]),
        ],
        'versions.show' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->getJson($route('virtual-agents.versions.show', ['agent' => $slug, 'version' => 1, ...$pair])),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(ShowVirtualAgentVersionTool::class, ['slug' => $slug, 'version' => 1, ...$pair]),
        ],
        'versions.publish' => [
            'reads' => false,
            'http' => fn (string $slug, array $pair): HttpResponse => test()->postJson($route('virtual-agents.versions.publish', ['agent' => $slug, 'version' => 1]), $pair),
            'mcp' => fn (string $slug, array $pair): McpResponse => mcpTool(PublishVirtualAgentVersionTool::class, ['slug' => $slug, 'version' => 1, ...$pair]),
        ],
    ];
}

it('answers each operation alike over http and mcp, with an owner, no owner and a foreign owner', function (string $operation, string $column, string $expected): void {
    $call = ovaParityOperations()[$operation];
    $owner = match ($column) {
        'owner' => $this->ownerA,
        'foreign owner' => $this->ownerB,
        default => null,
    };
    $pair = $owner === null ? [] : ovaParityPair($owner);
    signInToApi($column === 'no owner' ? $this->admin : $this->member);

    $answers = [];

    foreach (['http', 'mcp'] as $surface) {
        // Each surface gets agents of its own, so a write over one leaves the
        // other's alone; the slug is the same for reads, whose data must match.
        $slug = $call['reads'] ? 'parity' : Str::slug('parity-'.$operation.'-'.$surface);

        foreach ([null, $this->ownerA, $this->ownerB] as $holder) {
            if (! VirtualAgentModel::query()->ownedBy($holder)->where('slug', $slug)->exists()) {
                $factory = VirtualAgentModel::factory()->published();
                ($holder === null ? $factory : $factory->ownedBy($holder))->create(['slug' => $slug, 'name' => 'Parity '.$slug]);
            }
        }

        $response = $call[$surface]($slug, $pair);
        $answers[$surface] = ['outcome' => ovaParityOutcome($response), 'data' => $call['reads'] ? ovaParityData($response) : null];
    }

    expect($answers['http']['outcome'])->toBe($expected)
        ->and($answers['mcp'])->toBe($answers['http']);
})->with(function (): array {
    $rows = [];

    foreach (array_keys(ovaParityOperations()) as $operation) {
        $rows[$operation.', owner'] = [$operation, 'owner', 'ok'];
        $rows[$operation.', no owner'] = [$operation, 'no owner', 'ok'];
        $rows[$operation.', foreign owner'] = [$operation, 'foreign owner', 'refused'];
    }

    return $rows;
});
