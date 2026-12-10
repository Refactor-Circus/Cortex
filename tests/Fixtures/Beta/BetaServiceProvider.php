<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Beta;

use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\BetaServer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A second suite package whose server exposes a tool named like one of
 * Acme's and one named like Alpha's, so Cortex has to keep them apart.
 */
final class BetaServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('beta', __NAMESPACE__)
            ->label('Beta')
            ->server(BetaServer::class);
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
