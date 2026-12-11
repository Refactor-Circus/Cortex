<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\IndexVirtualServerVersionsRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\PublishVirtualServerVersionRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\ShowVirtualServerVersionRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\StoreVirtualServerVersionRequest;

/**
 * The `{server}` slug and the `{version}` number are resolved by each
 * request, the server within the owner the request names and the version
 * among that server's own.
 */
final class VirtualServerVersionController
{
    public function index(IndexVirtualServerVersionsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreVirtualServerVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function show(ShowVirtualServerVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function publish(PublishVirtualServerVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
