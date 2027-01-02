<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\ToolNameResolver;
use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Tool\Exceptions\InvalidToolClassException;
use RefactorCircus\Cortex\Domains\Tool\Exceptions\ToolNotFoundException;
use RefactorCircus\Cortex\Domains\Tool\Support\DescribedTool;
use RefactorCircus\Cortex\Domains\Tool\Support\RenamedTool;

/**
 * The tools Cortex's agents may use, by registration name: those in the
 * `cortex.tools` config, those registered at runtime, and every suite
 * package's MCP tools as `{key}__{tool}`, pulled through PackageIntegrations
 * after the config entries on each read (so a configured or runtime name
 * wins).
 */
final class ToolRegistry
{
    /**
     * Each tool as registered: a class, or an instance kept as given.
     *
     * @var array<string, class-string<Tool>|class-string<McpTool>|Tool|McpTool>
     */
    private array $tools = [];

    /**
     * Tags given explicitly at registration, keyed by tool name.
     *
     * @var array<string, list<string>>
     */
    private array $tags = [];

    private bool $configLoaded = false;

    /**
     * Whether the suite packages' tools are being pulled in, so the reads
     * the pull makes do not start another.
     */
    private bool $pulling = false;

    /**
     * Each tool's resolved tags, keyed by tool name; cleared on register()
     * and whenever `cortex.tool_tags.namespaces` changes.
     *
     * @var array<string, list<string>>
     */
    private array $resolvedTags = [];

    /**
     * The namespace patterns the resolved tags were built from.
     *
     * @var list<string>|null
     */
    private ?array $tagPatterns = null;

    public function __construct(private readonly Container $container) {}

    /**
     * Register a tool class, built on each `get()`, or an instance, kept as
     * given.
     *
     * @param  string|Tool|McpTool  $tool  A tool class or instance.
     * @param  list<string>  $tags  Tags to group the tool under, on top of any
     *                              derived from its namespace.
     */
    public function register(string $name, string|Tool|McpTool $tool, array $tags = []): void
    {
        if (is_string($tool) && ! is_a($tool, Tool::class, true) && ! is_a($tool, McpTool::class, true)) {
            throw InvalidToolClassException::forClass($tool, Tool::class.' or extend '.McpTool::class);
        }

        $this->loadConfigTools();

        /** @var class-string<Tool>|class-string<McpTool>|Tool|McpTool $tool */
        $this->tools[$name] = $tool;
        $this->tags[$name] = $this->normalizeTags($tags);
        $this->resolvedTags = [];
    }

    public function has(string $name): bool
    {
        $this->load();

        return array_key_exists($name, $this->tools) && ! $this->hidden($name);
    }

    /**
     * The tool for an agent: an AI tool as registered (an instance as
     * given), an MCP tool wrapped in McpServerTool, and either one carrying
     * its published description override. A suite package's tool is named
     * as registered (`{key}__{tool}`) and served the override published
     * under its bare name.
     */
    public function get(string $name): Tool
    {
        if (! $this->has($name)) {
            throw ToolNotFoundException::forName($name);
        }

        $entry = $this->tools[$name];
        $tool = is_string($entry) ? $this->container->make($entry) : $entry;

        if (! $tool instanceof Tool) {
            $tool = new McpServerTool($tool);
        }

        $integrations = $this->container->make(PackageIntegrations::class);
        $pulled = $integrations->registered($name);

        if ($pulled === null) {
            $override = $this->container->make(ToolDescriptionOverrides::class)->for($name);
        } else {
            $tool = new RenamedTool($tool, $name);
            $override = $integrations->find($pulled['package'])?->description($pulled['tool']);
        }

        return $override === null ? $tool : new DescribedTool($tool, $override);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $this->load();

        return array_values(array_filter(array_keys($this->tools), fn (string $name): bool => ! $this->hidden($name)));
    }

    /**
     * Whether the tool belongs to a suite package that is turned off: it
     * stays registered, and is offered again once the package is back on.
     */
    private function hidden(string $name): bool
    {
        return $this->container->make(PackageIntegrations::class)->hidesTool($this, $name);
    }

    /**
     * A tool's tags: those given at registration plus those derived from its
     * class namespace (see `cortex.tool_tags.namespaces`), sorted.
     *
     * @return list<string>
     */
    public function tagsFor(string $name): array
    {
        if (! $this->has($name)) {
            throw ToolNotFoundException::forName($name);
        }

        /** @var list<string> $patterns */
        $patterns = $this->container->make('config')->get('cortex.tool_tags.namespaces', []);

        if ($this->tagPatterns !== $patterns) {
            $this->tagPatterns = $patterns;
            $this->resolvedTags = [];
        }

        if (isset($this->resolvedTags[$name])) {
            return $this->resolvedTags[$name];
        }

        $tags = array_values(array_unique([
            ...$this->tags[$name],
            ...$this->namespaceTags($this->classOf($name), $patterns),
        ]));

        sort($tags);

        return $this->resolvedTags[$name] = $tags;
    }

