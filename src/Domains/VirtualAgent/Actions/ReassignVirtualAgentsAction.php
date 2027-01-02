<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ReassignVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsReassignedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsReassigningActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsReassigningFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\VirtualAgentReassignmentException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Move virtual agents to an existing owner (the orphans command's reassign,
 * AC 21). Before changing anything it refuses, with a
 * VirtualAgentReassignmentException, a slug the owner would hold twice, a
 * sub-agent link that would cross owners in either direction (an agent left
 * behind using a moved one, or a moved one using an owned agent left behind)
 * and an agent of the owner shadowing an unowned sub-agent one of the
 * owner's agents uses (AC 11). Moved agents keep their versions and their
 * links to each other and to unowned agents. The prompt cache is forgotten
 * under the old and the new owner key once the move commits.
 */
final class ReassignVirtualAgentsAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    /**
     * @return Collection<int, VirtualAgentModel>
     */
    protected function handle(ReassignVirtualAgentsData $data, Model $owner): Collection
    {
        VirtualAgentsReassigningActionEvent::dispatch($data, $owner);

        try {
            $agents = $this->perform($data, $owner);
        } catch (Throwable $exception) {
            VirtualAgentsReassigningFailedActionEvent::dispatch($exception, $data, $owner);

            throw $exception;
        }

        VirtualAgentsReassignedActionEvent::dispatch($agents, $owner);

        return $agents;
    }

    /**
     * @return Collection<int, VirtualAgentModel>
     */
    private function perform(ReassignVirtualAgentsData $data, Model $owner): Collection
    {
        return DB::transaction(function () use ($data, $owner): Collection {
            $ids = array_values(array_unique($data->agentIds));
            $agents = VirtualAgentModel::query()->whereKey($ids)->orderBy('slug')->get();
            $ownerKey = Owners::keyFor($owner);

            $missing = array_values(array_diff($ids, $agents->map(fn (VirtualAgentModel $agent): string => (string) $agent->getKey())->all()));

            if ($missing !== []) {
                throw VirtualAgentReassignmentException::agentsMissing($missing);
            }

            $this->assertNoSlugClash($agents, $ids, $ownerKey);
            $this->assertNoLinksLeftBehind($ids, $ownerKey);
            $this->assertNoShadowing($agents, $ids, $ownerKey);

            /** @var int|string $ownerId */
            $ownerId = $owner->getKey();

            /** @var list<array{owner_key: string, id: string}> $keys */
            $keys = [];

            foreach ($agents as $agent) {
                $keys[] = ['owner_key' => $agent->owner_key, 'id' => (string) $agent->getKey()];

                // The owner is not fillable: the saving hook recomputes owner_key.
                $agent->owner_type = $owner->getMorphClass();
                $agent->owner_id = (string) $ownerId;
                $agent->save();

                $keys[] = ['owner_key' => $agent->owner_key, 'id' => (string) $agent->getKey()];
            }

            DB::afterCommit(fn () => $this->cache->forget(...array_map(fn (array $key): string => $this->cache->virtualAgentKey($key['owner_key'], $key['id']), $keys)));

            return $agents;
        });
    }

    /**
     * No slug may be held twice by the owner: not by a moved agent and an
     * agent the owner already has, nor by two moved agents.
     *
     * @param  Collection<int, VirtualAgentModel>  $agents
     * @param  list<string>  $ids
     */
    private function assertNoSlugClash(Collection $agents, array $ids, string $ownerKey): void
    {
        $slugs = $agents->pluck('slug')->map(fn (mixed $slug): string => (string) $slug);

        $clashes = VirtualAgentModel::query()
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
            throw VirtualAgentReassignmentException::slugClash($clashes, $ownerKey);
        }
    }

    /**
     * No sub-agent link may cross owners once the agents move: no agent that
     * stays behind may use a moved one, and a moved one may use only moved
     * agents, unowned agents and the new owner's agents.
     *
     * @param  list<string>  $ids
     */
    private function assertNoLinksLeftBehind(array $ids, string $ownerKey): void
    {
        $links = DB::table(Tables::name('virtual_agent_sub_agents'));

        $referrers = VirtualAgentModel::query()
            ->whereIn('id', (clone $links)->select('virtual_agent_id')->whereIn('sub_agent_id', $ids))
            ->whereKeyNot($ids)
            ->orderBy('slug')
            ->pluck('slug')
            ->map(fn (mixed $slug): string => (string) $slug)
            ->unique()
            ->values()
            ->all();

        if ($referrers !== []) {
            throw VirtualAgentReassignmentException::usedByAgentsLeftBehind($referrers);
        }

        $foreign = VirtualAgentModel::query()
            ->whereIn('id', (clone $links)->select('sub_agent_id')->whereIn('virtual_agent_id', $ids))
            ->whereKeyNot($ids)
            ->whereNotIn('owner_key', array_values(array_unique(['', $ownerKey])))
            ->orderBy('slug')
            ->pluck('slug')
            ->map(fn (mixed $slug): string => (string) $slug)
            ->unique()
            ->values()
            ->all();

        if ($foreign !== []) {
            throw VirtualAgentReassignmentException::usesAgentsLeftBehind($foreign);
        }
    }

    /**
     * Once the agents move, no agent of the owner may have the slug of an
     * unowned agent one of the owner's agents uses (AC 11): neither a moved
     * agent taking the slug of an unowned agent the owner's agents use, nor
     * a moved agent using an unowned agent whose slug the owner holds.
     *
     * @param  Collection<int, VirtualAgentModel>  $agents
     * @param  list<string>  $ids
     */
    private function assertNoShadowing(Collection $agents, array $ids, string $ownerKey): void
    {
        if ($ownerKey === '') {
            return;
        }

        $links = DB::table(Tables::name('virtual_agent_sub_agents'));
        $movedSlugs = $agents->pluck('slug')->map(fn (mixed $slug): string => (string) $slug)->unique()->values()->all();
        $ownersAgents = VirtualAgentModel::query()->select('id')->where('owner_key', $ownerKey)->whereKeyNot($ids);

        $ownersSlugs = VirtualAgentModel::query()->where('owner_key', $ownerKey)->whereKeyNot($ids)->pluck('slug')->map(fn (mixed $slug): string => (string) $slug)->all();

        // Unowned agents the moved agents use, whose slug a moved agent or
        // one of the owner's agents holds.
        $usedByMoved = VirtualAgentModel::query()
            ->where('owner_key', '')
            ->whereIn('id', (clone $links)->select('sub_agent_id')->whereIn('virtual_agent_id', $ids))
            ->whereIn('slug', array_values(array_unique([...$movedSlugs, ...$ownersSlugs])))
            ->pluck('slug');

        // Unowned agents the owner's agents use, whose slug a moved agent holds.
        $usedByOwner = VirtualAgentModel::query()
            ->where('owner_key', '')
            ->whereIn('slug', $movedSlugs)
            ->whereIn('id', (clone $links)->select('sub_agent_id')->whereIn('virtual_agent_id', $ownersAgents))
            ->pluck('slug');

        $shadowed = $usedByMoved->merge($usedByOwner)->map(fn (mixed $slug): string => (string) $slug)->unique()->sort()->values()->all();

        if ($shadowed !== []) {
            throw VirtualAgentReassignmentException::shadowing($shadowed, $ownerKey);
        }
    }
}
