<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * A tool that counts how often it is built, to show how often Cortex builds a
 * registered tool to learn the name an agent sees.
 */
#[Description('Counts how often it is built.')]
final class CountingAcmeTool extends Tool
{
    public static int $built = 0;

    public function __construct()
    {
        self::$built++;
    }

    public function handle(Request $request): Response
    {
        return Response::text('counted');
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
