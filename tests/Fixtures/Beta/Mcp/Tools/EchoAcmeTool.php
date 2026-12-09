<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * Beta's tool, named `echo-acme-tool` like Acme's, for name collisions.
 */
#[Description('Echoes back the given message for Beta.')]
final class EchoAcmeTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::text('beta: '.$request->string('message'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message' => $schema->string()->description('The message to echo.')->required(),
        ];
    }
}
