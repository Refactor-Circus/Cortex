<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\DescribesVirtualAgentPayload;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ListVirtualAgentsMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('List Cortex virtual agents with their owners, published prompts, tools, and sub-agents: one owner\'s agents (owner_type and owner_id), the unowned ones (neither), or every owner\'s and the unowned ones (all_owners). Ordered by slug, then owner. Paginated.')]
final class ListVirtualAgentsTool extends Tool
{
    use DescribesVirtualAgentPayload;

    public function handle(ListVirtualAgentsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->ownerScopeSchema($schema),
            ...ListVirtualAgentsData::pagination()->schema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualAgentResource::collectionSchema($schema, ListVirtualAgentsData::pagination());
    }
}
