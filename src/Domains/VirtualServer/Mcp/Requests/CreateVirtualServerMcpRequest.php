<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerResource;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * Creates an unowned server, or one of the owner named by `owner_type` and
 * `owner_id` (`createOwned` on the owner), as over HTTP; its slug is unique
 * within that owner.
 */
final class CreateVirtualServerMcpRequest extends Request
{
    protected function authorize(): bool
    {
        $owner = $this->owner();

        return $owner === null
            ? $this->allows('create', VirtualServerModel::class)
            : $this->allows('createOwned', VirtualServerModel::class, [$owner]);
    }

    protected function rules(): array
    {
        return $this->ownerRules() + CreateVirtualServerData::rules($this->owner());
    }

    protected function handle(array $validated): ResponseFactory
    {
        $server = app(CreateVirtualServerAction::class)->execute(CreateVirtualServerData::fromValidated([
            ...$validated,
            ...CreateVirtualServerData::ownerInput($this->owner()),
        ]));

        return (new VirtualServerResource($server))->toStructuredResponse();
    }
}
