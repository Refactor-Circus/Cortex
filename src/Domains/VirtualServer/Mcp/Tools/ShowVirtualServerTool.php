<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\DescribesVirtualServerPayload;
use RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests\ShowVirtualServerMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Show a Cortex virtual MCP server by slug: its id (the URL clients connect with), published instructions version, exposed tools, virtual agents and concrete agents, and the stale entries of each list (missing).')]
final class ShowVirtualServerTool extends Tool
{
    use DescribesVirtualServerPayload;

    public function handle(ShowVirtualServerMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->serverLookupSchema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualServerResource::structuredSchema($schema);
    }
}
