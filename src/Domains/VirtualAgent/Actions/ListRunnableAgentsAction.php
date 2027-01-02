<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Actions;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ScopesVirtualAgentsToOwners;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListRunnableAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\RunnableAgentsListedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\RunnableAgentsListingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\RunnableAgentsListingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ListRunnableAgentsAction extends Action
{
    use ScopesVirtualAgentsToOwners;

    public function __construct(private readonly AgentRegistry $agents) {}

    /**
     * List every agent the caller may run: virtual agents ordered by name,
     * then registered concrete agents ordered by name, each kept only when
     * the caller passes `run` on it.
     *
     * Without an owner, the virtual agents listed are the unowned ones. With
     * `$owner`, they are that owner's, and with `$filters->allOwners` every
     * owner's and the unowned ones: the caller has already been allowed to
     * list them (`viewAnyOwned` on the owner, or the global
     * `cortex.virtual-agents.view` ability), so they are listed without a
     * check each, and the number of authorization checks does not grow with
     * them (AC 16). `run` is still checked when one is run, so a host policy
     * that refuses `run` on some of them lists agents the run then refuses.
     * An owned entry carries its `owner_type` and `owner_id`.
     *
     * @return list<array{type: string, key: string, name: string, owner_type?: string, owner_id?: string}>
     */
    protected function handle(?Authenticatable $user = null, ?Model $owner = null, ListRunnableAgentsData $filters = new ListRunnableAgentsData): array
    {
        RunnableAgentsListingActionEvent::dispatch($user);

        try {
            $result = $this->perform(Gate::forUser($user), $owner, $filters);
        } catch (Throwable $exception) {
            RunnableAgentsListingFailedActionEvent::dispatch($exception, $user);

            throw $exception;
        }

        RunnableAgentsListedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * @return list<array{type: string, key: string, name: string, owner_type?: string, owner_id?: string}>
     */
    private function perform(GateContract $gate, ?Model $owner, ListRunnableAgentsData $filters): array
    {
        return [...$this->virtualAgents($gate, $owner, $filters), ...$this->concreteAgents($gate)];
    }

    /**
     * Ordered by name, then slug and owner, as names and slugs repeat
     * across owners.
     *
     * @return list<array{type: string, key: string, name: string, owner_type?: string, owner_id?: string}>
     */
    private function virtualAgents(GateContract $gate, ?Model $owner, ListRunnableAgentsData $filters): array
    {
        $listed = $owner !== null || $filters->allOwners;

        return array_values($this->scopeToOwners(VirtualAgentModel::query(), $owner, $filters->allOwners, $filters->ownerType)
            ->orderBy('name')
            ->orderBy('slug')
            ->orderBy('owner_key')
            ->get()
            ->filter(fn (VirtualAgentModel $agent): bool => $listed || $gate->allows('run', $agent))
            ->map(fn (VirtualAgentModel $agent): array => [
                'type' => 'virtual_agent',
                'key' => (string) $agent->slug,
                'name' => (string) $agent->name,
                ...$this->ownerReference($agent),
            ])
            ->all());
    }

    /**
     * Each registered concrete agent is checked against its saved override,
     * all fetched in one query, or an unsaved one when it has none.
     *
     * @return list<array{type: string, key: string, name: string}>
     */
    private function concreteAgents(GateContract $gate): array
    {
        $names = $this->agents->names();
        sort($names, SORT_STRING);

        if ($names === []) {
            return [];
        }

        $overrides = ConcreteAgentOverrideModel::query()->whereIn('agent', $names)->get()->keyBy('agent');

        return array_values(array_map(
            fn (string $name): array => ['type' => 'concrete_agent', 'key' => $name, 'name' => $name],
            array_filter(
                $names,
                fn (string $name): bool => $gate->allows('run', $overrides->get($name) ?? new ConcreteAgentOverrideModel(['agent' => $name])),
            ),
        ));
    }
}
