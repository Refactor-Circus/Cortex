<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\PublishVirtualServerVersionMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Publish one of a Cortex virtual MCP server\'s instructions versions, an older one included, making it the instructions the server sends MCP clients.')]
final class PublishVirtualServerVersionTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(PublishVirtualServerVersionMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->serverLookupSchema($schema),
            'version' => $schema->integer()->description('The version number to publish.')->min(1)->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerResource::structuredSchema($schema);
    }
}
