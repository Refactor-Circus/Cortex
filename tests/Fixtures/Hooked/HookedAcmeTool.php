<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Hooked;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * A tool another package adds to Acme's server through `McpHooks::tools()`.
 * The name can be set per instance, so a test can hook several.
 */
#[Description('A tool hooked onto another package\'s server.')]
final class HookedAcmeTool extends Tool
{
    public function __construct(private readonly string $toolName = 'hooked-acme-tool') {}

    public function name(): string
    {
        return $this->toolName;
    }

    public function handle(Request $request): Response
    {
        return Response::text('hooked: '.$this->toolName);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
