<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\PublishVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

/**
 * Points the server at any of its own versions, an older one included
 * (D-108); a version of another server is not found under this one (404).
 */
final class PublishVirtualServerVersionRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allows('publish', $this->version());
    }

    public function persist(): JsonResponse
    {
        $server = app(PublishVirtualServerVersionAction::class)->execute($this->virtualServer(), $this->versionNumber());

        return (new VirtualServerResource($server))->response();
    }
}
