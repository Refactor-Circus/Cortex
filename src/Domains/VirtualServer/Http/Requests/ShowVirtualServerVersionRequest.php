<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

final class ShowVirtualServerVersionRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allows('view', $this->version());
    }

    public function persist(): JsonResponse
    {
        $version = app(ShowVirtualServerVersionAction::class)->execute($this->virtualServer(), $this->versionNumber());

        return (new VirtualServerVersionResource($version))->response();
    }
}
