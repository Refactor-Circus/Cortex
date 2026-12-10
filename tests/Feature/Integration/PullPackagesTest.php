<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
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
use RefactorCircus\Cortex\Tests\Fixtures\EchoServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\Hooked\HookedAcmeTool;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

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
    // Keen adds a history tool to every package's server; these tests
    // count Acme's own tools, so leave it out.
    config(['keen.history.mcp' => false]);

    $this->app->register(AcmeServiceProvider::class);
});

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

describe('criterion 10: tools hooked onto the server', function () {
    it('registers class-string and instance tools another package hooks on', function () {
        app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'acme'
            ? [HookedAcmeTool::class, new HookedAcmeTool('hooked-instance-tool')]
            : []);

        $tools = app(ToolRegistry::class);

        expect($tools->has('acme__hooked-acme-tool'))->toBeTrue()
            ->and($tools->has('acme__hooked-instance-tool'))->toBeTrue()
            ->and($tools->tagsFor('acme__hooked-instance-tool'))->toBe(['acme'])
            ->and((string) $tools->get('acme__hooked-instance-tool')->description())->toBe('A tool hooked onto another package\'s server.');
    });

    it('applies the package\'s tool list to hooked tools', function () {
        config(['acme.cortex.tools' => ['hooked-instance-tool']]);

        app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'acme'
            ? [HookedAcmeTool::class, new HookedAcmeTool('hooked-instance-tool')]
            : []);

        $tools = app(ToolRegistry::class);

        expect($tools->has('acme__hooked-instance-tool'))->toBeTrue()
            ->and($tools->has('acme__hooked-acme-tool'))->toBeFalse()
            ->and($tools->has('acme__echo-acme-tool'))->toBeFalse();
    });

    it('registers a tool hooked on after both registries were resolved', function () {
        $tools = app(ToolRegistry::class);
        app(McpServerRegistry::class)->names();

        expect($tools->has('acme__hooked-acme-tool'))->toBeFalse();

        app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'acme' ? [HookedAcmeTool::class] : []);

        expect($tools->has('acme__hooked-acme-tool'))->toBeTrue()
            ->and($tools->tagsFor('acme__hooked-acme-tool'))->toBe(['acme']);
    });

    it('offers Keen\'s history tool for the package when Keen serves it', function () {
        config(['keen.history.mcp' => true]);

        expect(app(ToolRegistry::class)->has('acme__list-acme-history-tool'))->toBeTrue()
            ->and(app(ToolRegistry::class)->has('list-cortex-history-tool'))->toBeFalse()
            ->and(app(ToolRegistry::class)->has('cortex__list-cortex-history-tool'))->toBeFalse();
    });
});
