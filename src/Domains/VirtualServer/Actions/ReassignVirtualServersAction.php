<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ReassignVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersReassignedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersReassigningActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServersReassigningFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\VirtualServerReassignmentException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Move virtual servers to an existing owner (the orphans command's
 * `--servers` reassign, AC 17). Before changing anything it refuses, with a
 * VirtualServerReassignmentException, an id no server has, a slug the owner
 * would hold twice, and a moved server listing an owned virtual agent that
 * is not the new owner's (an owned server lists only its owner's agents and
 * unowned agents, AC 7). Moved servers keep their versions, published
 * version and agent links. The published instructions are cached by server
 * id alone, so the move leaves the cache as it is.
 */
final class ReassignVirtualServersAction extends Action
{
    /**
     * @return Collection<int, VirtualServerModel>
     */
    protected function handle(ReassignVirtualServersData $data, Model $owner): Collection
    {
        VirtualServersReassigningActionEvent::dispatch($data, $owner);

        try {
            $servers = $this->perform($data, $owner);
        } catch (Throwable $exception) {
            VirtualServersReassigningFailedActionEvent::dispatch($exception, $data, $owner);

            throw $exception;
        }

        VirtualServersReassignedActionEvent::dispatch($servers, $owner);

        return $servers;
    }

    /**
     * @return Collection<int, VirtualServerModel>
     */
    private function perform(ReassignVirtualServersData $data, Model $owner): Collection
    {
        return DB::transaction(function () use ($data, $owner): Collection {
            $ids = array_values(array_unique($data->serverIds));
            $servers = VirtualServerModel::query()->whereKey($ids)->orderBy('slug')->get();
            $ownerKey = Owners::keyFor($owner);

            $missing = array_values(array_diff($ids, $servers->map(fn (VirtualServerModel $server): string => (string) $server->getKey())->all()));

            if ($missing !== []) {
                throw VirtualServerReassignmentException::serversMissing($missing);
            }

            $this->assertNoSlugClash($servers, $ids, $ownerKey);
            $this->assertNoForeignAgents($ids, $ownerKey);

            /** @var int|string $ownerId */
            $ownerId = $owner->getKey();

            foreach ($servers as $server) {
                // The owner is not fillable: the saving hook recomputes owner_key.
                $server->owner_type = $owner->getMorphClass();
                $server->owner_id = (string) $ownerId;
                $server->save();
            }

            return $servers;
        });
    }

    /**
     * No slug may be held twice by the owner: not by a moved server and a
     * server the owner already has, nor by two moved servers.
     *
     * @param  Collection<int, VirtualServerModel>  $servers
     * @param  list<string>  $ids
     */
    private function assertNoSlugClash(Collection $servers, array $ids, string $ownerKey): void
    {
        $slugs = $servers->pluck('slug')->map(fn (mixed $slug): string => (string) $slug);

        $clashes = VirtualServerModel::query()
            ->where('owner_key', $ownerKey)
            ->whereIn('slug', $slugs->unique()->values()->all())
            ->whereKeyNot($ids)
            ->pluck('slug')
            ->map(fn (mixed $slug): string => (string) $slug)
            ->merge($slugs->duplicates())
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($clashes !== []) {
            throw VirtualServerReassignmentException::slugClash($clashes, $ownerKey);
        }
    }

    /**
     * Once moved, a server may list only unowned agents and the new owner's
     * agents. A pivot row whose agent is gone is a stale entry, not a
     * foreign one, and does not stop the move.
     *
     * @param  list<string>  $ids
     */
    private function assertNoForeignAgents(array $ids, string $ownerKey): void
    {
        $foreign = VirtualAgentModel::query()
            ->whereIn('id', DB::table(Tables::name('virtual_server_agents'))->select('virtual_agent_id')->whereIn('virtual_server_id', $ids))
            ->whereNotIn('owner_key', array_values(array_unique(['', $ownerKey])))
            ->orderBy('slug')
            ->pluck('slug')
            ->map(fn (mixed $slug): string => (string) $slug)
            ->unique()
            ->values()
            ->all();

        if ($foreign !== []) {
            throw VirtualServerReassignmentException::listsAgentsLeftBehind($foreign, $ownerKey);
        }
    }
}
