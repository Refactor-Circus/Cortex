<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Acme;

use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A suite package as it ships on Keystone v3: it registers its package with
 * an MCP server and makes no Cortex call of its own, so Cortex pulls it.
 */
final class AcmeServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('acme', __NAMESPACE__)
            ->label('Acme')
            ->server(AcmeServer::class)
            ->feature('cortex', config: 'cortex.enabled', default: true, everyone: true);
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
