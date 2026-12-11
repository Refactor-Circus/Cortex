<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ListVirtualServerVersionsAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

final class IndexVirtualServerVersionsRequest extends VirtualServerRequest
{
    public function authorize(): bool
    {
        return $this->allows('viewAny', VirtualServerVersionModel::class, [$this->virtualServer()]);
    }

    public function rules(): array
    {
        return $this->ownerRules() + ListVirtualServerVersionsData::rules();
    }

    public function persist(): JsonResponse
    {
        $versions = app(ListVirtualServerVersionsAction::class)->execute($this->virtualServer(), ListVirtualServerVersionsData::fromValidated($this->validated()));

        return VirtualServerVersionResource::collection($versions)->response();
    }
}
