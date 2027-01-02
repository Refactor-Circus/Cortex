<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class CreateVirtualServerAction extends Action
{
    public function __construct(private readonly VirtualServerEntries $entries) {}

    protected function handle(CreateVirtualServerData $data): VirtualServerModel
    {
        VirtualServerCreatingActionEvent::dispatch($data);

        try {
            $result = $this->perform($data);
        } catch (Throwable $exception) {
            VirtualServerCreatingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        VirtualServerCreatedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * Create the server, of its owner when the data names one, without
     * instructions: it is served once a version is published. Virtual agent
     * slugs resolve within the owner first, then among unowned agents.
     */
    private function perform(CreateVirtualServerData $data): VirtualServerModel
    {
        $this->entries->assertDistinct($data->tools, $data->virtualAgents, $data->concreteAgents);

        return DB::transaction(function () use ($data): VirtualServerModel {
            $server = new VirtualServerModel([
                'name' => $data->name,
                'slug' => $data->slug,
                'description' => $data->description,
                'tools' => $data->tools,
                'concrete_agents' => $data->concreteAgents,
            ]);

            // The owner is not fillable: it is set here, once, and never changed.
            $server->owner_type = $data->ownerType;
            $server->owner_id = $data->ownerId;
            $server->save();

            $server->virtualAgents()->sync($this->entries->virtualAgentIds($data->virtualAgents, $server->owner_key));

            return $server->load(['publishedVersion', 'virtualAgents']);
        });
    }
}
