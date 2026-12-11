<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\DeleteVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ReassignVirtualAgentsAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ReassignVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\VirtualAgentReassignmentException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Owners;

/**
 * Owned virtual agents whose owner row is gone (D-016: there is no cascade
 * on owner deletion). Lists them, and on request deletes them through the
 * delete action or moves them to an existing owner through the reassign
 * action.
 *
 * Owners are checked per owner type that resolves to a model class, a chunk
 * of agents at a time with one owner lookup per chunk. Agents whose owner
 * type resolves to no class (a renamed or removed morph alias, a deleted
 * class) are listed apart as unmapped, never as missing, and are acted on
 * only with `--include-unmapped`.
 */
final class OrphanedVirtualAgentsCommand extends Command
{
    /**
     * The agents read, and owners looked up, per query.
     */
    public const int CHUNK = 500;

    protected $signature = 'cortex:virtual-agents:orphans
        {--delete : Delete the orphaned agents}
        {--reassign-type= : Move the orphaned agents to the owner of this type (with --reassign-id)}
        {--reassign-id= : Move the orphaned agents to the owner of this id (with --reassign-type)}
        {--include-unmapped : Also delete or move agents whose owner type no longer resolves to a model}
        {--force : Act without asking for confirmation}';

    protected $description = 'List, delete or reassign owned virtual agents whose owner no longer exists';

    public function handle(): int
    {
        $delete = (bool) $this->option('delete');
        $type = $this->stringOption('reassign-type');
        $id = $this->stringOption('reassign-id');

        if ($delete && ($type !== null || $id !== null)) {
            $this->components->error('--delete cannot be combined with --reassign-type or --reassign-id. Nothing changed.');

            return self::INVALID;
        }

        if (($type === null) !== ($id === null)) {
            $this->components->error('--reassign-type and --reassign-id must be given together. Nothing changed.');

            return self::INVALID;
        }

        [$orphans, $unmapped] = $this->scan();

        $this->list($orphans, $unmapped);

        if (! $delete && $type === null) {
            return self::SUCCESS;
        }

        $targets = (bool) $this->option('include-unmapped') ? [...$orphans, ...$unmapped] : $orphans;

        if ($delete) {
            return $this->delete($targets);
        }

        return $this->reassign($targets, (string) $type, (string) $id);
    }

    /**
     * Owned agents whose owner row is gone, and owned agents whose owner
     * type resolves to no model class.
     *
     * @return array{0: list<VirtualAgentModel>, 1: list<VirtualAgentModel>}
     */
    private function scan(): array
    {
        $orphans = [];
        $unmapped = [];

        $types = VirtualAgentModel::query()
            ->where('owner_key', '!=', '')
            ->distinct()
            ->orderBy('owner_type')
            ->pluck('owner_type');

        foreach ($types as $type) {
            $type = (string) $type;
            $class = Owners::modelClass($type);
            $agents = VirtualAgentModel::query()->where('owner_key', '!=', '')->where('owner_type', $type);

            if ($class === null) {
                $agents->chunkById(self::CHUNK, function (Collection $chunk) use (&$unmapped): void {
                    foreach ($chunk as $agent) {
                        $unmapped[] = $agent;
                    }
                });

                continue;
            }

            $owner = new $class;

            $agents->chunkById(self::CHUNK, function (Collection $chunk) use ($owner, &$orphans): void {
                $existing = array_flip($this->existingOwnerIds($owner, $chunk->pluck('owner_id')->unique()->values()->all()));

                foreach ($chunk as $agent) {
                    if (! isset($existing[(string) $agent->owner_id])) {
                        $orphans[] = $agent;
                    }
                }
            });
        }

        $order = fn (VirtualAgentModel $a, VirtualAgentModel $b): int => [$a->owner_type, $a->owner_id, $a->slug] <=> [$b->owner_type, $b->owner_id, $b->slug];

        usort($orphans, $order);
        usort($unmapped, $order);

        return [$orphans, $unmapped];
    }

