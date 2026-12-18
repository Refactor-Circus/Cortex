<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Testing\TestResponse as McpTestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\DeleteVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;
use RefactorCircus\Keen\Domains\Audit\Services\AuditRecorder;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\McpTools;
use Workbench\Database\Factories\UserFactory;

/*
 * Cortex serves its history through Keen 4 (criteria 19-21): it registers
 * `cortex.history.index` in its own route group with `Keen::historyRoutes()`
 * and adds `list-cortex-history-tool` to CortexServer's tool search group in
 * `createContext()` with `Keen::historyTools()`, behind
 * `cortex.keen.history.{routes,mcp}`, and decides who may read it.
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
 * Keen's history tool for Cortex, as `Keen::historyTools()` builds it.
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
 * The history filter naming one model.
 *
 * @return array{subject_type: string, subject_id: string}
 */
function historyOf(Model $model): array
{
    return ['subject_type' => $model->getMorphClass(), 'subject_id' => (string) $model->getKey()];
}

/**
 * The subject id of each history entry, in order.
 *
 * @param  list<array{subject: array{id: string}|null}>  $entries
 * @return list<string|null>
 */
function historySubjectIds(array $entries): array
{
    return array_map(fn (array $entry): ?string => $entry['subject']['id'] ?? null, $entries);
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
        ->and(CortexServer::TOOLS)->toHaveCount(42)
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

it('serves cortex.history.index at /cortex/history behind Cortex\'s route middleware', function (): void {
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

/*
 * AC 20 (D-018): one owned agent's history needs `view` on that agent (the
 * owner-aware `viewOwned`); the whole history keeps `cortex.audit.view`, and
 * so does the history of an agent that is gone or whose owner is gone. The
 * history of one agent is keyed on the agent itself (Keen's subject), so two
 * owners' agents sharing a slug never share it.
 */
describe('AC 20: owned agents\' history', function (): void {
    beforeEach(function (): void {
        $this->permissions = FakePermissions::install();

        $this->first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $this->second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);

        DbAgent::fake(['Hello.', 'Hello.', 'Hello.']);

        $this->firstAgent = VirtualAgentModel::factory()->published()->ownedBy($this->first)->create(['slug' => 'reviewer']);
        $this->secondAgent = VirtualAgentModel::factory()->published()->ownedBy($this->second)->create(['slug' => 'reviewer']);
        $this->unowned = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);

        foreach ([$this->firstAgent, $this->secondAgent, $this->unowned] as $agent) {
            app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));
        }

        // A member of the first owner, a signed-in stranger, and an auditor.
        $this->member = UserFactory::new()->create();
        $this->stranger = UserFactory::new()->create();
        $this->admin = UserFactory::new()->create();

        $this->permissions->grant($this->member, 'cortex.virtual-agents.view', $this->first);
        $this->permissions->grant($this->admin, 'cortex.audit.view');
    });

    afterEach(function (): void {
        // The owner migration's down() refuses a slug two owners share.
        DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->delete();
    });

    it('lets an owner\'s member read that owner\'s agent\'s history, and only that agent\'s entries', function (): void {
        $this->actingAs($this->member);

        $entries = $this->getJson(route('cortex.history.index', historyOf($this->firstAgent)))->assertOk()->json('data');

        expect($entries)->not->toBeEmpty()
            ->and(array_values(array_unique(historySubjectIds($entries))))->toBe([(string) $this->firstAgent->getKey()])
            ->and(array_values(array_unique(array_map(fn (array $entry): mixed => $entry['context']['owner_id'] ?? null, $entries))))->toBe([(string) $this->first->getKey()]);

        McpTools::call(CortexServer::class, cortexHistoryTool(), historyOf($this->firstAgent))->assertOk();
    });

    it('refuses a member the other owner\'s agent with the same slug, over HTTP and MCP', function (): void {
        $this->actingAs($this->member);

        $this->getJson(route('cortex.history.index', historyOf($this->secondAgent)))->assertForbidden();

        McpTools::call(CortexServer::class, cortexHistoryTool(), historyOf($this->secondAgent))->assertHasErrors();
    });

    it('refuses a stranger an owned agent\'s history', function (): void {
        $this->actingAs($this->stranger);

        $this->getJson(route('cortex.history.index', historyOf($this->firstAgent)))->assertForbidden();

        McpTools::call(CortexServer::class, cortexHistoryTool(), historyOf($this->firstAgent))->assertHasErrors();
    });

    it('lets an auditor read every agent\'s history and the whole history', function (): void {
        $this->actingAs($this->admin);

        foreach ([$this->firstAgent, $this->secondAgent, $this->unowned] as $agent) {
            $this->getJson(route('cortex.history.index', historyOf($agent)))->assertOk();
        }

        $this->getJson(route('cortex.history.index'))->assertOk();
    });

    it('lets a holder of the global view ability read an owned agent\'s history (D-015)', function (): void {
        $this->permissions->grant($this->stranger, 'cortex.virtual-agents.view');
        $this->actingAs($this->stranger);

        $this->getJson(route('cortex.history.index', historyOf($this->secondAgent)))->assertOk();
        $this->getJson(route('cortex.history.index'))->assertForbidden();
    });

    it('keeps the whole history on cortex.audit.view, even for an owner\'s member', function (): void {
        $this->actingAs($this->member);

        $this->getJson(route('cortex.history.index'))->assertForbidden();
    });

    it('reads a deleted agent\'s history only with cortex.audit.view', function (): void {
        $about = historyOf($this->firstAgent);

        app(DeleteVirtualAgentAction::class)->execute($this->firstAgent);

        $this->actingAs($this->member);
        $this->getJson(route('cortex.history.index', $about))->assertForbidden();

        $this->actingAs($this->admin);
        expect($this->getJson(route('cortex.history.index', $about))->assertOk()->json('data'))->not->toBeEmpty();
    });

    it('reads a deleted unowned agent\'s history only with cortex.audit.view', function (): void {
        $about = historyOf($this->unowned);
        $this->permissions->grant($this->member, 'cortex.virtual-agents.view');

        app(DeleteVirtualAgentAction::class)->execute($this->unowned);

        $this->actingAs($this->member);
        $this->getJson(route('cortex.history.index', $about))->assertForbidden();

        $this->actingAs($this->admin);
        $this->getJson(route('cortex.history.index', $about))->assertOk();
    });

    it('reads an orphaned agent\'s history only with cortex.audit.view', function (): void {
        $this->first->delete();

        $this->actingAs($this->member);
        $this->getJson(route('cortex.history.index', historyOf($this->firstAgent)))->assertForbidden();

        $this->actingAs($this->admin);
        $this->getJson(route('cortex.history.index', historyOf($this->firstAgent)))->assertOk();
    });

    it('never shows an entry without owner keys about another agent with the slug in an owner\'s agent history', function (): void {
        // An entry as 3.0 wrote it: no owner keys, about an unowned agent
        // that has since gone and had the slug the owner's agent now has.
        $gone = ['subject_type' => (new VirtualAgentModel)->getMorphClass(), 'subject_id' => (string) Str::ulid()];

        app(AuditRecorder::class)->write(
            source: 'cortex',
            action: 'virtual_agent.ran',
            context: ['provider' => 'openai'],
            subjectType: $gone['subject_type'],
            subjectId: $gone['subject_id'],
            subjectLabel: 'reviewer',
        );

        $this->actingAs($this->member);

        $entries = $this->getJson(route('cortex.history.index', historyOf($this->firstAgent)))->assertOk()->json('data');

        expect(historySubjectIds($entries))->not->toContain($gone['subject_id']);

        $this->getJson(route('cortex.history.index', $gone))->assertForbidden();

        $this->actingAs($this->admin);
        expect(historySubjectIds($this->getJson(route('cortex.history.index', $gone))->assertOk()->json('data')))->toBe([$gone['subject_id']]);
    });
});

