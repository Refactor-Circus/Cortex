<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Requests;

use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Keystone\Mcp\Requests\Request;
use RefactorCircus\Keystone\Support\Surface;

/**
 * Answers the surface the call came through, as Keystone's MCP request base
 * sees it: the one a caller entered (`cortex` for an agent call), else `mcp`.
 */
final class ProbeAcmeRequest extends Request
{
    protected function authorize(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function handle(array $validated): Response|ResponseFactory
    {
        return Response::text(app(Surface::class)->current());
    }
}
