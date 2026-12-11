<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\DescribesVirtualAgentPayload;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\CreateVirtualAgentMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Create a Cortex virtual agent. Its instructions become prompt version 1, published immediately. Attach registered tools and virtual or concrete sub-agents to delegate to.')]
final class CreateVirtualAgentTool extends Tool
{
    use DescribesVirtualAgentPayload;

    public function handle(CreateVirtualAgentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Display name for the agent.')->required(),
            'slug' => $schema->string()->description('Identifier (letters, numbers, dashes, underscores), unique within the owner.')->required(),
            ...$this->ownerCreateSchema($schema),
            'instructions' => $schema->string()->description('The agent\'s prompt.')->required(),
            ...$this->agentPayloadSchema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualAgentResource::structuredSchema($schema);
    }
}