/*
 * AC 16 (NEX-11 D-018, D-025): one virtual server's history follows the
 * server's own view rule (`view` unowned, `viewOwned` owned); the whole
 * history, and the history of a server that is gone or whose owner is gone,
 * keeps `cortex.audit.view`.
 */
describe('AC 16: virtual servers\' history', function (): void {
    beforeEach(function (): void {
        $this->permissions = FakePermissions::install();

        $this->first = OwnerModel::query()->create(['name' => 'First', 'slug' => 'first']);
        $this->second = OwnerModel::query()->create(['name' => 'Second', 'slug' => 'second']);

        $this->firstServer = VirtualServerModel::factory()->ownedBy($this->first)->create(['slug' => 'support']);
        $this->secondServer = VirtualServerModel::factory()->ownedBy($this->second)->create(['slug' => 'support']);
        $this->unownedServer = VirtualServerModel::factory()->create(['slug' => 'helpdesk']);

        foreach ([$this->firstServer, $this->secondServer, $this->unownedServer] as $server) {
            app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(description: 'Changed.'));
        }

        $this->member = UserFactory::new()->create();
        $this->stranger = UserFactory::new()->create();
        $this->admin = UserFactory::new()->create();

        $this->permissions->grant($this->member, 'cortex.virtual-servers.view', $this->first);
        $this->permissions->grant($this->admin, 'cortex.audit.view');
    });

    it('lets an owner\'s member read that owner\'s server\'s history, and only that server\'s entries', function (): void {
        $this->actingAs($this->member);

        $entries = $this->getJson(route('cortex.history.index', historyOf($this->firstServer)))->assertOk()->json('data');

        expect($entries)->not->toBeEmpty()
            ->and(array_values(array_unique(historySubjectIds($entries))))->toBe([(string) $this->firstServer->getKey()]);

        McpTools::call(CortexServer::class, cortexHistoryTool(), historyOf($this->firstServer))->assertOk();
    });

    it('refuses a member the other owner\'s server with the same slug, over HTTP and MCP', function (): void {
        $this->actingAs($this->member);

        $this->getJson(route('cortex.history.index', historyOf($this->secondServer)))->assertForbidden();

        McpTools::call(CortexServer::class, cortexHistoryTool(), historyOf($this->secondServer))->assertHasErrors();
    });

    it('refuses a stranger an owned server\'s and an unowned server\'s history', function (): void {
        $this->actingAs($this->stranger);

        $this->getJson(route('cortex.history.index', historyOf($this->firstServer)))->assertForbidden();
        $this->getJson(route('cortex.history.index', historyOf($this->unownedServer)))->assertForbidden();
    });

    it('lets a holder of the global view ability read any server\'s history, but not the whole history', function (): void {
        $this->permissions->grant($this->stranger, 'cortex.virtual-servers.view');
        $this->actingAs($this->stranger);

        $this->getJson(route('cortex.history.index', historyOf($this->secondServer)))->assertOk();
        $this->getJson(route('cortex.history.index', historyOf($this->unownedServer)))->assertOk();
        $this->getJson(route('cortex.history.index'))->assertForbidden();
    });

    it('lets an auditor read every server\'s history and the whole history', function (): void {
        $this->actingAs($this->admin);

        foreach ([$this->firstServer, $this->secondServer, $this->unownedServer] as $server) {
            $this->getJson(route('cortex.history.index', historyOf($server)))->assertOk();
        }

        $this->getJson(route('cortex.history.index'))->assertOk();
    });

    it('keeps the whole history on cortex.audit.view, even for an owner\'s member', function (): void {
        $this->actingAs($this->member);

        $this->getJson(route('cortex.history.index'))->assertForbidden();
    });

    it('reads a deleted server\'s history only with cortex.audit.view', function (): void {
        $about = historyOf($this->firstServer);

        app(DeleteVirtualServerAction::class)->execute($this->firstServer);

        $this->actingAs($this->member);
        $this->getJson(route('cortex.history.index', $about))->assertForbidden();

        $this->actingAs($this->admin);
        expect($this->getJson(route('cortex.history.index', $about))->assertOk()->json('data'))->not->toBeEmpty();
    });

    it('reads an orphaned server\'s history only with cortex.audit.view', function (): void {
        $this->first->delete();

        $this->actingAs($this->member);
        $this->getJson(route('cortex.history.index', historyOf($this->firstServer)))->assertForbidden();

        $this->actingAs($this->admin);
        $this->getJson(route('cortex.history.index', historyOf($this->firstServer)))->assertOk();
    });

    it('follows the server\'s rule for one of its versions', function (): void {
        $version = app(CreateVirtualServerVersionAction::class)->execute($this->firstServer, new CreateVirtualServerVersionData(content: 'Be brief.'));
        $other = app(CreateVirtualServerVersionAction::class)->execute($this->secondServer, new CreateVirtualServerVersionData(content: 'Be brief.'));

        $this->actingAs($this->member);

        $this->getJson(route('cortex.history.index', historyOf($version)))->assertOk();
        $this->getJson(route('cortex.history.index', historyOf($other)))->assertForbidden();
    });
});

