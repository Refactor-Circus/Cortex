<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Chronicle;

use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\ChronicleServer;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A suite package that opts in to Keen 4's history on its MCP server: its
 * server spreads `Keen::historyTools('chronicle')` in `createContext()`, and
 * its history rule lets every signed-in user read it. Tests set
 * `chronicle.keen.history.mcp` themselves.
 */
final class ChronicleServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('chronicle', __NAMESPACE__)
            ->label('Chronicle')
            ->server(ChronicleServer::class);
    }

    public function register(): void
    {
        $this->registerPackage();
    }

    public function boot(): void
    {
        Keen::authorizeHistory('chronicle', static fn (): bool => true);
    }
}
