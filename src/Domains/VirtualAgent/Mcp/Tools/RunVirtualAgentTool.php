<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\DescribesVirtualAgentPayload;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\RunVirtualAgentMcpRequest;
use RefactorCircus\Cortex\Http\Resources\AgentRunResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Run a Cortex virtual agent with the given input and return its response text and token usage.')]
final class RunVirtualAgentTool extends Tool
{
    use DescribesVirtualAgentPayload;

    public function handle(RunVirtualAgentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->description('The virtual agent slug.')->required(),
            ...$this->ownerLookupSchema($schema),
            'input' => $schema->string()->description('The user input to send to the agent.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return AgentRunResource::structuredSchema($schema);
    }
}
