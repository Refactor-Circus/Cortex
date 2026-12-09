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

        foreach (pulledToolNames(AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeTrue()
                ->and($tools->tagsFor($name))->toBe(['acme']);
        }
    });
});

describe('criterion 5: the package\'s cortex keys', function () {
    it('renames the server, and the tags follow the new name', function () {
        config(['acme.cortex.server' => 'widgets']);

        expect(app(McpServerRegistry::class)->get('widgets'))->toBe(AcmeServer::class)
            ->and(app(McpServerRegistry::class)->has('acme'))->toBeFalse()
            ->and(app(ToolRegistry::class)->tagsFor('echo-acme-tool'))->toBe(['widgets']);
    });

    it('replaces the tags', function () {
        config(['acme.cortex.tags' => ['shop', 'demo']]);

        expect(app(ToolRegistry::class)->tagsFor('echo-acme-tool'))->toBe(['demo', 'shop']);
    });

    it('registers only the listed tools, ignoring unknown names', function () {
        config(['acme.cortex.tools' => ['echo-acme-tool', 'no-such-tool']]);

        $tools = app(ToolRegistry::class);

        expect($tools->has('echo-acme-tool'))->toBeTrue()
            ->and($tools->has('probe-acme-tool'))->toBeFalse()
            ->and($tools->has('gated-acme-tool'))->toBeFalse()
            ->and($tools->has('no-such-tool'))->toBeFalse();
    });

    it('registers every tool when the list is null', function () {
        config(['acme.cortex.tools' => null]);

        $tools = app(ToolRegistry::class);

        foreach (pulledToolNames(AcmeServer::TOOLS) as $name) {
            expect($tools->has($name))->toBeTrue();
        }
    });

    it('registers no tool for an empty list, and still registers the server', function () {
        config(['acme.cortex.tools' => []]);

        expect(array_intersect(app(ToolRegistry::class)->names(), pulledToolNames(AcmeServer::TOOLS)))->toBe([])
            ->and(app(McpServerRegistry::class)->get('acme'))->toBe(AcmeServer::class);
    });

    it('treats a value that is not a list of strings as null', function (mixed $value) {
        config(['acme.cortex.tools' => $value]);

        $tools = app(ToolRegistry::class);

        foreach (pulledToolNames(AcmeServer::TOOLS) as $name) {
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
            ->and(app(ToolRegistry::class)->has('probe-acme-tool'))->toBeTrue();

        config(['acme.cortex.server' => 'widgets', 'acme.cortex.tools' => ['echo-acme-tool']]);

        // The resolved registries keep what they read.
        expect(app(McpServerRegistry::class)->has('acme'))->toBeTrue()
            ->and(app(McpServerRegistry::class)->has('widgets'))->toBeFalse()
            ->and(app(ToolRegistry::class)->has('probe-acme-tool'))->toBeTrue();

        forgetPullRegistries();

        expect(app(McpServerRegistry::class)->has('acme'))->toBeFalse()
            ->and(app(McpServerRegistry::class)->get('widgets'))->toBe(AcmeServer::class)
            ->and(app(ToolRegistry::class)->has('probe-acme-tool'))->toBeFalse()
            ->and(app(ToolRegistry::class)->has('echo-acme-tool'))->toBeTrue();
    });
});

describe('criterion 6: switched off', function () {
    it('registers neither the server nor its tools', function (mixed $enabled) {
        config(['acme.cortex.enabled' => $enabled]);

        expect(app(McpServerRegistry::class)->has('acme'))->toBeFalse();

        foreach (pulledToolNames(AcmeServer::TOOLS) as $name) {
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
            // Acme registered first, so its tool keeps the shared name.
            ->and($tools->has('echo-acme-tool'))->toBeTrue();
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
            ->and(array_count_values($tools->names())['echo-acme-tool'])->toBe(1)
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

    it('keeps a tool registered through cortex.tools', function () {
        Log::spy();
        config(['cortex.tools' => ['echo-acme-tool' => EchoTool::class]]);

        expect(app(ToolRegistry::class)->summaries()[0]['class'] ?? null)->toBe(EchoTool::class)
            ->and(Cortex::packages()->skipped())->toBe([['kind' => 'tool', 'name' => 'echo-acme-tool', 'package' => 'acme']]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, '[echo-acme-tool]')
            && ($context['kind'] ?? null) === 'tool'
            && ($context['package'] ?? null) === 'acme')->once();
    });

    it('keeps a server and a tool registered at runtime', function () {
        app(McpServerRegistry::class)->register('acme', EchoServer::class);
        app(ToolRegistry::class)->register('echo-acme-tool', EchoTool::class);

        $summary = collect(app(ToolRegistry::class)->summaries())->firstWhere('name', 'echo-acme-tool');

        expect(app(McpServerRegistry::class)->get('acme'))->toBe(EchoServer::class)
            ->and($summary['class'] ?? null)->toBe(EchoTool::class)
            ->and(Cortex::packages()->skipped())->toEqualCanonicalizing([
                ['kind' => 'server', 'name' => 'acme', 'package' => 'acme'],
                ['kind' => 'tool', 'name' => 'echo-acme-tool', 'package' => 'acme'],
            ]);
    });

    it('reports each skipped registration once', function () {
        Log::spy();
        config(['cortex.tools' => ['echo-acme-tool' => EchoTool::class]]);

        $tools = app(ToolRegistry::class);
        $tools->names();
        $tools->has('echo-acme-tool');
        $tools->summaries();

        expect(Cortex::packages()->skipped())->toHaveCount(1);

        Log::shouldHaveReceived('warning')->once();
    });

    it('serves a published description only to the registration that won', function () {
        $this->app->register(BetaServiceProvider::class);

        app(CreateToolDescriptionVersionAction::class)->execute('echo-acme-tool', new CreateToolDescriptionVersionData(content: 'Published for Acme.', publish: true));
        app()->forgetScopedInstances();

        $summary = collect(app(ToolRegistry::class)->summaries())->firstWhere('name', 'echo-acme-tool');

        expect($summary['class'] ?? null)->toBe(EchoAcmeTool::class)
            ->and(Cortex::packages()->skipped())->toBe([['kind' => 'tool', 'name' => 'echo-acme-tool', 'package' => 'beta']])
            ->and((string) app(ToolRegistry::class)->get('echo-acme-tool')->description())->toBe('Published for Acme.')
            ->and(app(EchoAcmeTool::class)->description())->toBe('Published for Acme.')
            ->and(app(BetaEchoAcmeTool::class)->description())->toBe('Echoes back the given message for Beta.')
            ->and(app(BetaEchoAcmeTool::class)->toArray()['description'])->toBe('Echoes back the given message for Beta.')
            ->and(Cortex::packages()->for('beta')->description('echo-acme-tool'))->toBeNull()
            ->and(Cortex::packages()->for('acme')->description('echo-acme-tool'))->toBe('Published for Acme.');
    });
});

describe('criterion 9: Cortex\'s own package', function () {
    it('keeps its server built in and offers none of its tools to agents', function () {
        $tools = app(ToolRegistry::class);

        expect(app(McpServerRegistry::class)->get('cortex'))->toBe(CortexServer::class)
            ->and(Cortex::packages()->for('cortex')->tools())->toBe([])
            ->and(Cortex::packages()->skipped())->toBe([]);

        foreach (pulledToolNames(CortexServer::TOOLS) as $name) {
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

        expect($tools->has('hooked-acme-tool'))->toBeTrue()
            ->and($tools->has('hooked-instance-tool'))->toBeTrue()
            ->and($tools->tagsFor('hooked-instance-tool'))->toBe(['acme'])
            ->and((string) $tools->get('hooked-instance-tool')->description())->toBe('A tool hooked onto another package\'s server.');
    });

    it('applies the package\'s tool list to hooked tools', function () {
        config(['acme.cortex.tools' => ['hooked-instance-tool']]);

        app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'acme'
            ? [HookedAcmeTool::class, new HookedAcmeTool('hooked-instance-tool')]
            : []);

        $tools = app(ToolRegistry::class);

        expect($tools->has('hooked-instance-tool'))->toBeTrue()
            ->and($tools->has('hooked-acme-tool'))->toBeFalse()
            ->and($tools->has('echo-acme-tool'))->toBeFalse();
    });

    it('registers a tool hooked on after both registries were resolved', function () {
        $tools = app(ToolRegistry::class);
        app(McpServerRegistry::class)->names();

        expect($tools->has('hooked-acme-tool'))->toBeFalse();

        app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'acme' ? [HookedAcmeTool::class] : []);

        expect($tools->has('hooked-acme-tool'))->toBeTrue()
            ->and($tools->tagsFor('hooked-acme-tool'))->toBe(['acme']);
    });

    it('offers Keen\'s history tool for the package when Keen serves it', function () {
        config(['keen.history.mcp' => true]);

        expect(app(ToolRegistry::class)->has('list-acme-history-tool'))->toBeTrue()
            ->and(app(ToolRegistry::class)->has('list-cortex-history-tool'))->toBeFalse();
    });
});
