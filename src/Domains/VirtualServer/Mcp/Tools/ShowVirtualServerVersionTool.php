<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\ShowVirtualServerVersionMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Show one instructions version of a Cortex virtual MCP server by version number.')]
final class ShowVirtualServerVersionTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(ShowVirtualServerVersionMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->serverLookupSchema($schema),
            'version' => $schema->integer()->description('The version number.')->min(1)->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerVersionResource::structuredSchema($schema);
    }
}
