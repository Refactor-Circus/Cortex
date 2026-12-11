<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\DescribesVirtualAgentPayload;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ShowVirtualAgentVersionMcpRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentVersionResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Show a specific prompt version of a Cortex virtual agent by version number.')]
final class ShowVirtualAgentVersionTool extends Tool
{
    use DescribesVirtualAgentPayload;

    public function handle(ShowVirtualAgentVersionMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->description('The virtual agent slug.')->required(),
            ...$this->ownerLookupSchema($schema),
            'version' => $schema->integer()->description('The version number.')->min(1)->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return VirtualAgentVersionResource::structuredSchema($schema);
    }
}
