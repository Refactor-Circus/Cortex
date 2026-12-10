<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Alpha;

use RefactorCircus\Cortex\Tests\Fixtures\Alpha\Mcp\AlphaServer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A suite package whose server offers `list-things-tool`, as Beta's does, so
 * Cortex has to keep the two apart (D-014).
 */
final class AlphaServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('alpha', __NAMESPACE__)
            ->label('Alpha')
            ->server(AlphaServer::class);
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
