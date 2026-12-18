<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Tools\Request as AiRequest;
use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Integration\Support\PackageIntegration;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\AcmeServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\EchoAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\BetaServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\BetaServer;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\Tools\EchoAcmeTool as BetaEchoAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\ChronicleServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\ChronicleServer;
use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\Tools\ContextTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Workbench\Database\Factories\UserFactory;

/**
 * The `name()` of each tool class a server declares in its `TOOLS`.
 *
 * @param  list<class-string<McpTool>>  $classes
 * @return list<string>
 */
function pulledToolNames(array $classes): array
{
    return array_map(fn (string $class): string => app($class)->name(), $classes);
}

/**
 * The names agents see for a package's tools: each one prefixed with the
 * package key (D-014).
 *
 * @param  list<class-string<McpTool>>  $classes
 * @return list<string>
 */
function agentToolNames(string $package, array $classes): array
{
    return array_map(fn (string $name): string => $package.'__'.$name, pulledToolNames($classes));
}

/**
 * Rebuild both registries, as a new process would, so they read the
 * packages' config again.
 */
function forgetPullRegistries(): void
{
    app()->forgetInstance(ToolRegistry::class);
    app()->forgetInstance(McpServerRegistry::class);
}

beforeEach(function () {
    $this->app->register(AcmeServiceProvider::class);
});

afterEach(function () {
    ChronicleServer::$contextTools = [];
    ChronicleServer::$throws = false;
});

/**
 * Register Chronicle, whose server adds Keen's history tool in
 * `createContext()`, with its history flag set to the value.
 */
function registerChronicle(mixed $historyMcp = true): void
{
    config(['chronicle.keen.history.mcp' => $historyMcp]);

    app()->register(ChronicleServiceProvider::class);
}

