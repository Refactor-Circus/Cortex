<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Virtual MCP servers: database-defined servers, optionally owned, exposing
 * registered tools, virtual agents and concrete agents to MCP clients.
 */
class VirtualServerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }
}
