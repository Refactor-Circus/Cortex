<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class UpdateVirtualServerAction extends Action
{
    public function __construct(
        private readonly VirtualServerEntries $entries,
        private readonly PublicationCache $cache,
    ) {}

    protected function handle(VirtualServerModel $server, UpdateVirtualServerData $data): VirtualServerModel
    {
        VirtualServerUpdatingActionEvent::dispatch($server, $data);

        try {
            $result = $this->perform($server, $data);
        } catch (Throwable $exception) {
            VirtualServerUpdatingFailedActionEvent::dispatch($exception, $server, $data);

            throw $exception;
        }

        VirtualServerUpdatedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * Change the fields given; a list given replaces the current one, and a
     * list left out keeps its entries. The served server is built afresh,
     * so its cached instructions are forgotten once the change commits.
     */
    private function perform(VirtualServerModel $server, UpdateVirtualServerData $data): VirtualServerModel
    {
        /** @var list<string> $tools */
        $tools = is_array($data->tools) ? $data->tools : $server->tools;
        /** @var list<string> $concreteAgents */
        $concreteAgents = is_array($data->concreteAgents) ? $data->concreteAgents : $server->concrete_agents;
        /** @var list<string> $virtualAgents */
        $virtualAgents = is_array($data->virtualAgents) ? $data->virtualAgents : $this->entries->virtualAgentSlugs($server);

        $this->entries->assertDistinct($tools, $virtualAgents, $concreteAgents);

        return DB::transaction(function () use ($server, $data): VirtualServerModel {
            $server->fill(Arr::only($data->toArray(), ['name', 'description', 'tools', 'concrete_agents']))->save();

            if (is_array($data->virtualAgents)) {
                /** @var list<string> $slugs */
                $slugs = $data->virtualAgents;

                $server->virtualAgents()->sync($this->entries->virtualAgentIds($slugs, $server->owner_key));
            }

            DB::afterCommit(fn () => $this->cache->forget($this->cache->virtualServerKey((string) $server->getKey())));

            return $server->refresh()->load(['publishedVersion', 'virtualAgents']);
        });
    }
}
