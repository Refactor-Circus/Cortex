<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ResolvesVirtualAgentReferences;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentCreatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentCreatingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class CreateVirtualAgentAction extends Action
{
    use ResolvesVirtualAgentReferences;

    protected function handle(CreateVirtualAgentData $data): VirtualAgentModel
    {
        VirtualAgentCreatingActionEvent::dispatch($data);

        try {
            $result = $this->perform($data);
        } catch (Throwable $exception) {
            VirtualAgentCreatingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        VirtualAgentCreatedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * Create the agent, of its owner when the data names one, with its
     * prompt as published version 1. Sub-agent slugs resolve within the
     * owner first, then among unowned agents.
     */
    private function perform(CreateVirtualAgentData $data): VirtualAgentModel
    {
        return DB::transaction(function () use ($data): VirtualAgentModel {
            $agent = new VirtualAgentModel([
                'name' => $data->name,
                'slug' => $data->slug,
                'description' => $data->description,
                'provider' => $data->provider,
                'model' => $data->model,
                'settings' => $data->settings,
                'tools' => $data->tools,
                'concrete_sub_agents' => $data->concreteSubAgents,
            ]);

            // The owner is not fillable: it is set here, once, and never changed.
            $agent->owner_type = $data->ownerType;
            $agent->owner_id = $data->ownerId;
            $agent->save();

            $version = $agent->versions()->create([
                'version' => 1,
                'content' => $data->instructions,
            ]);

            $agent->published_version_id = (string) $version->getKey();
            $agent->save();

            $agent->subAgents()->sync($this->subAgentIds($data->subAgents, $agent->owner_key));

            return $agent->load(['publishedVersion', 'subAgents']);
        });
    }
}
