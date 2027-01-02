<?php

declare(strict_types=1);

use Laravel\Pennant\Feature;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\AcmeServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('cortex.api', 'cortex.mcp', 'cortex.history.api', 'cortex.history.mcp', 'cortex.virtual-servers', 'keen.cortex');
});

it('offers a suite package while its flag is on, and again once it is back on', function (): void {
    $this->app->register(AcmeServiceProvider::class);

    $servers = app(McpServerRegistry::class);
    $tools = app(ToolRegistry::class);
    $server = $servers->nameFor(AcmeServer::class);
    $offered = $tools->names();

    expect($server)->not->toBeNull()->and($servers->names())->toContain($server);

    Feature::for(null)->deactivate('acme.cortex');

    expect($servers->nameFor(AcmeServer::class))->toBeNull()
        ->and($servers->has((string) $server))->toBeFalse()
        ->and($servers->names())->not->toContain($server)
        ->and(count($tools->names()))->toBeLessThan(count($offered));

    Feature::for(null)->activate('acme.cortex');

    expect($servers->names())->toContain($server)->and($tools->names())->toBe($offered);
});

it('offers a suite package that is turned on after the registries were read', function (): void {
    config()->set('acme.cortex.enabled', false);
    $this->app->register(AcmeServiceProvider::class);

    $servers = app(McpServerRegistry::class);
    expect($servers->nameFor(AcmeServer::class))->toBeNull();

    Feature::for(null)->activate('acme.cortex');

    expect($servers->nameFor(AcmeServer::class))->not->toBeNull();
});
