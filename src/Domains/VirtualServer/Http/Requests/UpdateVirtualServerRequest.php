<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;

/**
 * Changes the fields given. The owner pair only names the server to change,
 * never a new owner.
 */
final class UpdateVirtualServerRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allowsOnServer('update');
    }

    public function rules(): array
    {
        return $this->ownerRules() + UpdateVirtualServerData::rules($this->virtualServer());
    }

    public function persist(): JsonResponse
    {
        $server = app(UpdateVirtualServerAction::class)->execute($this->virtualServer(), UpdateVirtualServerData::fromValidated($this->validated()));

        return (new VirtualServerResource($server))->response();
    }
}
