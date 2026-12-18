<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * A tool a server serves, declared in `TOOLS` or added while it builds its
 * context. The name can be set per instance, so a test can add several.
 */
#[Description('A tool a server adds while it builds its context.')]
final class ContextTool extends Tool
{
    public function __construct(private readonly string $toolName = 'context-tool') {}

    public function name(): string
    {
        return $this->toolName;
    }

    public function handle(Request $request): Response
    {
        return Response::text('context: '.$this->toolName);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
