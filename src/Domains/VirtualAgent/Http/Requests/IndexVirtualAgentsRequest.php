<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListVirtualAgentsAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ListsVirtualAgentsByOwner;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource;
use RefactorCircus\Cortex\Http\Request;

/**
 * One owner's virtual agents (`owner_type` and `owner_id` in the query), the
 * unowned ones without them, or every owner's with `all_owners=true`.
 */
final class IndexVirtualAgentsRequest extends Request
{
    use ListsVirtualAgentsByOwner;

    public function authorize(): bool
    {
        return $this->allowsListingVirtualAgents();
    }

    public function rules(): array
    {
        return ListVirtualAgentsData::rules();
    }

    public function persist(): JsonResponse
    {
        $agents = app(ListVirtualAgentsAction::class)->execute(
            ListVirtualAgentsData::fromValidated($this->validated()),
            $this->listedOwner(),
        );

        return VirtualAgentResource::collection($agents)->response();
    }
}
