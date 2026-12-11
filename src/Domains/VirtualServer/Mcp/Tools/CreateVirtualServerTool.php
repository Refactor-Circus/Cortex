<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\CreateVirtualServerMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Create a Cortex virtual MCP server that exposes registered tools, virtual agents and concrete agents to MCP clients at mcp/virtual/{id}. It has no instructions yet: it is served once an instructions version is published (create-virtual-server-version-tool).')]
final class CreateVirtualServerTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(CreateVirtualServerMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Display name for the server.')->required(),
            'slug' => $schema->string()->description('Identifier (letters, numbers, dashes, underscores), unique within the owner.')->required(),
            ...$this->ownerCreateSchema($schema),
            ...$this->serverPayloadSchema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerResource::structuredSchema($schema);
    }
}
