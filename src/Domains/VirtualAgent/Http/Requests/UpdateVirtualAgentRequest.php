<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\UpdateVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\UpdateVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;

final class UpdateVirtualAgentRequest extends VirtualAgentRequest
{
    public function authorize(): bool
    {
        return $this->allowsOnAgent('update');
    }

    public function rules(): array
    {
        return $this->ownerRules() + UpdateVirtualAgentData::rules($this->agent());
    }

    public function persist(): JsonResponse
    {
        $agent = app(UpdateVirtualAgentAction::class)->execute($this->agent(), UpdateVirtualAgentData::fromValidated($this->validated()));

        return (new VirtualAgentResource($agent))->response();
    }
}
