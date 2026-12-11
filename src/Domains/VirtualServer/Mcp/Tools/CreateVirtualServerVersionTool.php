<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\CreateVirtualServerVersionMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Create the next immutable instructions version of a Cortex virtual MCP server. Not published unless requested.')]
final class CreateVirtualServerVersionTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(CreateVirtualServerVersionMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->serverLookupSchema($schema),
            'content' => $schema->string()->description('The instructions the server sends MCP clients.')->required(),
            'publish' => $schema->boolean()->description('Publish this version immediately. Defaults to false.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerVersionResource::structuredSchema($schema);
    }
}
