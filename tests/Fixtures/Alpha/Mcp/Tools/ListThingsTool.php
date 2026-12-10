<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Alpha\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * Alpha's `list-things-tool`, named like Beta's, for package namespacing.
 */
#[Description('Lists Alpha\'s things.')]
final class ListThingsTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::text('alpha things');
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
