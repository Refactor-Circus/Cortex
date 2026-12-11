<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\IndexVirtualAgentVersionsRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\PublishVirtualAgentVersionRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\ShowVirtualAgentVersionRequest;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\StoreVirtualAgentVersionRequest;

/**
 * The `{agent}` slug and the `{version}` number are resolved by each
 * request, the agent within the owner the request names.
 */
final class VirtualAgentVersionController
{
    public function index(IndexVirtualAgentVersionsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreVirtualAgentVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function show(ShowVirtualAgentVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function publish(PublishVirtualAgentVersionRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
