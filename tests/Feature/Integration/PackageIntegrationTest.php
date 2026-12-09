<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Cortex\Cortex as CortexManager;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\CreateMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\CreateMcpInstructionVersionData;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Integration\Support\PackageIntegration;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\AcmeServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\EchoAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\BetaServiceProvider;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * The names of an integration's tools, classes and instances alike.
 *
 * @param  list<class-string<McpTool>|McpTool>  $tools
 * @return list<string>
 */
function integrationToolNames(array $tools): array
{
    return array_map(fn (McpTool|string $tool): string => (is_string($tool) ? app($tool) : $tool)->name(), $tools);
}

/**
 * Publish instructions for a server and a description for a tool, and start
 * a fresh request so the overrides are read again.
 */
function publishIntegrationOverrides(string $server, string $tool): void
{
    app(CreateMcpInstructionVersionAction::class)->execute($server, new CreateMcpInstructionVersionData(content: "Instructions for {$server}.", publish: true));
    app(CreateToolDescriptionVersionAction::class)->execute($tool, new CreateToolDescriptionVersionData(content: "Description of {$tool}.", publish: true));

    app()->forgetScopedInstances();
}

beforeEach(function () {
    // Keen's history tool joins every package's tools; the rows below list
    // Acme's own.
    config(['keen.history.mcp' => false]);

    $this->app->register(AcmeServiceProvider::class);
});

it('is a final readonly class', function () {
    $class = new ReflectionClass(PackageIntegration::class);

    expect($class->isFinal())->toBeTrue()
        ->and($class->isReadOnly())->toBeTrue();
});

it('is reached through Cortex::packages() as the singleton', function () {
    expect(Cortex::packages())->toBe(app(PackageIntegrations::class))
        ->and(app(CortexManager::class)->packages())->toBe(app(PackageIntegrations::class))
        ->and(app(PackageIntegrations::class))->toBe(app(PackageIntegrations::class));
});

it('finds a package by key or by its Package', function () {
    $acme = app(PackageRegistry::class)->get('acme');

    expect(Cortex::packages()->for($acme)->serverName())->toBe('acme')
        ->and(Cortex::packages()->for('acme')->serverName())->toBe('acme');
});

it('throws a CortexException for a package it does not know', function (Package|string $package) {
    Cortex::packages()->for($package);
})->with([
    'an unknown key' => ['nope'],
    'a package never registered' => [fn (): Package => Package::make('ghost', 'Ghost')->server(AcmeServer::class)],
])->throws(CortexException::class);

it('names the unknown key in the exception', function () {
    expect(fn () => Cortex::packages()->for('nope'))->toThrow(CortexException::class, '[nope]');
});

it('lists the active packages in registration order', function () {
    app(PackageRegistry::class)->register(Package::make('serverless', 'Serverless'));
    $this->app->register(BetaServiceProvider::class);

    config(['keen.cortex.enabled' => false]);

    expect(array_map(fn (PackageIntegration $integration): string => $integration->serverName(), Cortex::packages()->all()))
        ->toBe(['cortex', 'acme', 'beta']);
});

