<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\DeleteVirtualServerMcpRequest;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Delete a Cortex virtual MCP server and its instructions versions; clients can no longer connect to it. Its agent links are removed; the agents themselves are kept.')]
final class DeleteVirtualServerTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(DeleteVirtualServerMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->serverLookupSchema($schema);
    }
}
