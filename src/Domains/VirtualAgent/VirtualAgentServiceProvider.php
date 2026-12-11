<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent;

use RefactorCircus\Cortex\Domains\VirtualAgent\Console\OrphanedVirtualAgentsCommand;
use RefactorCircus\Keystone\Support\ServiceProvider;

class VirtualAgentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([OrphanedVirtualAgentsCommand::class]);
        }
    }
}
