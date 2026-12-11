<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Cortex\Http\Request;

/**
 * Creates an unowned agent, or one of the owner named by `owner_type` and
 * `owner_id` in the body (`createOwned` on the owner, D-014); its slug is
 * unique within that owner.
 */
final class StoreVirtualAgentRequest extends Request
{
    public function authorize(): bool
    {
        $owner = $this->owner();

        return $owner === null
            ? $this->allows('create', VirtualAgentModel::class)
            : $this->allows('createOwned', VirtualAgentModel::class, [$owner]);
    }

    public function rules(): array
    {
        return $this->ownerRules() + CreateVirtualAgentData::rules($this->owner());
    }

    public function persist(): JsonResponse
    {
        $agent = app(CreateVirtualAgentAction::class)->execute(CreateVirtualAgentData::fromValidated([
            ...$this->validated(),
            ...CreateVirtualAgentData::ownerInput($this->owner()),
        ]));

        return (new VirtualAgentResource($agent))->response()->setStatusCode(201);
    }
}
