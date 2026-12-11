<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\ListVirtualServersMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('List Cortex virtual MCP servers with their owners, published instructions version, exposed tools, virtual agents and concrete agents, and the stale entries of each list (missing): one owner\'s servers (owner_type and owner_id), the unowned ones (neither), or every owner\'s and the unowned ones (all_owners). Paginated.')]
final class ListVirtualServersTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(ListVirtualServersMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->ownerScopeSchema($schema),
            ...ListVirtualServersData::pagination()->schema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerResource::collectionSchema($schema, ListVirtualServersData::pagination());
    }
}
