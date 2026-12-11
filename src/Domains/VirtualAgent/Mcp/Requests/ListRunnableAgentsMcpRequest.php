<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListRunnableAgentsAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ListsVirtualAgentsByOwner;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListRunnableAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Resources\AgentReferenceResource;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Mcp\Request;

final class ListRunnableAgentsMcpRequest extends Request
{
    use ListsVirtualAgentsByOwner;

    /**
     * A caller who may list either kind of agent may ask which they can run;
     * the action keeps only the agents they may run. Asking about one
     * owner's agents, or every owner's, needs the right to list those.
     */
    protected function authorize(): bool
    {
        if ($this->scopesVirtualAgentsToOwners()) {
            return $this->allowsListingVirtualAgents();
        }

        return $this->allows('viewAny', VirtualAgentModel::class)
            || $this->allows('viewAny', ConcreteAgentOverrideModel::class);
    }

    protected function rules(): array
    {
        return ListRunnableAgentsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $agents = app(ListRunnableAgentsAction::class)->execute(
            $this->user(),
            $this->listedOwner(),
            ListRunnableAgentsData::fromValidated($validated),
        );

        return AgentReferenceResource::collection($agents)->toStructuredResponse();
    }
}
