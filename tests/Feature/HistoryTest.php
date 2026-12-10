<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Testing\TestResponse as McpTestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\McpTools;

/*
 * Cortex's history is Keen's (criteria 19-21): Keen serves
 * `cortex.history.index` in Cortex's route group and adds
 * `list-cortex-history-tool` to CortexServer's tool search group. Cortex
 * declares neither; it only decides who may read it.
 */

beforeEach(function (): void {
    signInToApi();
});

/**
 * Two Cortex entries and one of the application's own, oldest first.
 */
function recordCortexHistory(): void
{
    Keen::record('cortex.first-note')->source('cortex')->with(['n' => 1])->save();
    Keen::record('app.note')->with(['n' => 2])->save();
    Keen::record('cortex.second-note')->source('cortex')->with(['n' => 3])->save();
}

/**
 * Keen's history tool for Cortex, as its hook builds it.
 */
function cortexHistoryTool(): ListHistoryTool
{
    return new ListHistoryTool(app(PackageRegistry::class)->get('cortex'));
}

/**
 * The tool names CortexServer's tool search finds for the query.
 *
 * @return list<string>
 */
function cortexToolSearch(string $query): array
{
    $search = (new CortexServer(new FakeTransporter))->createContext()->tools()
        ->first(fn (Tool $tool): bool => $tool instanceof SearchTools);

    expect($search)->toBeInstanceOf(SearchTools::class);

    /** @var SearchTools $search */
    $response = CortexServer::tool($search, ['query' => $query, 'limit' => 50])->assertOk();

    /** @var array{result: array{content: list<array{text: string}>}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);

    /** @var array{tools: list<array{name: string}>} $found */
    $found = json_decode($payload['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);

    return array_column($found['tools'], 'name');
}

/**
 * @return array<string, mixed>
 */
function cortexHistoryStructuredContent(McpTestResponse $response): array
{
    /** @var array{result: array{structuredContent: array<string, mixed>}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);

    return $payload['result']['structuredContent'];
}

it('no longer ships a history tool of its own', function (): void {
    $names = array_map(fn (string $tool): string => app($tool)->name(), CortexServer::TOOLS);

    expect(class_exists('RefactorCircus\Cortex\Mcp\Tools\ListCortexHistoryTool'))->toBeFalse()
        ->and(CortexServer::TOOLS)->toHaveCount(33)
        ->and($names)->not->toContain('list-cortex-history-tool');
});

it('neither loads history routes nor authorizes history on its package definition', function (): void {
    $source = (string) file_get_contents((string) (new ReflectionClass(CortexServiceProvider::class))->getFileName());

    expect($source)->not->toMatch('/loadHistoryRoutes\s*\(/')
        ->and($source)->not->toMatch('/->\s*authorizeHistory\s*\(/');
});

it('decides its history through Keen', function (): void {
    expect(Keen::decidesHistory('cortex'))->toBeTrue();
});

it('has Keen serve cortex.history.index at /cortex/history behind Cortex\'s route middleware', function (): void {
    $middleware = Route::getRoutes()->getByName('cortex.history.index')?->gatherMiddleware();

    expect(route('cortex.history.index', absolute: false))->toBe('/cortex/history')
        ->and(config('cortex.routes.middleware'))->toBe(['api', 'auth:api']);

    foreach (['api', 'auth:api'] as $entry) {
        expect($middleware)->toContain($entry);
    }
});

it('answers only Cortex\'s entries on the history route, newest first', function (): void {
    recordCortexHistory();

    $this->getJson(route('cortex.history.index'))
        ->assertOk()
        ->assertJsonPath('data.*.source', ['cortex', 'cortex'])
        ->assertJsonPath('data.*.action', ['cortex.second-note', 'cortex.first-note'])
        ->assertJsonPath('next_cursor', null);
});

it('finds Keen\'s history tool through CortexServer\'s tool search, answering the same entries', function (): void {
    recordCortexHistory();

    $http = $this->getJson(route('cortex.history.index'))->assertOk()->json();

    expect(cortexToolSearch('history'))->toContain('list-cortex-history-tool');

    $mcp = cortexHistoryStructuredContent(McpTools::call(CortexServer::class, cortexHistoryTool())->assertOk());

    expect($mcp)->toEqual($http)
        ->and(array_column($mcp['data'], 'source'))->toBe(['cortex', 'cortex']);
});

it('offers neither the route nor the tool while cortex.audit.enabled is off', function (): void {
    recordCortexHistory();

    config()->set('cortex.audit.enabled', false);

    $this->getJson(route('cortex.history.index'))->assertNotFound();

    expect(cortexToolSearch('history'))->not->toContain('list-cortex-history-tool')
        ->and(cortexToolSearch(''))->not->toContain('list-cortex-history-tool');
});