it('offers neither the route nor the tool while cortex.audit.enabled is off', function (): void {
    recordCortexHistory();

    config()->set('cortex.audit.enabled', false);

    $this->getJson(route('cortex.history.index'))->assertNotFound();

    expect(cortexToolSearch('history'))->not->toContain('list-cortex-history-tool')
        ->and(cortexToolSearch(''))->not->toContain('list-cortex-history-tool');
});

it('serves the history route and tool by default', function (): void {
    expect(config('cortex.keen.history'))->toBe(['routes' => true, 'mcp' => true])
        ->and(Route::has('cortex.history.index'))->toBeTrue()
        ->and(cortexToolSearch('history'))->toContain('list-cortex-history-tool');
});

it('offers no history tool while cortex.keen.history.mcp is anything but true', function (mixed $flag): void {
    config()->set('cortex.keen.history.mcp', $flag);

    expect(cortexToolSearch('history'))->not->toContain('list-cortex-history-tool')
        ->and(cortexToolSearch(''))->not->toContain('list-cortex-history-tool');
})->with([
    'false' => [false],
    'the string true' => ['true'],
]);

it('adds the history tool once however often the context is built', function (): void {
    $server = new CortexServer(new FakeTransporter);

    $server->createContext();
    $server->createContext();

    /** @var array<class-string<ToolSearch>, list<class-string<Tool>|Tool>> $tools */
    $tools = (new ReflectionProperty($server, 'tools'))->getValue($server);
    $names = array_map(fn (string|Tool $tool): string => is_string($tool) ? app($tool)->name() : $tool->name(), $tools[ToolSearch::class]);

    expect(array_count_values($names)['list-cortex-history-tool'] ?? 0)->toBe(1)
        ->and($names)->toHaveCount(count(CortexServer::TOOLS) + 1);
});

it('registers no history route while cortex.keen.history.routes is off', function (): void {
    putenv('CORTEX_KEEN_HISTORY_ROUTES=false');
    $_ENV['CORTEX_KEEN_HISTORY_ROUTES'] = $_SERVER['CORTEX_KEEN_HISTORY_ROUTES'] = 'false';

    try {
        $this->refreshApplication();
    } finally {
        putenv('CORTEX_KEEN_HISTORY_ROUTES');
        unset($_ENV['CORTEX_KEEN_HISTORY_ROUTES'], $_SERVER['CORTEX_KEEN_HISTORY_ROUTES']);
    }

    expect(config('cortex.keen.history.routes'))->toBeFalse()
        ->and(Route::has('cortex.history.index'))->toBeFalse()
        ->and(Route::has('cortex.virtual-agents.index'))->toBeTrue();
});
