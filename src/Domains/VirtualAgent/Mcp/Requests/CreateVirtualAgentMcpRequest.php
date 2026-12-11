<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * Creates an unowned agent, or one of the owner named by `owner_type` and
 * `owner_id` (`createOwned` on the owner, D-014), as over HTTP.
 */
final class CreateVirtualAgentMcpRequest extends Request
{
    protected function authorize(): bool
    {
        $owner = $this->owner();

        return $owner === null
            ? $this->allows('create', VirtualAgentModel::class)
            : $this->allows('createOwned', VirtualAgentModel::class, [$owner]);
    }

    protected function rules(): array
    {
        return $this->ownerRules() + CreateVirtualAgentData::rules($this->owner());
    }

    protected function handle(array $validated): ResponseFactory
    {
        $agent = app(CreateVirtualAgentAction::class)->execute(CreateVirtualAgentData::fromValidated([
            ...$validated,
            ...CreateVirtualAgentData::ownerInput($this->owner()),
        ]));

        return (new VirtualAgentResource($agent))->toStructuredResponse();
    }
}
