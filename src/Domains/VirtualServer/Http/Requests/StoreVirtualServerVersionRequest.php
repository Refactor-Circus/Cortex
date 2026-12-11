<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

/**
 * Adds the next instructions version to a server the caller may update.
 */
final class StoreVirtualServerVersionRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allows('create', VirtualServerVersionModel::class, [$this->virtualServer()]);
    }

    public function rules(): array
    {
        return $this->ownerRules() + CreateVirtualServerVersionData::rules();
    }

    public function persist(): JsonResponse
    {
        $version = app(CreateVirtualServerVersionAction::class)->execute($this->virtualServer(), CreateVirtualServerVersionData::fromValidated($this->validated()));

        return (new VirtualServerVersionResource($version))->response()->setStatusCode(201);
    }
}
