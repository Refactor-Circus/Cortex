<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\ListVirtualServerVersionsMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('List a Cortex virtual MCP server\'s instructions versions, newest first. Paginated.')]
final class ListVirtualServerVersionsTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(ListVirtualServerVersionsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->serverLookupSchema($schema) + ListVirtualServerVersionsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerVersionResource::collectionSchema($schema, ListVirtualServerVersionsData::pagination());
    }
}
