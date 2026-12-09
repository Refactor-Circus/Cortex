<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Services;

use Illuminate\Contracts\Container\Container;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\ToolNameResolver;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Tool\Actions\RecordAgentToolCallAction;
use RefactorCircus\Cortex\Domains\Tool\Data\RecordAgentToolCallData;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;
use Throwable;

/**
 * Agents' calls to the tools in ToolRegistry: each one runs on the `cortex`
 * surface, from `InvokingTool` until its `ToolInvoked` or `ToolFailed`, and
 * is recorded through RecordAgentToolCallAction before the surface is left.
 * Calls to any other tool are left alone.
 *
 * Each call Cortex entered the surface for is a frame, keyed by its
 * `tool_invocation_id`, and only those frames are ever left: a closing event
 * Cortex holds no frame for changes nothing. A frame whose closing event never
 * came is dropped when the same agent run invokes its next tool, as is any
 * frame entered after a frame that closes. Recording never fails the call: an
 * audit write that throws is reported and the entry is lost.
 */
final class AgentToolCalls
{
    private const string SURFACE = 'cortex';

    /**
     * The open frames, in the order they were entered, keyed by tool
     * invocation id.
     *
     * @var array<string, array{invocation: string, tool: string, package: ?string}>
     */
    private array $frames = [];

    /**
     * The surface the open frames were entered on. Bound per request or job,
     * so a frame never outlives it.
     */
    private ?Surface $surface = null;

    /**
     * The registry the names below were resolved from.
     */
    private ?ToolRegistry $registry = null;

    /**
     * Each registration's name as an agent sees it, by registered name; null
     * when the tool could not be built.
     *
     * @var array<string, ?string>
     */
    private array $resolved = [];

    /**
     * The registered tool each name an agent sees stands for.
     *
     * @var array<string, array{tool: string, package: ?string}>
     */
    private array $registered = [];

    public function __construct(private readonly Container $container) {}

    public function invoking(InvokingTool $event): void
    {
        $surface = $this->surface();

        $this->dropStale($surface, $event->invocationId);

        $registered = $this->registeredTool($event->tool);

        if ($registered === null) {
            return;
        }

        $surface->enter(self::SURFACE);

        $this->frames[$event->toolInvocationId] = ['invocation' => $event->invocationId, ...$registered];
    }

    public function invoked(ToolInvoked $event): void
    {
        $this->close($event, null);
    }

    public function failed(ToolFailed $event): void
    {
        $this->close($event, $event->exception);
    }

    private function close(ToolInvoked|ToolFailed $event, ?Throwable $error): void
    {
        $surface = $this->surface();
        $id = $event->toolInvocationId;

        if (! isset($this->frames[$id])) {
            return;
        }

        // Frames entered after this one and never closed go first.
        $this->leaveFrom($surface, (int) array_search($id, array_keys($this->frames), true) + 1);

        $frame = $this->frames[$id];
        $keys = array_map(strval(...), array_keys($event->arguments));
        sort($keys);

        try {
            $this->container->make(RecordAgentToolCallAction::class)->execute(new RecordAgentToolCallData(
                tool: $frame['tool'],
                package: $frame['package'],
                invocationId: $event->invocationId,
                toolInvocationId: $id,
                agent: $event->agent::class,
                failed: $error !== null,
                error: $error === null ? null : $error::class,
                durationMs: (int) round(max(0.0, $event->time)),
                argumentKeys: $keys,
            ));
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            unset($this->frames[$id]);
            $surface->leave();
        }
    }

    /**
     * The surface for this request or job; frames entered on another one
     * are gone with it.
     */
    private function surface(): Surface
    {
        $surface = $this->container->make(Surface::class);

        if ($surface !== $this->surface) {
            $this->surface = $surface;
            $this->frames = [];
        }

        return $surface;
    }

    /**
     * Drop the run's open frame, whose closing event never came, and every
     * frame entered after it.
     */
    private function dropStale(Surface $surface, string $invocationId): void
    {
        $position = 0;

        foreach ($this->frames as $frame) {
            if ($frame['invocation'] === $invocationId) {
                $this->leaveFrom($surface, $position);

                return;
            }

            $position++;
        }
    }

    /**
     * Leave every frame from the position on, innermost first.
     */
    private function leaveFrom(Surface $surface, int $position): void
    {
        foreach (array_reverse(array_slice(array_keys($this->frames), $position)) as $id) {
            unset($this->frames[$id]);
            $surface->leave();
        }
    }

    /**
     * The registered tool an agent's tool stands for, by the name the agent
     * sees, or null when it is not in ToolRegistry. Each registration is
     * built once per registry to learn that name.
     *
     * @return array{tool: string, package: ?string}|null
     */
    private function registeredTool(Tool $tool): ?array
    {
        $registry = $this->container->make(ToolRegistry::class);

        if ($registry !== $this->registry) {
            $this->registry = $registry;
            $this->resolved = [];
            $this->registered = [];
        }

        $name = ToolNameResolver::resolve($tool);

        if (! isset($this->registered[$name])) {
            $this->resolve($registry);
        }

        return $this->registered[$name] ?? null;
    }

    /**
     * Learn the name an agent sees for each registration not seen yet. A
     * tool that cannot be built is reported and left out.
     */
    private function resolve(ToolRegistry $registry): void
    {
        $classes = null;

        foreach ($registry->names() as $name) {
            if (array_key_exists($name, $this->resolved)) {
                continue;
            }

            try {
                $this->resolved[$name] = ToolNameResolver::resolve($registry->get($name));
            } catch (Throwable $exception) {
                report($exception);
                $this->resolved[$name] = null;

                continue;
            }

            $classes ??= array_column($registry->summaries(), 'class', 'name');

            $this->registered[$this->resolved[$name]] ??= ['tool' => $name, 'package' => $this->owner($name, $classes[$name] ?? null)];
        }
    }

    /**
     * The key of the suite package whose tool the registration is, or null
     * for a tool registered through config or at runtime.
     */
    private function owner(string $name, ?string $class): ?string
    {
        $integrations = $this->container->make(PackageIntegrations::class);

        foreach ($this->container->make(PackageRegistry::class)->all() as $package) {
            foreach ($integrations->find($package)?->tools() ?? [] as $tool) {
                if ((is_string($tool) ? $tool : $tool::class) === $class && $integrations->toolName($tool) === $name) {
                    return $package->key;
                }
            }
        }

        return null;
    }
}
