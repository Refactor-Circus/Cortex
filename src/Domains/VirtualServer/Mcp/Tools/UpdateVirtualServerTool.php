<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\UpdateVirtualServerMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Update a Cortex virtual MCP server. Fields left out are kept; a list given replaces the current list entirely. The slug and owner never change.')]
final class UpdateVirtualServerTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(UpdateVirtualServerMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->serverLookupSchema($schema),
            'name' => $schema->string()->description('New display name.'),
            ...$this->serverPayloadSchema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerResource::structuredSchema($schema);
    }
}
