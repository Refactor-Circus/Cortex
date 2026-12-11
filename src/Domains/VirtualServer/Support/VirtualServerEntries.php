<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Support;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\Tool\Support\ToolName;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\DuplicateVirtualServerEntryException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keen\Domains\Audit\Mcp\Tools\ListHistoryTool;

/**
 * The entries a virtual server exposes, in its three lists: registered tools
 * (`tools`, by registration name), virtual agents (`virtual_agents`, by slug,
 * stored as the pivot) and concrete agents (`concrete_agents`, by registered
 * name). Each entry is served under its MCP name: a tool's own `name()` (a
 * suite package's tool goes by `{key}__{tool}`), an agent's slug, a concrete
 * agent's registered name.
 *
 * - Only the tools offered to agents may be listed: Cortex's own management
 *   tools (`CortexServer::TOOLS`) and Keen's history tools are refused.
 * - Virtual agent slugs resolve within the server's owner first, then among
 *   unowned agents, so an owned server never reaches another owner's agent
 *   and an unowned server reaches unowned agents only (NEX-11 D-017).
 * - Every MCP name must match `NAME_PATTERN`, and no two entries across the
 *   lists may share one (write-time rule, AC 5).
 * - `missing()` names the stale entries per list (D-016).
 */
final class VirtualServerEntries
{
    /**
     * The names MCP clients accept for a tool.
     */
    public const string NAME_PATTERN = '/\A[a-zA-Z0-9_-]{1,64}\z/';

    /**
     * The three lists, in the order their entries are checked: a name taken
     * by an earlier list makes the later entry the one that collides.
     */
    public const array LISTS = ['tools', 'virtual_agents', 'concrete_agents'];

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly AgentRegistry $agents,
    ) {}

    /**
     * The registered tool names a server may list: every tool offered to
     * agents, without Cortex's management tools and the history tools.
     *
     * @return list<string>
     */
    public function offeredTools(): array
    {
        $offered = [];

        foreach ($this->tools->summaries() as $summary) {
            if (! self::refusedToolClass($summary['class'])) {
                $offered[] = $summary['name'];
            }
        }

        return $offered;
    }

    public function offersTool(string $name): bool
    {
        return in_array($name, $this->offeredTools(), true);
    }

    /**
     * The registered concrete agent names.
     *
     * @return list<string>
     */
    public function concreteAgents(): array
    {
        return $this->agents->names();
    }

    /**
     * The MCP name a registered tool is served under: its own `name()`, as
     * laravel/ai names it.
     */
    public function toolName(string $name): string
    {
        return ToolName::of($this->tools->get($name));
    }

    /**
     * Whether MCP clients accept the name for a tool.
     */
    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * The virtual agents the slugs name for a server of the given owner, in
     * the order given, keyed by slug: the owner's agent first, else the
     * unowned one. Slugs naming no reachable agent are left out. One query.
     *
     * @param  list<string>  $slugs
     * @param  string  $ownerKey  the server's `owner_key`, `''` when unowned
     * @return array<string, VirtualAgentModel>
     */
    public function virtualAgents(array $slugs, string $ownerKey = ''): array
    {
        if ($slugs === []) {
            return [];
        }

        $found = [];

        $agents = VirtualAgentModel::query()
            ->whereIn('owner_key', array_values(array_unique(['', $ownerKey])))
            ->whereIn('slug', $slugs)
            ->get();

        foreach ($agents as $agent) {
            if (! isset($found[$agent->slug]) || $agent->owner_key !== '') {
                $found[$agent->slug] = $agent;
            }
        }

        $ordered = [];

        foreach ($slugs as $slug) {
            if (isset($found[$slug])) {
                $ordered[$slug] = $found[$slug];
            }
        }

        return $ordered;
    }

    /**
     * The ids of the virtual agents the slugs name for a server of the given
     * owner (see `virtualAgents()`), for its pivot.
     *
     * @param  list<string>  $slugs
     * @return list<string>
     */
    public function virtualAgentIds(array $slugs, string $ownerKey = ''): array
    {
        return array_values(array_map(
            fn (VirtualAgentModel $agent): string => (string) $agent->getKey(),
            $this->virtualAgents($slugs, $ownerKey),
        ));
    }

    /**
     * The slugs of the virtual agents a server exposes that still exist.
     *
     * @return list<string>
     */
    public function virtualAgentSlugs(VirtualServerModel $server): array
    {
        return array_values($server->virtualAgents->pluck('slug')->map(fn (mixed $slug): string => (string) $slug)->all());
    }

    /**
     * The stale entries of a server, per list (D-016): tools no longer
     * offered to agents, virtual agents deleted since (named by their id,
     * the only trace their pivot row keeps), and concrete agents no longer
     * registered. Each list is empty when nothing is stale.
     *
     * @return array{tools: list<string>, virtual_agents: list<string>, concrete_agents: list<string>}
     */
    public function missing(VirtualServerModel $server): array
    {
        $offered = array_flip($this->offeredTools());
        $registered = array_flip($this->concreteAgents());

        $linked = DB::table(Tables::name('virtual_server_agents'))
            ->where('virtual_server_id', $server->getKey())
            ->pluck('virtual_agent_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        $existing = $linked === [] ? [] : VirtualAgentModel::query()->whereKey($linked)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        return [
            'tools' => array_values(array_filter($server->tools, fn (string $tool): bool => ! isset($offered[$tool]))),
            'virtual_agents' => array_values(array_diff($linked, $existing)),
            'concrete_agents' => array_values(array_filter($server->concrete_agents, fn (string $agent): bool => ! isset($registered[$agent]))),
        ];
    }

    /**
     * The MCP names of the entries in each list, for the entries that
     * resolve (an unregistered tool has no name). Virtual agents and
     * concrete agents go by their slug and registered name.
     *
     * @param  array<string, list<string>>  $lists  entries by list key
     * @return array<string, list<string>>
     */
    public function names(array $lists): array
    {
        $names = [];

        foreach ($lists as $list => $entries) {
            $names[$list] = $list === 'tools'
                ? array_values(array_map($this->toolName(...), array_filter($entries, $this->tools->has(...))))
                : array_values($entries);
        }

        return $names;
    }

    /**
     * Refuse entries that share an MCP name across the lists, for data the
     * code vouches for (validated input never gets here with one).
     *
     * @param  list<string>  $tools
     * @param  list<string>  $virtualAgents
     * @param  list<string>  $concreteAgents
     */
    public function assertDistinct(array $tools, array $virtualAgents, array $concreteAgents): void
    {
        $seen = [];

        foreach ($this->names(['tools' => $tools, 'virtual_agents' => $virtualAgents, 'concrete_agents' => $concreteAgents]) as $list => $names) {
            foreach (array_unique($names) as $name) {
                if (isset($seen[$name])) {
                    throw DuplicateVirtualServerEntryException::forName($name, $seen[$name], $list);
                }

                $seen[$name] = $list;
            }
        }
    }

    /**
     * Whether a tool class is one a server may not expose: Cortex's own
     * management tools and Keen's history tools.
     */
    private static function refusedToolClass(string $class): bool
    {
        foreach ([...CortexServer::TOOLS, ListHistoryTool::class] as $refused) {
            if (is_a($class, $refused, true)) {
                return true;
            }
        }

        return false;
    }
}
