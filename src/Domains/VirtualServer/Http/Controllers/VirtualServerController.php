<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\DeleteVirtualServerRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\IndexVirtualServersRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\ShowVirtualServerRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\StoreVirtualServerRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\UpdateVirtualServerRequest;

/**
 * The `{server}` slug is resolved by each request within the owner it names,
 * so no action here type-hints the model (which would bind it unscoped).
 */
final class VirtualServerController
{
    public function index(IndexVirtualServersRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreVirtualServerRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function show(ShowVirtualServerRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function update(UpdateVirtualServerRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function destroy(DeleteVirtualServerRequest $request): Response
    {
        return $request->persist();
    }
}
