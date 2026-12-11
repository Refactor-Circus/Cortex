<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Services;

use Closure;
use Generator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\VirtualServerNotPublishedException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Cortex\Support\AgentAsMcpTool;
use RefactorCircus\Cortex\Support\AiToolAsMcpTool;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Support\WarningLimiter;
use Throwable;

/**
 * Builds what a virtual server serves, per request: its instructions and its
 * tools.
 *
 * - Instructions are the published version's content, read through
 *   `PublicationCache` under the server's id; publishing, updating and
 *   deleting the server forget it. With nothing published the server fails
 *   with `VirtualServerNotPublishedException` (D-010), and that state is
 *   never cached.
 * - Tools come from the server's three lists, in order: registered tools
 *   (`ToolRegistry`, served through `AiToolAsMcpTool`), then virtual agents
 *   (run by `RunVirtualAgentAction`, so `AgentFactory` builds each per call)
 *   and concrete agents (`AgentRegistry`), each agent through
 *   `AgentAsMcpTool`.
 * - A name taken by an earlier entry is served once, by that entry: a tool
 *   beats an agent of the same MCP name (D-014). Stale entries (a tool no
 *   longer offered to agents, a deleted virtual agent, a concrete agent no
 *   longer registered, one that fails to build or whose name MCP clients
 *   refuse) are skipped (D-016). Each is warned about through
 *   `WarningLimiter`, from the server definition alone, whoever asks.
 * - Every agent asks `run` (`runOwned` for an owned virtual agent) of the
 *   caller when called (D-103). Built for `tools/list`, the agents the
 *   caller may not run are left out, one check per agent (D-109); built for
 *   any other request they stay, so a direct call is refused
 *   `Unauthorized.` rather than not found.
 */
final class VirtualServerFactory
{
    /**
     * The warning logged when two entries share an MCP name.
     */
    public const string NAME_COLLISION_WARNING = 'virtual-mcp-name-collision';

