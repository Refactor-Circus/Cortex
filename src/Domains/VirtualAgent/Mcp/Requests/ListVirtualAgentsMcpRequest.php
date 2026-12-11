<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListVirtualAgentsAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ListsVirtualAgentsByOwner;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * One owner's virtual agents (`owner_type` and `owner_id`), the unowned ones
 * without them, or every owner's with `all_owners`, as over HTTP.
 */
final class ListVirtualAgentsMcpRequest extends Request
{
    use ListsVirtualAgentsByOwner;

    protected function authorize(): bool
    {
        return $this->allowsListingVirtualAgents();
    }

    protected function rules(): array
    {
        return ListVirtualAgentsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $agents = app(ListVirtualAgentsAction::class)->execute(
            ListVirtualAgentsData::fromValidated($validated),
            $this->listedOwner(),
        );

        return VirtualAgentResource::collection($agents)->toStructuredResponse();
    }
}
