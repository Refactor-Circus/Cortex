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
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ReassignVirtualServersAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ReassignVirtualServersData;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\VirtualServerReassignmentException;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\Owners;

/**
 * Owned virtual agents and virtual servers whose owner row is gone (D-016:
 * there is no cascade on owner deletion). Lists them, and on request deletes
 * them through their delete action or moves them to an existing owner
 * through their reassign action.
 *
 * Agents are the default section; `--servers` asks for servers instead, and
 * `--agents --servers` for both, as separate sections (AC 17). Every section
 * is listed before any acts; agents act first, so servers can follow their
 * agents to the same owner, and a failing section stops the run before the
 * next one changes anything.
 *
 * Owners are checked per owner type that resolves to a model class, a chunk
 * of records at a time with one owner lookup per chunk. Records whose owner
 * type resolves to no class (a renamed or removed morph alias, a deleted
 * class) are listed apart as unmapped, never as missing, and are acted on
 * only with `--include-unmapped`.
 */
final class OrphanedVirtualAgentsCommand extends Command
{
    /**
     * The records read, and owners looked up, per query.
     */
    public const int CHUNK = 500;

    private const string AGENTS = 'agents';

    private const string SERVERS = 'servers';

    protected $signature = 'cortex:virtual-agents:orphans
        {--agents : Act on orphaned virtual agents (the default without --servers)}
        {--servers : Act on orphaned virtual servers (with --agents, on both)}
        {--delete : Delete the orphaned records}
        {--reassign-type= : Move the orphaned records to the owner of this type (with --reassign-id)}
        {--reassign-id= : Move the orphaned records to the owner of this id (with --reassign-type)}
        {--include-unmapped : Also delete or move records whose owner type no longer resolves to a model}
        {--force : Act without asking for confirmation}';

    protected $description = 'List, delete or reassign owned virtual agents and virtual servers whose owner no longer exists';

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

        $sections = $this->sections();

        /** @var array<string, array{0: list<VirtualAgentModel|VirtualServerModel>, 1: list<VirtualAgentModel|VirtualServerModel>}> $found */
        $found = [];

        foreach ($sections as $section) {
            $found[$section] = $this->scan($section);

            $this->list($section, ...$found[$section]);
        }

        $this->notes($sections);

        if (! $delete && $type === null) {
            return self::SUCCESS;
        }

        foreach ($found as $section => [$orphans, $unmapped]) {
            $targets = (bool) $this->option('include-unmapped') ? [...$orphans, ...$unmapped] : $orphans;

            $code = $delete ? $this->delete($section, $targets) : $this->reassign($section, $targets, (string) $type, (string) $id);

            if ($code !== self::SUCCESS) {
                return $code;
            }
        }

