<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Cortex\Http\Request;

/**
 * Creates an unowned server, or one of the owner named by `owner_type` and
 * `owner_id` in the body (`createOwned` on the owner); its slug is unique
 * within that owner.
 */
final class StoreVirtualServerRequest extends Request
{
    public function authorize(): bool
    {
        $owner = $this->owner();

        return $owner === null
            ? $this->allows('create', VirtualServerModel::class)
            : $this->allows('createOwned', VirtualServerModel::class, [$owner]);
    }

    public function rules(): array
    {
        return $this->ownerRules() + CreateVirtualServerData::rules($this->owner());
    }

    public function persist(): JsonResponse
    {
        $server = app(CreateVirtualServerAction::class)->execute(CreateVirtualServerData::fromValidated([
            ...$this->validated(),
            ...CreateVirtualServerData::ownerInput($this->owner()),
        ]));

        return (new VirtualServerResource($server))->response()->setStatusCode(201);
    }
}
