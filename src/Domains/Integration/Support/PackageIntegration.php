<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Integration\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpInstructionOverrides;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolDescriptionOverrides;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;
use Throwable;

/**
 * How Cortex offers one suite package to its agents, read from the package's
 * own `{key}.cortex.*` config keys:
 *
 * - `enabled`: on unless false (env strings such as `"false"` count).
 * - `server`: the name the server is registered under; the key by default.
 * - `tags`: the tags its tools are grouped under; the server name by default.
 * - `tools`: the names of the tools offered; all of them when null or not a
 *   list of strings.
 *
 * Every value is read when asked, so a registry reads them when it is built.
 */
final readonly class PackageIntegration
{
    /**
     * Cortex's own package: its server is built into the registry and its
     * management tools are never offered to agents.
     */
    private const string CORTEX = 'cortex';

    public function __construct(
        private Package $package,
        private PackageIntegrations $integrations,
        private Container $container,
    ) {}

    /**
     * Whether Cortex offers the package: it has an MCP server and its
     * `cortex.enabled` key is not false.
     */
    public function active(): bool
    {
        return $this->package->server !== null && $this->package->flag('cortex.enabled', true);
    }

    /**
     * The name the package's server is registered under.
     */
    public function serverName(): string
    {
        $name = $this->config('server');

        return is_string($name) && $name !== '' ? $name : $this->package->key;
    }

    /**
     * The tags the package's tools are registered under.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = $this->config('tags');

        return self::isListOfStrings($tags) ? $tags : [$this->serverName()];
    }

    /**
     * The tools offered to agents: those the server declares in `TOOLS` and
     * those other packages hook onto it, limited to the `cortex.tools`
     * names. None for an inactive package or for Cortex itself.
     *
     * @return list<class-string<Tool>|Tool>
     */
    public function tools(): array
    {
        if (! $this->active() || $this->package->key === self::CORTEX) {
            return [];
        }

        $only = $this->config('tools');
        $tools = $this->namedTools();

        if (self::isListOfStrings($only)) {
            $tools = array_intersect_key($tools, array_flip($only));
        }

        return array_values($tools);
    }

    /**
     * The published instructions override for the package's server, or
     * null to keep its declared instructions.
     */
    public function instructions(): ?string
    {
        if (! $this->active() || $this->package->server === null) {
            return null;
        }

        $name = $this->container->make(McpServerRegistry::class)->nameFor($this->package->server);

        return $name === null ? null : $this->container->make(McpInstructionOverrides::class)->for($name);
    }

    /**
     * The published description override for one of the package's tools, by
     * its bare name (agents see it as `{key}__{tool}`), or null to keep its
     * declared description. Null too for a tool the package does not own, or
     * one that lost its override's name to another registration: its agent
     * name was taken, or a tool registered directly holds the bare name.
     * Overrides are keyed by bare tool name, so packages offering a tool of
     * the same name share the one published under it.
     */
    public function description(string $tool): ?string
    {
        if (! $this->active() || ! array_key_exists($tool, $this->namedTools())) {
            return null;
        }

        if ($this->package->key !== self::CORTEX && $this->integrations->lost($this->package->key, $tool)) {
            return null;
        }

        return $this->container->make(ToolDescriptionOverrides::class)->for($tool);
    }

    /**
     * Every tool on the package's server by name, the declared ones first
     * and the first of a name winning, as the server itself serves them. A
     * hook or tool that throws is reported and left out.
     *
     * @return array<string, class-string<Tool>|Tool>
     */
    private function namedTools(): array
    {
        $tools = [];

        foreach ([...$this->package->tools(), ...$this->hookTools()] as $tool) {
            try {
                $name = $this->integrations->toolName($tool);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            $tools[$name] ??= $tool;
        }

        return $tools;
    }

    /**
     * @return list<class-string<Tool>|Tool>
     */
    private function hookTools(): array
    {
        try {
            return $this->container->make(McpHooks::class)->toolsFor($this->package);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    private function config(string $key): mixed
    {
        return $this->container->make(Repository::class)->get($this->package->configKey('cortex.'.$key));
    }

    /**
     * @phpstan-assert-if-true list<string> $value
     */
    private static function isListOfStrings(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_string($item)) {
                return false;
            }
        }

        return true;
    }
}
