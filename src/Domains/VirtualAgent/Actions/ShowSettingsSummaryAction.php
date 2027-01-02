<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\SettingsSummaryShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\SettingsSummaryShowingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\SettingsSummaryShownActionEvent;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

final class ShowSettingsSummaryAction extends Action
{
    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly AgentRegistry $agents,
        private readonly McpServerRegistry $servers,
    ) {}

    /**
     * Summarize Cortex's settings: the providers configured in
     * `cortex.providers`, how many tools, concrete agents and MCP servers
     * are registered, whether the cache is enabled, and whether the caller
     * may list virtual agents across owners (`all_owners`, D-019).
     *
     * @return array{providers: list<array{name: string, models: list<string>}>, tool_count: int, agent_count: int, server_count: int, cache_enabled: bool, can_list_all_owners: bool}
     */
    protected function handle(?Authenticatable $user = null): array
    {
        SettingsSummaryShowingActionEvent::dispatch();

        try {
            $result = [
                'providers' => $this->providers(),
                'tool_count' => count($this->tools->names()),
                'agent_count' => count($this->agents->names()),
                'server_count' => count($this->servers->names()),
                'cache_enabled' => (bool) config('cortex.cache.enabled', true),
                'can_list_all_owners' => $this->canListAllOwners($user),
            ];
        } catch (Throwable $exception) {
            SettingsSummaryShowingFailedActionEvent::dispatch($exception);

            throw $exception;
        }

        SettingsSummaryShownActionEvent::dispatch($result);

        return $result;
    }

    /**
     * The `cortex.providers` config (provider name => model names), or none
     * when it is unset.
     *
     * @return list<array{name: string, models: list<string>}>
     */
    private function providers(): array
    {
        $providers = [];

        foreach ((array) config('cortex.providers', []) as $name => $models) {
            $providers[] = [
                'name' => (string) $name,
                'models' => array_values(array_map(strval(...), (array) $models)),
            ];
        }

        return $providers;
    }

    /**
     * Whether the user may list virtual agents across owners: the same check
     * the list requests make for `all_owners`, the global
     * `cortex.virtual-agents.view` ability (D-015), which every signed-in
     * user passes while Cortex's authorization is off. Guests never may.
     */
    private function canListAllOwners(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        return Authorizer::for(app(PackageRegistry::class)->get('cortex'))->allows($user, 'cortex.virtual-agents.view');
    }
}