    /**
     * The warning logged when an entry is skipped as stale.
     */
    public const string STALE_ENTRY_WARNING = 'virtual-mcp-stale-entry';

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly AgentRegistry $agents,
        private readonly VirtualServerEntries $entries,
        private readonly PublicationCache $cache,
        private readonly WarningLimiter $warnings,
    ) {}

    /**
     * The published version's content.
     *
     * @throws VirtualServerNotPublishedException
     */
    public function instructions(VirtualServerModel $server): string
    {
        $published = $this->cache->remember(
            $this->cache->virtualServerKey((string) $server->getKey()),
            fn (): ?string => $server->publishedVersion?->content,
        );

        if (! is_string($published)) {
            throw VirtualServerNotPublishedException::forServer($server);
        }

        return $published;
    }

    /**
     * The tools to serve the caller (null for a guest).
     *
     * @param  bool  $listing  whether the tools answer `tools/list`, which leaves out the agents the caller may not run
     * @return list<Tool>
     */
    public function tools(VirtualServerModel $server, ?Authenticatable $user, bool $listing = false): array
    {
        $serverId = (string) $server->getKey();
        $taken = [];
        $served = [];

        foreach ($this->candidates($server, $user) as [$list, $entry, $tool, $authorize]) {
            $name = $tool->name();

            if (! VirtualServerEntries::isValidName($name)) {
                $this->warnStale($serverId, $list, $entry, 'invalid-name', ['name' => $name]);

                continue;
            }

            if (isset($taken[$name])) {
                $this->warnings->warn($serverId, 'collision:'.$list.':'.$entry, self::NAME_COLLISION_WARNING, [
                    'server' => $serverId,
                    'list' => $list,
                    'entry' => $entry,
                    'name' => $name,
                    'served' => $taken[$name],
                ]);

                continue;
            }

            $taken[$name] = $list;

            if ($listing && $authorize !== null && ! $authorize()) {
                continue;
            }

            $served[] = $tool;
        }

        return $served;
    }

    /**
     * Every entry that resolves to a tool, in list order, with the run check
     * of an agent; stale entries are warned about and left out.
     *
     * @return Generator<int, array{0: string, 1: string, 2: Tool, 3: (Closure(): bool)|null}>
     */
    private function candidates(VirtualServerModel $server, ?Authenticatable $user): Generator
    {
        yield from $this->registeredTools($server);
        yield from $this->virtualAgents($server, $user);
        yield from $this->concreteAgents($server, $user);
    }

    /**
     * @return Generator<int, array{0: string, 1: string, 2: Tool, 3: null}>
     */
    private function registeredTools(VirtualServerModel $server): Generator
    {
        $serverId = (string) $server->getKey();
        $offered = array_flip($this->entries->offeredTools());

        foreach ($server->tools as $entry) {
            if (! isset($offered[$entry])) {
                $this->warnStale($serverId, 'tools', $entry, $this->tools->has($entry) ? 'not-offered' : 'not-registered');

                continue;
            }

            try {
                $tool = new AiToolAsMcpTool($this->tools->get($entry));
                $tool->name();
            } catch (Throwable $exception) {
                $this->warnStale($serverId, 'tools', $entry, 'failed', ['message' => $exception->getMessage()]);

                continue;
            }

            yield ['tools', $entry, $tool, null];
        }
    }

    /**
     * The linked virtual agents by slug. A link whose agent is gone is named
     * by the agent's id, the only trace the pivot row keeps; a link to
     * another owner's agent, written around the write-time rule, is never
     * served (NEX-11 D-017).
     *
     * @return Generator<int, array{0: string, 1: string, 2: Tool, 3: Closure(): bool}>
     */
    private function virtualAgents(VirtualServerModel $server, ?Authenticatable $user): Generator
    {
        $serverId = (string) $server->getKey();

        $linked = DB::table(Tables::name('virtual_server_agents'))
            ->where('virtual_server_id', $serverId)
            ->orderBy('virtual_agent_id')
            ->pluck('virtual_agent_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        if ($linked === []) {
            return;
        }

        $agents = VirtualAgentModel::query()->whereKey($linked)->orderBy('slug')->get();
        $existing = $agents->modelKeys();

        foreach ($linked as $id) {
            if (! in_array($id, $existing, true)) {
                $this->warnStale($serverId, 'virtual_agents', $id, 'deleted');
            }
        }

        foreach ($agents as $agent) {
            if ($agent->owner_key !== '' && $agent->owner_key !== $server->owner_key) {
                $this->warnStale($serverId, 'virtual_agents', (string) $agent->getKey(), 'foreign-owner');

                continue;
            }

            $authorize = fn (): bool => Gate::forUser($user)->allows($agent->owner_type === null ? 'run' : 'runOwned', $agent);

            yield ['virtual_agents', $agent->slug, AgentAsMcpTool::virtual($agent, $authorize), $authorize];
        }
    }

    /**
     * The listed concrete agents still registered. `run` is asked of the
     * agent's override, or an unsaved one when it has none, as the run
     * request does; the overrides load in one query.
     *
     * @return Generator<int, array{0: string, 1: string, 2: Tool, 3: Closure(): bool}>
     */
    private function concreteAgents(VirtualServerModel $server, ?Authenticatable $user): Generator
    {
        $serverId = (string) $server->getKey();
        $names = $server->concrete_agents;

        if ($names === []) {
            return;
        }

        $overrides = ConcreteAgentOverrideModel::query()->whereIn('agent', $names)->get()->keyBy('agent');

        foreach ($names as $name) {
            if (! $this->agents->has($name)) {
                $this->warnStale($serverId, 'concrete_agents', $name, 'not-registered');

                continue;
            }

            $override = $overrides->get($name) ?? new ConcreteAgentOverrideModel(['agent' => $name]);
            $authorize = fn (): bool => Gate::forUser($user)->allows('run', $override);

            try {
                $tool = AgentAsMcpTool::concrete($name, $authorize);
            } catch (Throwable $exception) {
                $this->warnStale($serverId, 'concrete_agents', $name, 'failed', ['message' => $exception->getMessage()]);

                continue;
            }

            yield ['concrete_agents', $name, $tool, $authorize];
        }
    }

    /**
     * @param  array<string, string>  $context
     */
    private function warnStale(string $serverId, string $list, string $entry, string $reason, array $context = []): void
    {
        $this->warnings->warn($serverId, 'stale:'.$list.':'.$entry, self::STALE_ENTRY_WARNING, [
            'server' => $serverId,
            'list' => $list,
            'entry' => $entry,
            'reason' => $reason,
            ...$context,
        ]);
    }
}
