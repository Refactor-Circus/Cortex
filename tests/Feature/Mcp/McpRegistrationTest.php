<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use RefactorCircus\Cortex\CortexServiceProvider;

it('registers the web transport by default, and not the local one outside APP_ENV=local', function () {
    expect(Mcp::getWebServer('mcp/cortex'))->not->toBeNull()
        ->and(Mcp::getLocalServer('cortex'))->toBeNull();
});

it('registers the local transport when enabled', function () {
    config()->set('cortex.mcp.local.enabled', true);

    (new CortexServiceProvider(app()))->boot();

    expect(Mcp::getLocalServer('cortex'))->not->toBeNull();
});
