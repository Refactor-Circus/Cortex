<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Integration\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\ServerContextRebuilder;
use RefactorCircus\Cortex\Domains\Integration\Exceptions\InvalidPackageToolNameException;
use RefactorCircus\Cortex\Domains\Integration\Exceptions\PackageNotFoundException;
use RefactorCircus\Cortex\Domains\Integration\Support\PackageIntegration;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Keystone\Packages\Package;
use Throwable;

/**
 * Every suite package Cortex pulls from Keystone's package registry, in
 * registration order, and what became of their registrations.
 *
 * Each package tool is registered for agents as `{key}__{tool}` (D-014), so
 * packages offering a tool of the same name never collide; the package's own
 * MCP server keeps the bare name, and `{key}.cortex.tools` and published
 * description overrides use it too. A `{key}__{tool}` over 64 characters or
 * with characters other than letters, digits, `_` and `-` throws an
 * InvalidPackageToolNameException when the tool is pulled (D-015).
 *
 * Both registries pull from here when they are read, after their config
 * entries, so a name taken through `cortex.mcp.servers`, `cortex.tools` or a
 * runtime `register()` keeps its registration: the package's is skipped,
 * listed by `skipped()` and logged once. A package's tools are the ones its
 * server really serves, read from the context it builds (`serverTools()`),
 * so tools a package adds in `createContext()`, such as Keen's history tool,
 * count. A server and its tools are read once per registry instance.
 */
final class PackageIntegrations
{
    /**
     * Cortex's own package, whose server the registry has built in.
     */
    private const string CORTEX = 'cortex';

    /**
     * What joins the package key and the tool name in the name agents see:
     * model tool names allow only letters, digits, `_` and `-`.
     */
    private const string SEPARATOR = '__';

    /**
     * The model tool name rules every `{key}__{tool}` must meet: at most 64
     * characters, only letters, digits, `_` and `-`.
     */
    private const string AGENT_NAME_RULE = '/\A[A-Za-z0-9_-]{1,64}\z/';

    /**
     * @var array<string, Package>
     */
    private array $packages = [];

    /**
     * @var array<string, PackageIntegration>
     */
    private array $integrations = [];

    /**
     * @var list<array{kind: 'server'|'tool', name: string, package: string}>
     */
    private array $skipped = [];

    /**
     * Each tool class's `name()`, which only changes on deploy.
     *
     * @var array<class-string<Tool>, string>
     */
    private array $toolNames = [];

    /**
     * The server registry pulled into last, and the packages pulled into it.
     *
     * @var array<string, true>
     */
    private array $serversPulled = [];

    /**
     * The package each server registered in that registry belongs to, by
     * server name.
     *
     * @var array<string, string>
     */
    private array $registeredServers = [];

    private ?McpServerRegistry $servers = null;

    /**
     * The tool registry pulled into last, and the package tools already
     * offered to it (`{key}\0{name}`).
     *
     * @var array<string, true>
     */
    private array $toolsPulled = [];

    /**
     * The package tools registered in that registry, by the name agents see.
     *
     * @var array<string, array{package: string, tool: string}>
     */
    private array $registeredTools = [];

    private ?ToolRegistry $tools = null;

    /**
     * Each package's server tools, read once per tool registry.
     *
     * @var array<string, list<class-string<Tool>|Tool>>
     */
    private array $serverTools = [];

    public function __construct(private readonly Container $container) {}

    /**
     * Pull a package: once per key, however often it is added. Registries
     * already built take it on their next read.
     */
    public function add(Package $package): void
    {
        if (isset($this->packages[$package->key])) {
            return;
        }

        if (! isset($package->features['cortex'])) {
            $package->feature('cortex', config: 'cortex.enabled', default: true, everyone: true);
        }

        $this->packages[$package->key] = $package;
        $this->integrations[$package->key] = new PackageIntegration($package, $this, $this->container);

        if ($this->servers !== null) {
            $this->servers->names();
        }

        if ($this->tools !== null) {
            $this->tools->names();
        }
    }

    /**
     * The integration of a pulled package.
     *
     * @throws PackageNotFoundException
     */
    public function for(Package|string $package): PackageIntegration
    {
        return $this->find($package) ?? throw PackageNotFoundException::forKey($package instanceof Package ? $package->key : $package);
    }

    /**
     * The integration of a pulled package, or null; never throws, for the
     * MCP hooks.
     *
     * @internal
     */
    public function find(Package|string $package): ?PackageIntegration
    {
        return $this->integrations[$package instanceof Package ? $package->key : $package] ?? null;
    }

