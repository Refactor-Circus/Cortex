<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\CreateMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\CreateMcpInstructionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\AcmeServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\EchoAcmeTool;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;

/**
 * Publish (or only draft) instructions for a server through the action, as
 * an operator does.
 */
function overrideInstructions(string $server, string $content, bool $publish = true): void
{
    app(CreateMcpInstructionVersionAction::class)->execute($server, new CreateMcpInstructionVersionData(content: $content, publish: $publish));

    // The overrides are memoized per request; the next request reads them anew.
    app()->forgetScopedInstances();
}

/**
 * Publish (or only draft) a tool description through the action.
 */
function overrideDescription(string $tool, string $content, bool $publish = true): void
{
    app(CreateToolDescriptionVersionAction::class)->execute($tool, new CreateToolDescriptionVersionData(content: $content, publish: $publish));

    app()->forgetScopedInstances();
}

beforeEach(function () {
    $this->app->register(AcmeServiceProvider::class);
});

describe('criterion 11: instructions', function () {
    it('serves the published instructions of a pulled package\'s server', function () {
        overrideInstructions('acme', 'Published Acme instructions.');

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Published Acme instructions.');
    });

    it('keeps the declared instructions while a version is only drafted', function () {
        overrideInstructions('acme', 'Drafted Acme instructions.', publish: false);

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Declared Acme instructions.');
    });

    it('serves Cortex\'s own published instructions, and its declared ones while drafted', function () {
        overrideInstructions('cortex', 'Drafted Cortex instructions.', publish: false);

        expect((new CortexServer(new FakeTransporter))->createContext()->instructions)->toContain('Manage Cortex virtual agents');

        overrideInstructions('cortex', 'Published Cortex instructions.');

        expect((new CortexServer(new FakeTransporter))->createContext()->instructions)->toBe('Published Cortex instructions.');
    });

    it('serves the instructions under the renamed server name', function () {
        config(['acme.cortex.server' => 'widgets']);

        overrideInstructions('acme', 'Never served.');
        overrideInstructions('widgets', 'Published widget instructions.');

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Published widget instructions.');
    });

    it('serves the declared instructions when the package is switched off', function () {
        config(['acme.cortex.enabled' => false]);

        overrideInstructions('acme', 'Never served.');

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Declared Acme instructions.');
    });

    it('answers null from both hooks for a package Cortex never added', function () {
        overrideInstructions('ghost', 'Never served.');
        overrideDescription('echo-acme-tool', 'Never served either.');

        $ghost = Package::make('ghost', 'Ghost')->server(AcmeServer::class);
        $hooks = app(McpHooks::class);

        expect($hooks->instructionsFor($ghost))->toBeNull()
            ->and($hooks->descriptionFor(app(EchoAcmeTool::class), $ghost))->toBeNull();
    });
});

describe('criterion 12: descriptions', function () {
    it('serves a published description on MCP and to agents', function () {
        overrideDescription('echo-acme-tool', 'Published echo description.');

        $tool = app(EchoAcmeTool::class);

        expect($tool->description())->toBe('Published echo description.')
            ->and($tool->toArray()['description'])->toBe('Published echo description.')
            ->and((string) app(ToolRegistry::class)->get('acme__echo-acme-tool')->description())->toBe('Published echo description.');
    });

    it('overrides Cortex\'s own tools the same way', function () {
        overrideDescription('create-virtual-agent-tool', 'Published create description.');

        expect(app(CreateVirtualAgentTool::class)->toArray()['description'])->toBe('Published create description.');
    });

    it('keeps the declared description while a version is only drafted', function () {
        overrideDescription('echo-acme-tool', 'Drafted echo description.', publish: false);

        expect(app(EchoAcmeTool::class)->description())->toBe('Echoes back the given message for Acme.');
    });

    it('serves the declared description when the package is switched off', function () {
        config(['acme.cortex.enabled' => 'false']);

        overrideDescription('echo-acme-tool', 'Never served.');

        expect(app(EchoAcmeTool::class)->description())->toBe('Echoes back the given message for Acme.')
            ->and(app(EchoAcmeTool::class)->toArray()['description'])->toBe('Echoes back the given message for Acme.');
    });

    it('resolves a description with an override without asking the tool for it again', function () {
        overrideDescription('echo-acme-tool', 'Published once.');

        $asked = 0;
        app(McpHooks::class)->description(function () use (&$asked): ?string {
            $asked++;

            return null;
        });

        expect(app(EchoAcmeTool::class)->description())->toBe('Published once.')
            // Cortex's callback answered first, so the later one was never asked.
            ->and($asked)->toBe(0);
    });
});
