<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Mcp\Server\Transport\HttpTransport;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualMcpServer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The serve route's action, a class rather than a closure so `route:cache`
 * can serialise it: one MCP message to one virtual server, as laravel/mcp's
 * own web route handles it, once `VirtualMcpServer` has resolved the server
 * by ULID and checked `connect` for the caller.
 */
final class ServeVirtualServerController
{
    public function __invoke(Request $request, string $server): JsonResponse|Response|StreamedResponse
    {
        $model = VirtualMcpServer::connectable($server, $request->user());

        if ($model === null) {
            return VirtualMcpServer::notFound();
        }

        $transport = new HttpTransport($request);

        app()->make(VirtualMcpServer::class, ['transport' => $transport, 'virtualServer' => $model])->start();

        return $transport->run();
    }
}