describe('criterion 4: pulled by default', function () {
    it('registers the server under the package key', function () {
        expect(app(McpServerRegistry::class)->get('acme'))->toBe(AcmeServer::class);
    });

    it('registers every declared tool for agents, tagged with the server name', function () {
        $tools = app(ToolRegistry::class);

        foreach (agentToolNames('acme', AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeTrue()
                ->and($tools->tagsFor($name))->toBe(['acme']);
        }

        foreach (pulledToolNames(AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeFalse();
        }
    });
});

describe('criterion 5: the package\'s cortex keys', function () {
    it('renames the server, and the tags follow the new name', function () {
        config(['acme.cortex.server' => 'widgets']);

        expect(app(McpServerRegistry::class)->get('widgets'))->toBe(AcmeServer::class)
            ->and(app(McpServerRegistry::class)->has('acme'))->toBeFalse()
            ->and(app(ToolRegistry::class)->tagsFor('acme__echo-acme-tool'))->toBe(['widgets']);
    });

    it('replaces the tags', function () {
        config(['acme.cortex.tags' => ['shop', 'demo']]);

        expect(app(ToolRegistry::class)->tagsFor('acme__echo-acme-tool'))->toBe(['demo', 'shop']);
    });

    it('registers only the listed tools, by their bare names, ignoring unknown names', function () {
        config(['acme.cortex.tools' => ['echo-acme-tool', 'no-such-tool']]);

        $tools = app(ToolRegistry::class);

        expect($tools->has('acme__echo-acme-tool'))->toBeTrue()
            ->and($tools->has('acme__probe-acme-tool'))->toBeFalse()
            ->and($tools->has('acme__gated-acme-tool'))->toBeFalse()
            ->and($tools->has('acme__no-such-tool'))->toBeFalse()
            ->and($tools->has('no-such-tool'))->toBeFalse();
    });

    it('registers every tool when the list is null', function () {
        config(['acme.cortex.tools' => null]);

        $tools = app(ToolRegistry::class);

        foreach (agentToolNames('acme', AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeTrue();
        }
    });

    it('registers no tool for an empty list, and still registers the server', function () {
        config(['acme.cortex.tools' => []]);

        expect(array_intersect(app(ToolRegistry::class)->names(), agentToolNames('acme', AcmeServer::TOOLS)))->toBe([])
            ->and(app(McpServerRegistry::class)->get('acme'))->toBe(AcmeServer::class);
    });

    it('treats a value that is not a list of strings as null', function (mixed $value) {
        config(['acme.cortex.tools' => $value]);

        $tools = app(ToolRegistry::class);

        foreach (agentToolNames('acme', AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeTrue();
        }
    })->with([
        'a string' => ['echo-acme-tool'],
        'a keyed array' => [['only' => 'echo-acme-tool']],
        'a list holding a non-string' => [['echo-acme-tool', 3]],
        'a boolean' => [true],
    ]);

    it('reads the config when the registries are first resolved', function () {
        expect(app(McpServerRegistry::class)->has('acme'))->toBeTrue()
            ->and(app(ToolRegistry::class)->has('acme__probe-acme-tool'))->toBeTrue();

        config(['acme.cortex.server' => 'widgets', 'acme.cortex.tools' => ['echo-acme-tool']]);

        // The resolved registries keep what they read.
        expect(app(McpServerRegistry::class)->has('acme'))->toBeTrue()
            ->and(app(McpServerRegistry::class)->has('widgets'))->toBeFalse()
            ->and(app(ToolRegistry::class)->has('acme__probe-acme-tool'))->toBeTrue();

        forgetPullRegistries();

        expect(app(McpServerRegistry::class)->has('acme'))->toBeFalse()
            ->and(app(McpServerRegistry::class)->get('widgets'))->toBe(AcmeServer::class)
            ->and(app(ToolRegistry::class)->has('acme__probe-acme-tool'))->toBeFalse()
            // The prefix is the package key, not the renamed server.
            ->and(app(ToolRegistry::class)->has('acme__echo-acme-tool'))->toBeTrue();
    });
});

describe('criterion 6: switched off', function () {
    it('registers neither the server nor its tools', function (mixed $enabled) {
        config(['acme.cortex.enabled' => $enabled]);

        expect(app(McpServerRegistry::class)->has('acme'))->toBeFalse();

        foreach (agentToolNames('acme', AcmeServer::TOOLS) as $name) {
            expect(app(ToolRegistry::class)->has($name))->toBeFalse();
        }

        expect(Cortex::packages()->for('acme')->active())->toBeFalse()
            ->and(array_map(fn (PackageIntegration $integration): string => $integration->serverName(), Cortex::packages()->all()))->not->toContain('acme');
    })->with([
        'false' => [false],
        'the env string "false"' => ['false'],
    ]);

    it('ignores a package with no server', function () {
        $before = app(ToolRegistry::class)->names();
        $servers = app(McpServerRegistry::class)->names();

        app(PackageRegistry::class)->register(Package::make('serverless', 'Serverless'));

        expect(app(ToolRegistry::class)->names())->toBe($before)
            ->and(app(McpServerRegistry::class)->names())->toBe($servers)
            ->and(Cortex::packages()->for('serverless')->active())->toBeFalse()
            ->and(Cortex::packages()->skipped())->toBe([]);
    });
});

describe('criterion 7: packages registered later', function () {
    it('registers a package added after Cortex booted and after both registries were resolved', function () {
        $servers = app(McpServerRegistry::class);
        $tools = app(ToolRegistry::class);

        expect($servers->has('beta'))->toBeFalse();

        $this->app->register(BetaServiceProvider::class);

        expect($servers->get('beta'))->toBe(BetaServer::class)
            ->and(Cortex::packages()->for('beta')->active())->toBeTrue()
            ->and($tools->has('acme__echo-acme-tool'))->toBeTrue()
            ->and($tools->has('beta__echo-acme-tool'))->toBeTrue()
            ->and($tools->has('beta__list-things-tool'))->toBeTrue();
    });

    it('adds a package once however often it is added', function () {
        $integrations = app(PackageIntegrations::class);
        $acme = app(PackageRegistry::class)->get('acme');

        $integrations->add($acme);
        $integrations->add($acme);

        $servers = app(McpServerRegistry::class);
        $tools = app(ToolRegistry::class);

        $integrations->add($acme);

        expect(array_count_values($servers->names())['acme'])->toBe(1)
            ->and(array_count_values($tools->names())['acme__echo-acme-tool'])->toBe(1)
            ->and(array_filter($integrations->all(), fn (PackageIntegration $integration): bool => $integration->serverName() === 'acme'))->toHaveCount(1)
            ->and($integrations->skipped())->toBe([]);
    });
});

describe('criterion 8: names already taken', function () {
    it('keeps a server registered through cortex.mcp.servers', function () {
        Log::spy();
        config(['cortex.mcp.servers' => ['acme' => EchoServer::class]]);

        expect(app(McpServerRegistry::class)->get('acme'))->toBe(EchoServer::class)
            ->and(Cortex::packages()->skipped())->toBe([['kind' => 'server', 'name' => 'acme', 'package' => 'acme']]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, '[acme]')
            && ($context['kind'] ?? null) === 'server'
            && ($context['package'] ?? null) === 'acme')->once();
    });

    it('keeps a tool registered through cortex.tools under the package tool\'s name', function () {
        Log::spy();
        config(['cortex.tools' => ['acme__echo-acme-tool' => EchoTool::class]]);

        expect(app(ToolRegistry::class)->summaries()[0]['class'] ?? null)->toBe(EchoTool::class)
            ->and(Cortex::packages()->skipped())->toBe([['kind' => 'tool', 'name' => 'acme__echo-acme-tool', 'package' => 'acme']]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, '[acme__echo-acme-tool]')
            && ($context['kind'] ?? null) === 'tool'
            && ($context['package'] ?? null) === 'acme')->once();
    });

    it('keeps a server and a tool registered at runtime', function () {
        app(McpServerRegistry::class)->register('acme', EchoServer::class);
        app(ToolRegistry::class)->register('acme__echo-acme-tool', EchoTool::class);

        $summary = collect(app(ToolRegistry::class)->summaries())->firstWhere('name', 'acme__echo-acme-tool');

        expect(app(McpServerRegistry::class)->get('acme'))->toBe(EchoServer::class)
            ->and($summary['class'] ?? null)->toBe(EchoTool::class)
            ->and(Cortex::packages()->skipped())->toEqualCanonicalizing([
                ['kind' => 'server', 'name' => 'acme', 'package' => 'acme'],
                ['kind' => 'tool', 'name' => 'acme__echo-acme-tool', 'package' => 'acme'],
            ]);
    });

    it('reports each skipped registration once', function () {
        Log::spy();
        config(['cortex.tools' => ['acme__echo-acme-tool' => EchoTool::class]]);

        $tools = app(ToolRegistry::class);
        $tools->names();
        $tools->has('acme__echo-acme-tool');
        $tools->summaries();

        expect(Cortex::packages()->skipped())->toHaveCount(1);

        Log::shouldHaveReceived('warning')->once();
    });

    it('serves no description to a package tool that lost its name', function () {
        config(['cortex.tools' => ['acme__echo-acme-tool' => EchoTool::class]]);

        app(CreateToolDescriptionVersionAction::class)->execute('echo-acme-tool', new CreateToolDescriptionVersionData(content: 'Published for echo.', publish: true));
        app()->forgetScopedInstances();

        expect(Cortex::packages()->for('acme')->description('echo-acme-tool'))->toBeNull()
            ->and(app(EchoAcmeTool::class)->description())->toBe('Echoes back the given message for Acme.');
    });

    it('registers two packages\' tools sharing a name side by side (D-014)', function () {
        $this->app->register(BetaServiceProvider::class);

        app(CreateToolDescriptionVersionAction::class)->execute('echo-acme-tool', new CreateToolDescriptionVersionData(content: 'Published for echo-acme-tool.', publish: true));
        app()->forgetScopedInstances();

        $classes = array_column(app(ToolRegistry::class)->summaries(), 'class', 'name');

        // Overrides stay keyed by the bare tool name, so each package's tool
        // of that name is served the one published under it.
        expect($classes['acme__echo-acme-tool'] ?? null)->toBe(EchoAcmeTool::class)
            ->and($classes['beta__echo-acme-tool'] ?? null)->toBe(BetaEchoAcmeTool::class)
            ->and(Cortex::packages()->skipped())->toBe([])
            ->and((string) app(ToolRegistry::class)->get('acme__echo-acme-tool')->description())->toBe('Published for echo-acme-tool.')
            ->and((string) app(ToolRegistry::class)->get('beta__echo-acme-tool')->description())->toBe('Published for echo-acme-tool.')
            ->and(Cortex::packages()->for('acme')->description('echo-acme-tool'))->toBe('Published for echo-acme-tool.')
            ->and(Cortex::packages()->for('beta')->description('echo-acme-tool'))->toBe('Published for echo-acme-tool.');
    });
});

describe('criterion 9: Cortex\'s own package', function () {
    it('keeps its server built in and offers none of its tools to agents', function () {
        $tools = app(ToolRegistry::class);

        expect(app(McpServerRegistry::class)->get('cortex'))->toBe(CortexServer::class)
            ->and(Cortex::packages()->for('cortex')->tools())->toBe([])
            ->and(Cortex::packages()->skipped())->toBe([]);

        foreach ([...pulledToolNames(CortexServer::TOOLS), ...agentToolNames('cortex', CortexServer::TOOLS)] as $name) {
            expect($tools->has($name))->toBeFalse();
        }
    });
});

describe('criterion 10: the tools the server builds its context with', function () {
    it('registers the class-string and instance tools the server adds in createContext(), beside the declared ones', function () {
        ChronicleServer::$contextTools = [new ContextTool('context-instance-tool')];
        registerChronicle(false);

        $tools = app(ToolRegistry::class);

        expect(Cortex::packages()->serverTools(app(PackageRegistry::class)->get('chronicle')))->toHaveCount(2)
            ->and($tools->has('chronicle__context-tool'))->toBeTrue()
            ->and($tools->has('chronicle__context-instance-tool'))->toBeTrue()
            ->and($tools->tagsFor('chronicle__context-instance-tool'))->toBe(['chronicle'])
            ->and((string) $tools->get('chronicle__context-instance-tool')->description())->toBe('A tool a server adds while it builds its context.')
            ->and((string) $tools->get('chronicle__context-instance-tool')->handle(new AiRequest([])))->toBe('context: context-instance-tool');
    });

    it('keeps the first tool of a name, as the server lists them', function () {
        ChronicleServer::$contextTools = [new ContextTool('context-tool')];
        registerChronicle(false);

        expect(Cortex::packages()->for('chronicle')->tools())->toBe([ContextTool::class]);
    });

    it('applies the package\'s tool list to the tools added in createContext()', function () {
        ChronicleServer::$contextTools = [new ContextTool('context-instance-tool')];
        config(['chronicle.cortex.tools' => ['context-instance-tool']]);
        registerChronicle(false);

        $tools = app(ToolRegistry::class);

        expect($tools->has('chronicle__context-instance-tool'))->toBeTrue()
            ->and($tools->has('chronicle__context-tool'))->toBeFalse();
    });

    it('reads the context once per tool registry', function () {
        registerChronicle(false);

        expect(app(ToolRegistry::class)->has('chronicle__context-instance-tool'))->toBeFalse();

        ChronicleServer::$contextTools = [new ContextTool('context-instance-tool')];

        expect(app(ToolRegistry::class)->has('chronicle__context-instance-tool'))->toBeFalse();

        forgetPullRegistries();

        expect(app(ToolRegistry::class)->has('chronicle__context-instance-tool'))->toBeTrue();
    });

    it('reports a context that throws and offers the declared tools instead', function () {
        Exceptions::fake();
        ChronicleServer::$throws = true;
        registerChronicle();

        $tools = app(ToolRegistry::class);

        expect($tools->has('chronicle__context-tool'))->toBeTrue()
            ->and($tools->has('chronicle__list-chronicle-history-tool'))->toBeFalse()
            ->and($tools->has('acme__echo-acme-tool'))->toBeTrue();

        Exceptions::assertReported(RuntimeException::class);
    });
});

describe('criterion 10: Keen\'s history tool, added in createContext()', function () {
    it('offers the history tool of a package that declares Keen::historyTools() while its flag is on', function () {
        registerChronicle();

        $tools = app(ToolRegistry::class);

        expect($tools->has('chronicle__list-chronicle-history-tool'))->toBeTrue()
            ->and($tools->tagsFor('chronicle__list-chronicle-history-tool'))->toBe(['chronicle'])
            ->and($tools->has('chronicle__context-tool'))->toBeTrue();
    });

    it('offers none while the flag is off or anything but true', function (mixed $flag) {
        registerChronicle($flag);

        expect(app(ToolRegistry::class)->has('chronicle__list-chronicle-history-tool'))->toBeFalse()
            ->and(app(ToolRegistry::class)->has('chronicle__context-tool'))->toBeTrue();
    })->with([
        'false' => [false],
        'the string true' => ['true'],
        'one' => [1],
        'null' => [null],
    ]);

    it('offers none while the package does not audit', function () {
        config(['chronicle.audit.enabled' => false]);
        registerChronicle();

        expect(app(ToolRegistry::class)->has('chronicle__list-chronicle-history-tool'))->toBeFalse();
    });

    it('offers none while Keen switches history off for every package', function () {
        config(['keen.history.enabled' => false]);
        registerChronicle();

        expect(app(ToolRegistry::class)->has('chronicle__list-chronicle-history-tool'))->toBeFalse();
    });

    it('offers none for a package whose server does not declare it, whatever its flag', function () {
        config(['acme.keen.history.mcp' => true]);

        expect(app(ToolRegistry::class)->has('acme__list-acme-history-tool'))->toBeFalse();
    });

    it('never offers Cortex\'s own history tool', function () {
        registerChronicle();

        $tools = app(ToolRegistry::class);

        expect(config('cortex.keen.history.mcp'))->toBeTrue()
            ->and($tools->has('list-cortex-history-tool'))->toBeFalse()
            ->and($tools->has('cortex__list-cortex-history-tool'))->toBeFalse();
    });

    it('keeps the tool\'s authorization when an agent calls it', function () {
        registerChronicle();

        Keen::record('chronicle.note')->source('chronicle')->with(['n' => 1])->save();
        Keen::record('app.note')->with(['n' => 2])->save();

        $tool = app(ToolRegistry::class)->get('chronicle__list-chronicle-history-tool');

        expect((string) $tool->handle(new AiRequest([])))->toContain('Unauthorized');

        $this->be(UserFactory::new()->create());

        $answer = (string) $tool->handle(new AiRequest([]));

        expect($answer)->toContain('chronicle.note')
            ->and($answer)->not->toContain('app.note');
    });
});