        return self::SUCCESS;
    }

    /**
     * The sections asked for, agents first.
     *
     * @return list<string>
     */
    private function sections(): array
    {
        $servers = (bool) $this->option('servers');
        $agents = (bool) $this->option('agents') || ! $servers;

        return array_values(array_filter([$agents ? self::AGENTS : null, $servers ? self::SERVERS : null]));
    }

    /**
     * Owned records of the section whose owner row is gone, and owned
     * records whose owner type resolves to no model class.
     *
     * @return array{0: list<VirtualAgentModel|VirtualServerModel>, 1: list<VirtualAgentModel|VirtualServerModel>}
     */
    private function scan(string $section): array
    {
        $model = $section === self::SERVERS ? VirtualServerModel::class : VirtualAgentModel::class;
        $orphans = [];
        $unmapped = [];

        $types = $model::query()
            ->where('owner_key', '!=', '')
            ->distinct()
            ->orderBy('owner_type')
            ->pluck('owner_type');

        foreach ($types as $type) {
            $type = (string) $type;
            $class = Owners::modelClass($type);
            $records = $model::query()->where('owner_key', '!=', '')->where('owner_type', $type);

            if ($class === null) {
                $records->chunkById(self::CHUNK, function (Collection $chunk) use (&$unmapped): void {
                    foreach ($chunk as $record) {
                        $unmapped[] = $record;
                    }
                });

                continue;
            }

            $owner = new $class;

            $records->chunkById(self::CHUNK, function (Collection $chunk) use ($owner, &$orphans): void {
                $existing = array_flip($this->existingOwnerIds($owner, $chunk->pluck('owner_id')->unique()->values()->all()));

                foreach ($chunk as $record) {
                    if (! isset($existing[(string) $record->owner_id])) {
                        $orphans[] = $record;
                    }
                }
            });
        }

        $order = fn (VirtualAgentModel|VirtualServerModel $a, VirtualAgentModel|VirtualServerModel $b): int => [$a->owner_type, $a->owner_id, $a->slug] <=> [$b->owner_type, $b->owner_id, $b->slug];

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
     * @param  list<VirtualAgentModel|VirtualServerModel>  $orphans
     * @param  list<VirtualAgentModel|VirtualServerModel>  $unmapped
     */
    private function list(string $section, array $orphans, array $unmapped): void
    {
        $noun = $this->noun($section);

        if ($orphans === []) {
            $this->components->info("No orphaned {$noun}s.");
        } else {
            $this->components->warn("Orphaned {$noun}s (their owner row is gone): ".count($orphans).'.');
            $this->table(['Slug', 'Owner type', 'Owner id'], $this->rows($orphans));
        }

        if ($unmapped !== []) {
            $kind = $section === self::AGENTS ? '' : " of {$noun}s";

            $this->components->warn("Unmapped owner types{$kind} (the type no longer resolves to a model, so these are never treated as missing; pass --include-unmapped to act on them): ".count($unmapped).'.');
            $this->table(['Slug', 'Owner type', 'Owner id'], $this->rows($unmapped));
        }
    }

    /**
     * The notes every run prints, naming the kinds it listed.
     *
     * @param  list<string>  $sections
     */
    private function notes(array $sections): void
    {
        $kinds = implode(' and ', array_map(fn (string $section): string => $this->noun($section).'s', $sections));

        $this->components->bulletList([
            "Owner ids must not be reused: a new owner with a deleted owner's id inherits its {$kinds}.",
            "Run this command whenever an owner is deleted: owned {$kinds} are not deleted with their owner.",
        ]);
    }

    /**
     * @param  list<VirtualAgentModel|VirtualServerModel>  $records
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function rows(array $records): array
    {
        return array_map(fn (VirtualAgentModel|VirtualServerModel $record): array => [$record->slug, (string) $record->owner_type, (string) $record->owner_id], $records);
    }

    /**
     * @param  list<VirtualAgentModel|VirtualServerModel>  $targets
     */
    private function delete(string $section, array $targets): int
    {
        $noun = $this->noun($section);

        if ($targets === []) {
            $this->components->info('Nothing to delete.');

            return self::SUCCESS;
        }

        if (! $this->confirmed('Delete '.count($targets)." orphaned {$noun}(s)?")) {
            return self::SUCCESS;
        }

        foreach ($targets as $record) {
            if ($record instanceof VirtualServerModel) {
                app(DeleteVirtualServerAction::class)->execute($record);
            } else {
                app(DeleteVirtualAgentAction::class)->execute($record);
            }
        }

        $this->components->info('Deleted '.count($targets)." {$noun}(s).");

        return self::SUCCESS;
    }

    /**
     * @param  list<VirtualAgentModel|VirtualServerModel>  $targets
     */
    private function reassign(string $section, array $targets, string $type, string $id): int
    {
        $noun = $this->noun($section);
        $owner = Owners::find($type, $id);

        if ($owner === null) {
            $this->components->error("The target owner [{$type}:{$id}] does not exist. Nothing changed.");

            return self::FAILURE;
        }

        if ($targets === []) {
            $this->components->info('Nothing to reassign.');

            return self::SUCCESS;
        }

        if (! $this->confirmed('Reassign '.count($targets)." orphaned {$noun}(s) to {$type}:{$id}?")) {
            return self::SUCCESS;
        }

        $ids = array_map(fn (VirtualAgentModel|VirtualServerModel $record): string => (string) $record->getKey(), $targets);

        try {
            $moved = $section === self::SERVERS
                ? app(ReassignVirtualServersAction::class)->execute(new ReassignVirtualServersData(serverIds: $ids), $owner)
                : app(ReassignVirtualAgentsAction::class)->execute(new ReassignVirtualAgentsData(agentIds: $ids), $owner);
        } catch (VirtualAgentReassignmentException|VirtualServerReassignmentException $exception) {
            $this->components->error($exception->getMessage().' Nothing changed.');

            return self::FAILURE;
        }

        $this->components->info('Reassigned '.count($moved)." {$noun}(s) to {$type}:{$id}.");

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
     * The section's record kind, singular.
     */
    private function noun(string $section): string
    {
        return $section === self::SERVERS ? 'virtual server' : 'virtual agent';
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
