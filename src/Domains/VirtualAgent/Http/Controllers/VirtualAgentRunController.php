<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\RunVirtualAgentRequest;

/**
 * The `{agent}` slug is resolved by the request within the owner it names.
 */
final class VirtualAgentRunController
{
    public function store(RunVirtualAgentRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