describe('the state table', function () {
    it('answers for a package with no server', function () {
        app(PackageRegistry::class)->register(Package::make('serverless', 'Serverless'));
        publishIntegrationOverrides('serverless', 'echo-acme-tool');

        $integration = Cortex::packages()->for('serverless');

        expect($integration->active())->toBeFalse()
            ->and($integration->serverName())->toBe('serverless')
            ->and($integration->tags())->toBe(['serverless'])
            ->and($integration->tools())->toBe([])
            ->and($integration->instructions())->toBeNull()
            ->and($integration->description('echo-acme-tool'))->toBeNull();
    });

    it('answers for a package switched off', function (mixed $enabled) {
        config(['acme.cortex.enabled' => $enabled]);
        publishIntegrationOverrides('acme', 'echo-acme-tool');

        $integration = Cortex::packages()->for('acme');

        expect($integration->active())->toBeFalse()
            ->and($integration->serverName())->toBe('acme')
            ->and($integration->tags())->toBe(['acme'])
            ->and($integration->tools())->toBe([])
            ->and($integration->instructions())->toBeNull()
            ->and($integration->description('echo-acme-tool'))->toBeNull();
    })->with([
        'false' => [false],
        'the env string "false"' => ['false'],
    ]);

    it('answers with the defaults', function () {
        $integration = Cortex::packages()->for('acme');

        expect($integration->active())->toBeTrue()
            ->and($integration->serverName())->toBe('acme')
            ->and($integration->tags())->toBe(['acme'])
            ->and($integration->tools())->toBe(AcmeServer::TOOLS)
            ->and($integration->instructions())->toBeNull()
            ->and($integration->description('echo-acme-tool'))->toBeNull();

        publishIntegrationOverrides('acme', 'echo-acme-tool');

        expect($integration->instructions())->toBe('Instructions for acme.')
            ->and($integration->description('echo-acme-tool'))->toBe('Description of echo-acme-tool.');
    });

    it('answers with a renamed server', function () {
        config(['acme.cortex.server' => 'x']);
        publishIntegrationOverrides('x', 'echo-acme-tool');

        $integration = Cortex::packages()->for('acme');

        expect($integration->active())->toBeTrue()
            ->and($integration->serverName())->toBe('x')
            ->and($integration->tags())->toBe(['x'])
            ->and($integration->tools())->toBe(AcmeServer::TOOLS)
            ->and($integration->instructions())->toBe('Instructions for x.')
            ->and($integration->description('echo-acme-tool'))->toBe('Description of echo-acme-tool.');
    });

    it('answers with replaced tags', function () {
        config(['acme.cortex.tags' => ['t']]);
        publishIntegrationOverrides('acme', 'echo-acme-tool');

        $integration = Cortex::packages()->for('acme');

        expect($integration->active())->toBeTrue()
            ->and($integration->serverName())->toBe('acme')
            ->and($integration->tags())->toBe(['t'])
            ->and($integration->tools())->toBe(AcmeServer::TOOLS)
            ->and($integration->instructions())->toBe('Instructions for acme.')
            ->and($integration->description('echo-acme-tool'))->toBe('Description of echo-acme-tool.');
    });

    it('answers with a tool list', function () {
        config(['acme.cortex.tools' => ['echo-acme-tool']]);
        publishIntegrationOverrides('acme', 'echo-acme-tool');

        $integration = Cortex::packages()->for('acme');

        expect($integration->active())->toBeTrue()
            ->and($integration->serverName())->toBe('acme')
            ->and($integration->tags())->toBe(['acme'])
            ->and($integration->tools())->toBe([EchoAcmeTool::class])
            ->and($integration->instructions())->toBe('Instructions for acme.')
            ->and($integration->description('echo-acme-tool'))->toBe('Description of echo-acme-tool.');
    });

    it('answers for Cortex\'s own package', function () {
        $integration = Cortex::packages()->for('cortex');

        expect($integration->active())->toBeTrue()
            ->and($integration->serverName())->toBe('cortex')
            ->and($integration->tags())->toBe(['cortex'])
            ->and($integration->tools())->toBe([])
            ->and($integration->instructions())->toBeNull()
            ->and($integration->description('create-virtual-agent-tool'))->toBeNull();

        publishIntegrationOverrides('cortex', 'create-virtual-agent-tool');

        expect($integration->instructions())->toBe('Instructions for cortex.')
            ->and($integration->description('create-virtual-agent-tool'))->toBe('Description of create-virtual-agent-tool.');
    });

    it('falls back to the defaults for config values of the wrong type', function () {
        config(['acme.cortex.server' => ['x'], 'acme.cortex.tags' => 'x']);

        $integration = Cortex::packages()->for('acme');

        expect($integration->serverName())->toBe('acme')
            ->and($integration->tags())->toBe(['acme']);
    });
});

it('lists tools by name, classes and instances alike', function () {
    expect(integrationToolNames(Cortex::packages()->for('acme')->tools()))
        ->toBe(['probe-acme-tool', 'echo-acme-tool', 'gated-acme-tool']);
});

it('describes only the tools the package owns', function () {
    publishIntegrationOverrides('acme', 'create-virtual-agent-tool');

    expect(Cortex::packages()->for('acme')->description('create-virtual-agent-tool'))->toBeNull()
        ->and(Cortex::packages()->for('cortex')->description('create-virtual-agent-tool'))->toBe('Description of create-virtual-agent-tool.');
});

it('answers null for an owned tool with no published description', function () {
    expect(Cortex::packages()->for('acme')->description('probe-acme-tool'))->toBeNull()
        ->and(Cortex::packages()->for('cortex')->description('list-tools-tool'))->toBeNull();
});