    /**
     * Which of the ids name an owner row, by the owner's key, in one query.
     * Global scopes are left out: a row an owner scope hides still exists.
     *
     * @param  array<int, mixed>  $ids
     * @return list<string>
     */
    private function existingOwnerIds(Model $owner, array $ids): array
    {
        return array_values(array_map(
            fn (mixed $id): string => (string) $id,
            $owner->newQueryWithoutScopes()->whereIn($owner->getQualifiedKeyName(), $ids)->pluck($owner->getKeyName())->all(),
        ));
    }

    /**
     * @param  list<VirtualAgentModel>  $orphans
     * @param  list<VirtualAgentModel>  $unmapped
     */
    private function list(array $orphans, array $unmapped): void
    {
        if ($orphans === []) {
            $this->components->info('No orphaned virtual agents.');
        } else {
            $this->components->warn('Orphaned virtual agents (their owner row is gone): '.count($orphans).'.');
            $this->table(['Slug', 'Owner type', 'Owner id'], $this->rows($orphans));
        }

        if ($unmapped !== []) {
            $this->components->warn('Unmapped owner types (the type no longer resolves to a model, so these are never treated as missing; pass --include-unmapped to act on them): '.count($unmapped).'.');
            $this->table(['Slug', 'Owner type', 'Owner id'], $this->rows($unmapped));
        }

        $this->components->bulletList([
            'Owner ids must not be reused: a new owner with a deleted owner\'s id inherits its virtual agents.',
            'Run this command whenever an owner is deleted: owned virtual agents are not deleted with their owner.',
        ]);
    }

    /**
     * @param  list<VirtualAgentModel>  $agents
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function rows(array $agents): array
    {
        return array_map(fn (VirtualAgentModel $agent): array => [$agent->slug, (string) $agent->owner_type, (string) $agent->owner_id], $agents);
    }

    /**
     * @param  list<VirtualAgentModel>  $targets
     */
    private function delete(array $targets): int
    {
        if ($targets === []) {
            $this->components->info('Nothing to delete.');

            return self::SUCCESS;
        }

        if (! $this->confirmed('Delete '.count($targets).' orphaned virtual agent(s)?')) {
            return self::SUCCESS;
        }

        $action = app(DeleteVirtualAgentAction::class);

        foreach ($targets as $agent) {
            $action->execute($agent);
        }

        $this->components->info('Deleted '.count($targets).' virtual agent(s).');

        return self::SUCCESS;
    }

    /**
     * @param  list<VirtualAgentModel>  $targets
     */
    private function reassign(array $targets, string $type, string $id): int
    {
        $owner = Owners::find($type, $id);

        if ($owner === null) {
            $this->components->error("The target owner [{$type}:{$id}] does not exist. Nothing changed.");

            return self::FAILURE;
        }

        if ($targets === []) {
            $this->components->info('Nothing to reassign.');

            return self::SUCCESS;
        }

        if (! $this->confirmed('Reassign '.count($targets)." orphaned virtual agent(s) to {$type}:{$id}?")) {
            return self::SUCCESS;
        }

        $data = new ReassignVirtualAgentsData(agentIds: array_map(fn (VirtualAgentModel $agent): string => (string) $agent->getKey(), $targets));

        try {
            $moved = app(ReassignVirtualAgentsAction::class)->execute($data, $owner);
        } catch (VirtualAgentReassignmentException $exception) {
            $this->components->error($exception->getMessage().' Nothing changed.');

            return self::FAILURE;
        }

        $this->components->info('Reassigned '.count($moved)." virtual agent(s) to {$type}:{$id}.");

        return self::SUCCESS;
    }

    /**
     * Whether to go ahead: always with `--force`, else when the question is
     * answered yes. A no changes nothing and is not a failure.
     */
    private function confirmed(string $question): bool
    {
        if ((bool) $this->option('force') || $this->confirm($question)) {
            return true;
        }

        $this->components->info('Nothing changed.');

        return false;
    }

    /**
     * An option's value, or null when it was not given or left empty.
     */
    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
