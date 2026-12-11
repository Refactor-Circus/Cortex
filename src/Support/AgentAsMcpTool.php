<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\CanActAsTool;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\RunConcreteAgentAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\RunConcreteAgentData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use Throwable;

/**
 * Serves a virtual or concrete agent over MCP, beside {@see AiToolAsMcpTool}:
 * a virtual MCP server exposes agents to MCP clients as tools.
 *
 * The tool is named after the agent (a virtual agent's slug, a concrete
 * agent's registered name) and takes one required `prompt` string of at most
 * {@see self::MAX_PROMPT_LENGTH} characters, the only place that limit lives
 * (D-107). A call runs through the agent's run action, so the agent is built
 * per call (its sub-agent graph and published prompt included), its own
 * timeout applies and the run is audited as any other run.
 *
 * Every failure is an MCP error with `isError` true and a fixed message: a
 * caller the `authorize` callback refuses gets `Unauthorized.` before the
 * input is looked at, an invalid prompt the field message, and any failure
 * of the run (a sub-agent cycle, an unpublished sub-agent, the provider) is
 * reported and answered `The agent run failed.`, so no detail leaks.
 *
 * @internal
 */
final class AgentAsMcpTool extends Tool
{
    /**
     * The longest prompt a client may send, in characters.
     */
    public const int MAX_PROMPT_LENGTH = 10000;

    /**
     * @param  Closure(string): string  $run  runs the agent with the prompt and gives its text
     * @param  (Closure(): bool)|null  $authorize  whether the caller may run the agent, asked on every call
     */
    public function __construct(
        private readonly string $agentName,
        private readonly string $agentDescription,
        private readonly Closure $run,
        private readonly ?Closure $authorize = null,
    ) {}

    /**
     * A virtual agent, run by {@see RunVirtualAgentAction} under its slug.
     *
     * @param  (Closure(): bool)|null  $authorize
     */
    public static function virtual(VirtualAgentModel $agent, ?Closure $authorize = null): self
    {
        return new self(
            $agent->slug,
            $agent->description ?? self::defaultDescription($agent->slug),
            function (string $prompt) use ($agent): string {
                /** @var AgentResponse $response */
                $response = Container::getInstance()->make(RunVirtualAgentAction::class)
                    ->execute($agent, new RunVirtualAgentData($prompt));

                return $response->text;
            },
            $authorize,
        );
    }

    /**
     * A registered concrete agent, run by {@see RunConcreteAgentAction} under
     * its registered name.
     *
     * @param  (Closure(): bool)|null  $authorize
     */
    public static function concrete(string $name, ?Closure $authorize = null): self
    {
        $agent = Container::getInstance()->make(AgentRegistry::class)->make($name);

        return new self(
            $name,
            $agent instanceof CanActAsTool ? (string) $agent->description() : self::defaultDescription($name),
            function (string $prompt) use ($name): string {
                /** @var AgentResponse $response */
                $response = Container::getInstance()->make(RunConcreteAgentAction::class)
                    ->execute($name, new RunConcreteAgentData($prompt));

                return $response->text;
            },
            $authorize,
        );
    }

    public function name(): string
    {
        return $this->agentName;
    }

    public function title(): string
    {
        return Str::headline($this->agentName);
    }

    public function description(): string
    {
        return $this->agentDescription;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'prompt' => $schema->string()
                ->description('The task for the agent. It runs in isolation, so make it clear and self-contained.')
                ->min(1)
                ->max(self::MAX_PROMPT_LENGTH)
                ->required(),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.self::MAX_PROMPT_LENGTH],
        ];
    }

    public function handle(Request $request): Response
    {
        if ($this->authorize !== null && ! ($this->authorize)()) {
            return Response::error('Unauthorized.');
        }

        $validator = Validator::make($request->all(), $this->rules());

        if ($validator->fails()) {
            return Response::error(implode(' ', $validator->errors()->all()));
        }

        /** @var string $prompt */
        $prompt = $validator->validated()['prompt'];

        try {
            return Response::text(($this->run)($prompt));
        } catch (Throwable $exception) {
            report($exception);

            return Response::error((string) __('cortex::virtual-servers.agent-run-failed'));
        }
    }

    private static function defaultDescription(string $name): string
    {
        return sprintf(
            'Runs the %s agent with your prompt and returns its response. The agent runs in isolation, with no access to this conversation, so pass a clear, self-contained task.',
            $name,
        );
    }
}
