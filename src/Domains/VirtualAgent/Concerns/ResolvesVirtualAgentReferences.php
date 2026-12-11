<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Tables;

trait ResolvesVirtualAgentReferences
{
    /**
     * The ids of the sub-agents a parent of the given owner names by slug:
     * each slug resolves to the owner's agent first, then to the unowned one,
     * so an owned parent never reaches another owner's agent and an unowned
     * parent (`''`) reaches unowned agents only. One query for the list.
     *
     * @param  list<string>  $slugs
     * @param  string  $ownerKey  the parent's `owner_key`
     * @return list<string>
     */
    private function subAgentIds(array $slugs, string $ownerKey = ''): array
    {
        if ($slugs === []) {
            return [];
        }

        $ids = [];

        $rows = VirtualAgentModel::query()
            ->whereIn('owner_key', array_values(array_unique(['', $ownerKey])))
            ->whereIn('slug', $slugs)
            ->toBase()
            ->get(['id', 'slug', 'owner_key']);

        foreach ($rows as $row) {
            /** @var object{id: int|string, slug: string, owner_key: string} $row */
            if (! isset($ids[$row->slug]) || $row->owner_key !== '') {
                $ids[$row->slug] = (string) $row->id;
            }
        }

        return array_values($ids);
    }

    /**
     * Reject sub-agent selections that would create a cycle back to the agent.
     * The graph is walked breadth-first, one pivot query per level.
     *
     * @param  list<string>  $subAgentIds
     */
    private function assertNoCycles(VirtualAgentModel $agent, array $subAgentIds): void
    {
        $target = (string) $agent->getKey();
        $seen = [];
        $level = array_values(array_unique($subAgentIds));

        while ($level !== []) {
            if (in_array($target, $level, true)) {
                throw ValidationException::withMessages([
                    'sub_agents' => 'The selected sub-agents would create a circular reference.',
                ]);
            }

            foreach ($level as $id) {
                $seen[$id] = true;
            }

            $next = [];

            foreach (DB::table(Tables::name('virtual_agent_sub_agents'))->whereIn('virtual_agent_id', $level)->pluck('sub_agent_id') as $subId) {
                $subId = (string) $subId;

                if (! isset($seen[$subId])) {
                    $next[$subId] = $subId;
                }
            }

            $level = array_values($next);
        }
    }
}
