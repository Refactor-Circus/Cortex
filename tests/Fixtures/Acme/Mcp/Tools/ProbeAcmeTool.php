<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Requests\ProbeAcmeRequest;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Answers the surface the call came through.')]
final class ProbeAcmeTool extends Tool
{
    public function handle(ProbeAcmeRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
