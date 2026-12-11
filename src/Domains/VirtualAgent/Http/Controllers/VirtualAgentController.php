<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\DeleteVirtualAgentRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\IndexVirtualAgentsRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\ShowVirtualAgentRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\StoreVirtualAgentRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\UpdateVirtualAgentRequest;

/**
 * The `{agent}` slug is resolved by each request within the owner it names,
 * so no action here type-hints the model (which would bind it unscoped).
 */
final class VirtualAgentController
{
    public function index(IndexVirtualAgentsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreVirtualAgentRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function show(ShowVirtualAgentRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function update(UpdateVirtualAgentRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function destroy(DeleteVirtualAgentRequest $request): Response
    {
        return $request->persist();
    }
}
