<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool that checks an ability itself: guests and users without
 * `acme.gated.use` are refused, however the tool is reached.
 */
#[Description('Echoes back the given message to callers allowed to use it.')]
final class GatedAcmeTool extends Tool
{
    public const string ABILITY = 'acme.gated.use';

    public function handle(Request $request): Response
    {
        $authorizer = Authorizer::for($this->package());
        $user = $request->user();

        if (! $authorizer->authenticated($user) || ! $authorizer->allows($user, self::ABILITY)) {
            return Response::error('Unauthorized.');
        }

        return Response::text('gated: '.$request->string('message'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message' => $schema->string()->description('The message to echo.')->required(),
        ];
    }
}