    /**
     * The active integrations, in registration order.
     *
     * @return list<PackageIntegration>
     */
    public function all(): array
    {
        return array_values(array_filter(
            $this->integrations,
            fn (PackageIntegration $integration): bool => $integration->active(),
        ));
    }

    /**
     * The registrations a package lost to a name already taken, in the
     * current registries.
     *
     * @return list<array{kind: 'server'|'tool', name: string, package: string}>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * Register each active package's server under its server name, unless
     * the name is taken by another class. Called by the registry on every
     * read; each package is pulled once per registry.
     *
     * @internal
     */
    public function registerServers(McpServerRegistry $servers): void
    {
        if ($servers !== $this->servers) {
            $this->servers = $servers;
            $this->serversPulled = [];
            $this->registeredServers = [];
            $this->forgetSkipped('server');
        }

        foreach ($this->packages as $key => $package) {
            if (isset($this->serversPulled[$key])) {
                continue;
            }

            // Not counted as pulled while inactive: it may be turned on later.
            if ($key === self::CORTEX || $package->server === null || ! $this->integrations[$key]->active()) {
                continue;
            }

            $this->serversPulled[$key] = true;

            $name = $this->integrations[$key]->serverName();

            if ($servers->has($name)) {
                if ($servers->get($name) !== $package->server) {
                    $this->skip('server', $name, $key);
                }

                continue;
            }

            $servers->register($name, $package->server);
            $this->registeredServers[$name] = $key;
        }
    }

    /**
     * Register each active package's tools as `{key}__{tool}` under the
     * package's tags, unless the name is taken. Called by the registry on
     * every read, so a package added since is registered too; each tool of
     * a package is offered once per registry.
     *
     * @throws InvalidPackageToolNameException when a `{key}__{tool}` breaks
     *                                         the model tool name rules
     *
     * @internal
     */
    public function registerTools(ToolRegistry $tools): void
    {
        if ($tools !== $this->tools) {
            $this->tools = $tools;
            $this->toolsPulled = [];
            $this->registeredTools = [];
            $this->serverTools = [];
            $this->forgetSkipped('tool');
        }

        foreach ($this->integrations as $key => $integration) {
            $tags = null;

            foreach ($integration->tools() as $tool) {
                $bare = $this->toolName($tool);
                $offered = $key."\0".$bare;

                if (isset($this->toolsPulled[$offered])) {
                    continue;
                }

                $name = self::agentName($key, $bare);

                // Checked before the tool counts as offered, so every read
                // throws until the package renames it (D-015).
                if (preg_match(self::AGENT_NAME_RULE, $name) !== 1) {
                    throw InvalidPackageToolNameException::forTool($key, $bare, $name);
                }

                $this->toolsPulled[$offered] = true;

                if ($tools->has($name)) {
                    $this->skip('tool', $name, $key);

                    continue;
                }

                $tools->register($name, $tool, $tags ??= $integration->tags());
                $this->registeredTools[$name] = ['package' => $key, 'tool' => $bare];
            }
        }
    }

    /**
     * Whether the server was registered for a package that has been turned
     * off since.
     *
     * @internal
     */
    public function hidesServer(McpServerRegistry $servers, string $name): bool
    {
        return $servers === $this->servers
            && isset($this->registeredServers[$name])
            && ! $this->integrations[$this->registeredServers[$name]]->active();
    }

    /**
     * Whether the tool was registered for a package that has been turned off
     * since.
     *
     * @internal
     */
    public function hidesTool(ToolRegistry $tools, string $name): bool
    {
        return $tools === $this->tools
            && isset($this->registeredTools[$name])
            && ! $this->integrations[$this->registeredTools[$name]['package']]->active();
    }

    /**
     * The package and bare tool name a tool registration stands for, or
     * null for a tool registered through `cortex.tools` or `register()`.
     *
     * @return array{package: string, tool: string}|null
     *
     * @internal
     */
    public function registered(string $name): ?array
    {
        $this->pullInto($this->container->make(ToolRegistry::class));

        return $this->registeredTools[$name] ?? null;
    }