    /**
     * Every tag used by a registered tool, sorted.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = array_values(array_unique(array_merge([], ...array_map($this->tagsFor(...), $this->names()))));

        sort($tags);

        return $tags;
    }

    /**
     * The registered tools by name, class and tags only: no tool is
     * instantiated and no schema built, for lists that show nothing more.
     *
     * @return list<array{name: string, class: class-string<Tool>|class-string<McpTool>, tags: list<string>}>
     */
    public function summaries(?string $tag = null): array
    {
        return array_map(fn (string $name): array => [
            'name' => $name,
            'class' => $this->classOf($name),
            'tags' => $this->tagsFor($name),
        ], $this->namesTagged($tag));
    }

    /**
     * @return list<array{name: string, class: class-string<Tool>|class-string<McpTool>, description: string, schema: array<string, mixed>, tags: list<string>}>
     */
    public function all(?string $tag = null): array
    {
        return array_map(function (string $name): array {
            $tool = $this->get($name);

            return [
                'name' => $name,
                'class' => $this->classOf($name),
                'description' => (string) $tool->description(),
                'schema' => JsonSchema::object($tool->schema(...))->toArray(),
                'tags' => $this->tagsFor($name),
            ];
        }, $this->namesTagged($tag));
    }

    /**
     * @return list<string>
     */
    private function namesTagged(?string $tag): array
    {
        $names = $this->names();

        return $tag === null
            ? $names
            : array_values(array_filter($names, fn (string $name): bool => in_array($tag, $this->tagsFor($name), true)));
    }

    /**
     * The registered tool's class: as registered, or an instance's own.
     *
     * @return class-string<Tool>|class-string<McpTool>
     */
    private function classOf(string $name): string
    {
        $entry = $this->tools[$name];

        return is_string($entry) ? $entry : $entry::class;
    }

    /**
     * Load the config entries once, then pull the suite packages' tools,
     * which comes back on every read for tools hooked on since.
     */
    private function load(): void
    {
        $this->loadConfigTools();

        if ($this->pulling) {
            return;
        }

        $this->pulling = true;

        try {
            $this->container->make(PackageIntegrations::class)->registerTools($this);
        } finally {
            $this->pulling = false;
        }
    }

    private function loadConfigTools(): void
    {
        if ($this->configLoaded) {
            return;
        }

        $this->configLoaded = true;

        /** @var array<string|int, string|array{class: string, tags?: list<string>}> $configured */
        $configured = $this->container->make('config')->get('cortex.tools', []);

        foreach ($configured as $name => $entry) {
            $class = is_array($entry) ? $entry['class'] : $entry;
            $tags = is_array($entry) ? ($entry['tags'] ?? []) : [];

            $this->register(is_string($name) ? $name : $this->deriveName($class), $class, $tags);
        }
    }

    /**
     * Tags taken from the class namespace: each `cortex.tool_tags.namespaces`
     * pattern holds a `{tag}` placeholder standing for one namespace segment,
     * so `App\Domains\{tag}\` tags `App\Domains\Order\Mcp\ShowOrderTool`
     * as `order`.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function namespaceTags(string $class, array $patterns): array
    {
        $tags = [];

        foreach ($patterns as $pattern) {
            $regex = '/^'.str_replace(preg_quote('{tag}', '/'), '([^\\\\]+)', preg_quote(ltrim($pattern, '\\'), '/')).'/';

            if (preg_match($regex, ltrim($class, '\\'), $matches) === 1) {
                $tags[] = $matches[1];
            }
        }

        return $this->normalizeTags($tags);
    }

    /**
     * @param  array<int, string>  $tags
     * @return list<string>
     */
    private function normalizeTags(array $tags): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (string $tag): string => Str::kebab(trim($tag)), $tags),
            fn (string $tag): bool => $tag !== '',
        )));
    }

    /**
     * Resolve a registration name for a list-style (unkeyed) config entry
     * from the tool's own name. Non-tool classes fall through so that
     * register() rejects them with its usual exception.
     */
    private function deriveName(string $class): string
    {
        if (! is_a($class, Tool::class, true) && ! is_a($class, McpTool::class, true)) {
            return $class;
        }

        $tool = $this->container->make($class);

        if ($tool instanceof McpTool) {
            return $tool->name();
        }

        return $tool instanceof Tool ? ToolNameResolver::resolve($tool) : $class;
    }
}
