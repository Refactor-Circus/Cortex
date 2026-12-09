<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use RefactorCircus\Cortex\Domains\Tool\Services\AgentToolCalls;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolDescriptionOverrides;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

class ToolServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ToolRegistry::class);

        $this->app->scoped(ToolDescriptionOverrides::class);

        // Its frames follow the scoped Surface; its resolved names follow
        // the ToolRegistry instance.
        $this->app->singleton(AgentToolCalls::class);
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');

        $this->listenToAgentToolCalls();
    }

    /**
     * Run agents' calls to registered tools on the `cortex` surface and
     * record them.
     */
    private function listenToAgentToolCalls(): void
    {
        $events = $this->app->make(Dispatcher::class);

        $events->listen(InvokingTool::class, [AgentToolCalls::class, 'invoking']);
        $events->listen(ToolInvoked::class, [AgentToolCalls::class, 'invoked']);
        $events->listen(ToolFailed::class, [AgentToolCalls::class, 'failed']);
    }
}