    /**
     * The name a published description override for the tool is stored
     * under: a package tool's bare name, whether given bare or as agents see
     * it, or a directly registered tool's own name; null for a name neither
     * a registration nor an active package's tool has.
     *
     * @internal
     */
    public function overrideName(string $tool): ?string
    {
        $registered = $this->registered($tool);

        if ($registered !== null) {
            return $registered['tool'];
        }

        if ($this->container->make(ToolRegistry::class)->has($tool)) {
            return $tool;
        }

        foreach ($this->registeredTools as $entry) {
            if ($entry['tool'] === $tool) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * Whether the package's tool cannot be served the overrides published
     * under its bare name: its namespaced name went to another registration,
     * or a tool registered directly holds the bare name, whose overrides
     * are that tool's.
     *
     * @internal
     */
    public function lost(string $package, string $tool): bool
    {
        $tools = $this->container->make(ToolRegistry::class);
        $this->pullInto($tools);

        foreach ($this->skipped as $skipped) {
            if ($skipped['kind'] === 'tool' && $skipped['name'] === self::agentName($package, $tool) && $skipped['package'] === $package) {
                return true;
            }
        }

        return $tools->has($tool) && ! isset($this->registeredTools[$tool]);
    }

    /**
     * Every tool the package's server serves, as its `createContext()`
     * builds them: the server is made with a FakeTransporter (no I/O, no
     * `boot()`), and the tools the context was built with are read in order,
     * the `ToolSearch` group flattened, class strings and instances kept as
     * given. So a tool the package adds while building its context (Keen's
     * `historyTools()`, behind its own flags) is seen, with those flags read
     * as the server reads them.
     *
     * Read once per tool registry (registrations are process-wide), and not
     * filtered by `shouldRegister()`, which can depend on the request: each
     * call still runs the tool's own authorization. A context that throws is
     * reported, and the declared `TOOLS` are used instead.
     *
     * @return list<class-string<Tool>|Tool>
     *
     * @internal
     */
    public function serverTools(Package $package): array
    {
        return $this->serverTools[$package->key] ??= $this->readServerTools($package);
    }

    /**
     * @return list<class-string<Tool>|Tool>
     */
    private function readServerTools(Package $package): array
    {
        if ($package->server === null) {
            return [];
        }

        try {
            $context = $this->container->make($package->server, ['transport' => new FakeTransporter])->createContext();
            $declared = $this->container->make(ServerContextRebuilder::class)->tools($context);
        } catch (Throwable $exception) {
            report($exception);

            return $package->tools();
        }

        $tools = [];

        foreach ($declared as $key => $entry) {
            foreach ($key === ToolSearch::class && is_array($entry) ? $entry : [$entry] as $tool) {
                if ($tool instanceof Tool || (is_string($tool) && is_a($tool, Tool::class, true))) {
                    $tools[] = $tool;
                }
            }
        }

        return $tools;
    }

    /**
     * A tool's name, each class built once.
     *
     * @param  class-string<Tool>|Tool  $tool
     *
     * @internal
     */
    public function toolName(Tool|string $tool): string
    {
        if ($tool instanceof Tool) {
            return $tool->name();
        }

        return $this->toolNames[$tool] ??= $this->container->make($tool)->name();
    }

    /**
     * The name agents see for a package's tool.
     */
    private static function agentName(string $package, string $tool): string
    {
        return $package.self::SEPARATOR.$tool;
    }

    /**
     * Make sure the registry has pulled the packages in, so the lookups
     * above read its registrations.
     */
    private function pullInto(ToolRegistry $tools): void
    {
        if ($tools !== $this->tools) {
            // Not pulled into this registry yet: a read pulls.
            $tools->names();
        }
    }

    /**
     * @param  'server'|'tool'  $kind
     */
    private function skip(string $kind, string $name, string $package): void
    {
        $entry = ['kind' => $kind, 'name' => $name, 'package' => $package];

        if (in_array($entry, $this->skipped, true)) {
            return;
        }

        $this->skipped[] = $entry;

        Log::warning(sprintf(
            'Cortex did not register the %s [%s] of package [%s]: the name is already registered. Rename it with %s or leave it out with %s.',
            $kind,
            $name,
            $package,
            $kind === 'server' ? "{$package}.cortex.server" : "{$package}.cortex.tools",
            "{$package}.cortex.enabled",
        ), $entry);
    }

    /**
     * @param  'server'|'tool'  $kind
     */
    private function forgetSkipped(string $kind): void
    {
        $this->skipped = array_values(array_filter(
            $this->skipped,
            fn (array $entry): bool => $entry['kind'] !== $kind,
        ));
    }
}
