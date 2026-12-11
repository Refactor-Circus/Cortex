<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ShowVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

final class ShowVirtualServerRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allowsOnServer('view');
    }

    public function persist(): JsonResponse
    {
        $server = app(ShowVirtualServerAction::class)->execute($this->virtualServer());

        return (new VirtualServerResource($server))->response();
    }
}
