<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Integration;

use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Pulls every suite package into Cortex: each package registered with
 * Keystone, now or later, is offered to agents (see PackageIntegrations),
 * and its server and tools are served Cortex's published instructions and
 * descriptions through Keystone's MCP hooks. No package calls Cortex.
 */
class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PackageIntegrations::class);
    }

    public function boot(): void
    {
        $integrations = $this->app->make(PackageIntegrations::class);

        $this->app->make(PackageRegistry::class)->each(function (Package $package) use ($integrations): void {
            $integrations->add($package);
        });

        // The lookups never throw: a package Cortex never pulled keeps its
        // declared instructions and descriptions. A description callback
        // must not ask the tool for its description, which recurses.
        $this->app->make(McpHooks::class)
            ->instructions(fn (Package $package): ?string => $integrations->find($package)?->instructions())
            ->description(fn (Tool $tool, Package $package): ?string => $integrations->find($package)?->description($tool->name()));
    }
}
