<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ReassignVirtualAgentsAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Console\OrphanedVirtualAgentsCommand;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ReassignVirtualAgentsData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsReassignedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentsReassigningActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\VirtualAgentReassignmentException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;

/*
 * `cortex:virtual-agents:orphans` (AC 21, D-016, D-024): lists owned agents
 * whose owner row is gone, reports agents whose owner type no longer
 * resolves separately (never as missing), and deletes or reassigns the
 * orphans on request. Reassigning validates slug clashes, sub-agent
 * references in both directions and shadowing before it changes anything.
 */

beforeEach(function (): void {
    $this->morphMapBefore = Relation::$morphMap;
});

afterEach(function (): void {
    Relation::$morphMap = $this->morphMapBefore;

    // The suite rolls the migrations back after each test, and the owner
    // migration's down() refuses a slug two owners share.
    DB::table(Tables::name('virtual_agents'))->where('owner_key', '!=', '')->delete();
});

function orphansOwner(string $slug): OwnerModel
{
    return OwnerModel::query()->create(['name' => ucfirst($slug), 'slug' => $slug]);
}

/**
 * An owner whose row is gone: the agents it owned are orphans.
 */
function orphansDeadOwner(string $slug): OwnerModel
{
    $owner = orphansOwner($slug);
    $owner->delete();

    return $owner;
}

function orphansAgent(?OwnerModel $owner, string $slug): VirtualAgentModel
{
    $factory = VirtualAgentModel::factory()->published('You are '.$slug.'.');

    return ($owner === null ? $factory : $factory->ownedBy($owner))->create(['slug' => $slug]);
}

/**
 * An agent stored under an owner type that resolves to no model class (a
 * removed morph alias, a deleted class).
 */
function orphansUnmappedAgent(string $type, string $id, string $slug): VirtualAgentModel
{
    return VirtualAgentModel::factory()->published()->state(['owner_type' => $type, 'owner_id' => $id])->create(['slug' => $slug]);
}

/**
 * Run the command without a terminal: confirmation questions answer their
 * default (no), so acting needs `--force`.
 *
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: string}
 */
function orphansRun(array $options = []): array
{
    $code = Artisan::call('cortex:virtual-agents:orphans', $options);

    return [$code, Artisan::output()];
}

/**
 * Every virtual agent row as it is stored, to prove a refused run changed
 * nothing.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function orphansSnapshot(): array
{
    return [
        'agents' => DB::table(Tables::name('virtual_agents'))->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'versions' => DB::table(Tables::name('virtual_agent_versions'))->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'sub_agents' => DB::table(Tables::name('virtual_agent_sub_agents'))->orderBy('virtual_agent_id')->orderBy('sub_agent_id')->get()->map(fn (object $row): array => (array) $row)->all(),
    ];
}

/**
 * @return array{'--reassign-type': string, '--reassign-id': string}
 */
function orphansTarget(OwnerModel $owner): array
{
    return ['--reassign-type' => $owner->getMorphClass(), '--reassign-id' => (string) $owner->getKey()];
}

describe('listing', function (): void {
    it('lists owned agents whose owner row is gone, by slug, owner type and owner id, and exits 0', function (): void {
        $live = orphansOwner('live');
        $dead = orphansDeadOwner('dead');

        orphansAgent($live, 'kept');
        orphansAgent(null, 'shared');
        orphansAgent($dead, 'reviewer');
        orphansAgent($dead, 'writer');

        [$code, $output] = orphansRun();

        expect($code)->toBe(0)
            ->and($output)->toContain('reviewer')
            ->and($output)->toContain('writer')
            ->and($output)->toContain(OwnerModel::class)
            ->and($output)->toContain((string) $dead->getKey())
            ->and($output)->not->toContain('kept')
            ->and($output)->not->toContain('shared')
            ->and($output)->not->toContain((string) $live->getKey())
            // The notes every run prints.
            ->and($output)->toContain('Owner ids must not be reused')
            ->and($output)->toContain('Run this command whenever an owner is deleted');

        // Listing changes nothing.
        expect(VirtualAgentModel::query()->count())->toBe(4);
    });

    it('says so and exits 0 when there is nothing to list', function (): void {
        orphansAgent(orphansOwner('live'), 'kept');

        [$code, $output] = orphansRun();

        expect($code)->toBe(0)
            ->and($output)->toContain('No orphaned virtual agents.')
            ->and($output)->not->toContain('kept');
    });

    it('lists agents whose owner type no longer resolves separately, never as missing', function (): void {
        Relation::morphMap(['workspace' => OwnerModel::class]);

        $dead = orphansDeadOwner('dead');
        $retired = orphansDeadOwner('retired');

        orphansAgent($dead, 'orphan-agent');
        orphansAgent($retired, 'alias-agent');
        orphansUnmappedAgent('App\\Models\\Gone', '7', 'class-agent');

        // The host renames its alias: rows stored under `workspace` no longer resolve.
        Relation::$morphMap = $this->morphMapBefore;
        Relation::morphMap(['team' => OwnerModel::class]);

        // The orphan stored under the old alias is moved to the new one.
        VirtualAgentModel::query()->where('slug', 'orphan-agent')->sole()->forceFill(['owner_type' => 'team'])->save();

        [$code, $output] = orphansRun();

        $heading = strpos($output, 'Unmapped owner types');

        expect($code)->toBe(0)
            ->and($heading)->toBeInt()
            ->and(strpos($output, 'orphan-agent'))->toBeLessThan($heading)
            ->and(strpos($output, 'alias-agent'))->toBeGreaterThan($heading)
            ->and(strpos($output, 'class-agent'))->toBeGreaterThan($heading)
            ->and(substr($output, (int) $heading))->not->toContain('orphan-agent')
            ->and(substr($output, 0, (int) $heading))->not->toContain('alias-agent')
            ->and(substr($output, (int) $heading))->toContain('workspace')
            ->and(substr($output, (int) $heading))->toContain('App\\Models\\Gone');
    });

    it('checks owners per resolvable type with chunked queries, not one query per agent', function (int $agents): void {
        $live = orphansOwner('live');
        $dead = orphansDeadOwner('dead');

        for ($i = 0; $i < $agents; $i++) {
            orphansAgent($i % 2 === 0 ? $dead : $live, 'agent-'.$i);
            orphansUnmappedAgent('retired-type', (string) $i, 'unmapped-'.$i);
        }

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        [$code] = orphansRun();

        expect($code)->toBe(0);

        // One query for the owner types, then per type one query per chunk
        // of agents and, for a resolvable type, one owner lookup per chunk.
        expect($queries)->toBeLessThanOrEqual(6);
    })->with([[2], [40]]);

    it('makes the same number of queries for few and many agents within one chunk', function (): void {
        $count = function (int $agents): int {
            DB::table(Tables::name('virtual_agents'))->delete();
            OwnerModel::query()->delete();

            $live = orphansOwner('live-'.$agents);
            $dead = orphansDeadOwner('dead-'.$agents);

            for ($i = 0; $i < $agents; $i++) {
                orphansAgent($i % 2 === 0 ? $dead : $live, 'agent-'.$i);
                orphansUnmappedAgent('retired-type', (string) $i, 'unmapped-'.$i);
            }

            $queries = 0;
            $counting = true;
            DB::listen(function () use (&$queries, &$counting): void {
                if ($counting) {
                    $queries++;
                }
            });

            orphansRun();

            $counting = false;

            return $queries;
        };

        expect($count(2))->toBe($count(40))
            ->and(OrphanedVirtualAgentsCommand::CHUNK)->toBeGreaterThan(40);
    });
});

describe('--delete', function (): void {
    it('deletes the orphans through the delete action, with its events, audit entries and versions removed', function (): void {
        $live = orphansOwner('live');
        $dead = orphansDeadOwner('dead');

        $kept = orphansAgent($live, 'kept');
        $shared = orphansAgent(null, 'shared');
        $first = orphansAgent($dead, 'reviewer');
        $second = orphansAgent($dead, 'writer');

        $deleted = [];
        Event::listen(VirtualAgentDeletedActionEvent::class, function (VirtualAgentDeletedActionEvent $event) use (&$deleted): void {
            $deleted[] = $event->agent->slug;
        });

        [$code, $output] = orphansRun(['--delete' => true, '--force' => true]);

        sort($deleted);

        expect($code)->toBe(0)
            ->and($output)->toContain('Deleted 2')
            ->and($deleted)->toBe(['reviewer', 'writer'])
            ->and(VirtualAgentModel::query()->whereKey([$first->getKey(), $second->getKey()])->exists())->toBeFalse()
            ->and(VirtualAgentVersionModel::query()->whereIn('virtual_agent_id', [$first->getKey(), $second->getKey()])->exists())->toBeFalse()
            ->and(VirtualAgentModel::query()->whereKey([$kept->getKey(), $shared->getKey()])->count())->toBe(2)
            ->and(AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent.deleted')->count())->toBe(2);
    });

    it('leaves agents of an unmapped owner type untouched', function (): void {
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $unmapped = orphansUnmappedAgent('retired-type', '3', 'legacy');

        [$code, $output] = orphansRun(['--delete' => true, '--force' => true]);

        expect($code)->toBe(0)
            ->and($output)->toContain('--include-unmapped')
            ->and(VirtualAgentModel::query()->whereKey($orphan->getKey())->exists())->toBeFalse()
            ->and(VirtualAgentModel::query()->whereKey($unmapped->getKey())->exists())->toBeTrue();
    });

    it('deletes agents of an unmapped owner type too with --include-unmapped', function (): void {
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $unmapped = orphansUnmappedAgent('retired-type', '3', 'legacy');
        $kept = orphansAgent(orphansOwner('live'), 'kept');

        [$code] = orphansRun(['--delete' => true, '--include-unmapped' => true, '--force' => true]);

        expect($code)->toBe(0)
            ->and(VirtualAgentModel::query()->whereKey([$orphan->getKey(), $unmapped->getKey()])->exists())->toBeFalse()
            ->and(VirtualAgentModel::query()->whereKey($kept->getKey())->exists())->toBeTrue();
    });

    it('exits 0 with nothing to delete', function (): void {
        orphansAgent(orphansOwner('live'), 'kept');

        [$code, $output] = orphansRun(['--delete' => true, '--force' => true]);

        expect($code)->toBe(0)
            ->and($output)->toContain('Nothing to delete.')
            ->and(VirtualAgentModel::query()->count())->toBe(1);
    });

    it('asks first, and answering no changes nothing and exits 0', function (): void {
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $before = orphansSnapshot();

        $this->artisan('cortex:virtual-agents:orphans', ['--delete' => true])
            ->expectsConfirmation('Delete 1 orphaned virtual agent(s)?', 'no')
            ->expectsOutputToContain('Nothing changed.')
            ->assertExitCode(0);

        expect(orphansSnapshot())->toBe($before);
    });

    it('deletes after the question is answered yes', function (): void {
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');

        $this->artisan('cortex:virtual-agents:orphans', ['--delete' => true])
            ->expectsConfirmation('Delete 1 orphaned virtual agent(s)?', 'yes')
            ->assertExitCode(0);

        expect(VirtualAgentModel::query()->count())->toBe(0);
    });
});

describe('reassigning', function (): void {
    it('moves the orphans to an existing owner through the reassign action', function (): void {
        $live = orphansOwner('live');
        $target = orphansOwner('target');
        $dead = orphansDeadOwner('dead');

        $kept = orphansAgent($live, 'kept');
        $first = orphansAgent($dead, 'reviewer');
        $second = orphansAgent($dead, 'writer');
        $unmapped = orphansUnmappedAgent('retired-type', '3', 'legacy');

        $events = [];
        Event::listen(VirtualAgentsReassigningActionEvent::class, function () use (&$events): void {
            $events[] = 'reassigning';
        });
        Event::listen(VirtualAgentsReassignedActionEvent::class, function (VirtualAgentsReassignedActionEvent $event) use (&$events): void {
            $events[] = 'reassigned:'.$event->agents->count();
        });

        [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

        expect($code)->toBe(0)
            ->and($output)->toContain('Reassigned 2')
            ->and($events)->toBe(['reassigning', 'reassigned:2'])
            ->and($first->fresh()?->owner_key)->toBe(OwnerModel::class.':'.$target->getKey())
            ->and($second->fresh()?->owner_id)->toBe((string) $target->getKey())
            ->and($kept->fresh()?->owner_key)->toBe(OwnerModel::class.':'.$live->getKey())
            ->and($unmapped->fresh()?->owner_type)->toBe('retired-type');

        // Moved agents are the target owner's now: no longer orphans.
        [, $after] = orphansRun();

        expect($after)->toContain('No orphaned virtual agents.');
    });

    it('accepts the target owner by its morph alias', function (): void {
        Relation::morphMap(['workspace' => OwnerModel::class]);

        $target = orphansOwner('target');
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');

        [$code] = orphansRun(['--reassign-type' => 'workspace', '--reassign-id' => (string) $target->getKey(), '--force' => true]);

        expect($code)->toBe(0)
            ->and($orphan->fresh()?->owner_key)->toBe('workspace:'.$target->getKey());
    });

    it('moves agents of an unmapped owner type too with --include-unmapped', function (): void {
        $target = orphansOwner('target');
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $unmapped = orphansUnmappedAgent('retired-type', '3', 'legacy');

        [$code] = orphansRun([...orphansTarget($target), '--include-unmapped' => true, '--force' => true]);

        expect($code)->toBe(0)
            ->and($orphan->fresh()?->owner_id)->toBe((string) $target->getKey())
            ->and($unmapped->fresh()?->owner_type)->toBe(OwnerModel::class)
            ->and($unmapped->fresh()?->owner_id)->toBe((string) $target->getKey());
    });

    it('invalidates the old and the new publication cache keys', function (): void {
        $target = orphansOwner('target');
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $cache = app(PublicationCache::class);

        // Warm the old key with a run's prompt lookup, and plant a stale
        // prompt under the key the agent will have.
        app(AgentFactory::class)->make($orphan->fresh(['publishedVersion', 'subAgents']) ?? $orphan)->instructions();

        $oldKey = $cache->virtualAgentKey($orphan->owner_key, (string) $orphan->getKey());
        $newKey = $cache->virtualAgentKey(OwnerModel::class.':'.$target->getKey(), (string) $orphan->getKey());
        Cache::store('array')->forever($newKey, 'Stale prompt.');

        expect(Cache::store('array')->has($oldKey))->toBeTrue();

        [$code] = orphansRun([...orphansTarget($target), '--force' => true]);

        expect($code)->toBe(0)
            ->and(Cache::store('array')->has($oldKey))->toBeFalse()
            ->and(Cache::store('array')->has($newKey))->toBeFalse();
    });

    it('asks first, and answering no changes nothing and exits 0', function (): void {
        $target = orphansOwner('target');
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $before = orphansSnapshot();

        $this->artisan('cortex:virtual-agents:orphans', orphansTarget($target))
            ->expectsConfirmation('Reassign 1 orphaned virtual agent(s) to '.OwnerModel::class.':'.$target->getKey().'?', 'no')
            ->expectsOutputToContain('Nothing changed.')
            ->assertExitCode(0);

        expect(orphansSnapshot())->toBe($before);
    });

    it('exits 0 with nothing to reassign', function (): void {
        $target = orphansOwner('target');

        [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

        expect($code)->toBe(0)
            ->and($output)->toContain('Nothing to reassign.');
    });

    it('fails, changing nothing, when the target owner does not exist', function (): void {
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $gone = orphansDeadOwner('gone');
        $before = orphansSnapshot();

        [$code, $output] = orphansRun([...orphansTarget($gone), '--force' => true]);

        expect($code)->not->toBe(0)
            ->and($output)->toContain('target owner')
            ->and($output)->toContain('does not exist')
            ->and(orphansSnapshot())->toBe($before);

        [$code, $output] = orphansRun(['--reassign-type' => 'not-a-type', '--reassign-id' => '1', '--force' => true]);

        expect($code)->not->toBe(0)
            ->and($output)->toContain('does not exist')
            ->and(orphansSnapshot())->toBe($before);
    });

    describe('refused, changing nothing', function (): void {
        it('refuses a slug the target owner already has', function (): void {
            $target = orphansOwner('target');
            orphansAgent($target, 'reviewer');
            orphansAgent(orphansDeadOwner('dead'), 'reviewer');
            orphansAgent(orphansDeadOwner('other-dead'), 'writer');
            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('slug')
                ->and($output)->toContain('reviewer')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });

        it('refuses two moved agents sharing a slug', function (): void {
            $target = orphansOwner('target');
            orphansAgent(orphansDeadOwner('dead'), 'reviewer');
            orphansAgent(orphansDeadOwner('other-dead'), 'reviewer');
            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('reviewer')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });

        it('refuses when an agent left behind uses a moved agent', function (): void {
            $target = orphansOwner('target');
            $orphan = orphansAgent(orphansDeadOwner('dead'), 'helper');

            // A link written past the API: another owner's agent uses the orphan.
            orphansAgent(orphansOwner('live'), 'lead')->subAgents()->attach($orphan);

            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('lead')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });

        it('refuses when a moved agent uses an owned agent that stays behind', function (): void {
            $target = orphansOwner('target');
            $orphan = orphansAgent(orphansDeadOwner('dead'), 'lead');

            // A link written past the API: the orphan uses another owner's agent.
            $orphan->subAgents()->attach(orphansAgent(orphansOwner('live'), 'helper'));

            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('helper')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });

        it('refuses a moved agent that would shadow an unowned sub-agent the target owner\'s agents use', function (): void {
            $target = orphansOwner('target');
            $shared = orphansAgent(null, 'helper');
            orphansAgent($target, 'lead')->subAgents()->attach($shared);
            orphansAgent(orphansDeadOwner('dead'), 'helper');
            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('shadow')
                ->and($output)->toContain('helper')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });

        it('refuses a moved agent using an unowned sub-agent the target owner\'s agent would shadow', function (): void {
            $target = orphansOwner('target');
            orphansAgent($target, 'helper');
            orphansAgent(orphansDeadOwner('dead'), 'lead')->subAgents()->attach(orphansAgent(null, 'helper'));
            $before = orphansSnapshot();

            [$code, $output] = orphansRun([...orphansTarget($target), '--force' => true]);

            expect($code)->not->toBe(0)
                ->and($output)->toContain('shadow')
                ->and($output)->toContain('Nothing changed.')
                ->and(orphansSnapshot())->toBe($before);
        });
    });

    it('lets moved agents keep using each other and unowned agents', function (): void {
        $target = orphansOwner('target');
        $dead = orphansDeadOwner('dead');
        $helper = orphansAgent($dead, 'helper');
        $shared = orphansAgent(null, 'shared');
        $lead = orphansAgent($dead, 'lead');
        $lead->subAgents()->attach([$helper->getKey(), $shared->getKey()]);

        [$code] = orphansRun([...orphansTarget($target), '--force' => true]);

        expect($code)->toBe(0)
            ->and($lead->fresh()?->owner_id)->toBe((string) $target->getKey())
            ->and($lead->subAgents()->count())->toBe(2);
    });
});

describe('the reassign action', function (): void {
    it('refuses moving part of an owner\'s agents while one left behind uses a moved one', function (): void {
        $old = orphansOwner('old');
        $target = orphansOwner('target');
        $helper = orphansAgent($old, 'helper');
        orphansAgent($old, 'lead')->subAgents()->attach($helper);
        $before = orphansSnapshot();

        expect(fn () => app(ReassignVirtualAgentsAction::class)->execute(new ReassignVirtualAgentsData(agentIds: [(string) $helper->getKey()]), $target))
            ->toThrow(VirtualAgentReassignmentException::class, 'lead');

        expect(orphansSnapshot())->toBe($before);
    });

    it('refuses moving an agent that uses one of its old owner\'s agents left behind', function (): void {
        $old = orphansOwner('old');
        $target = orphansOwner('target');
        $lead = orphansAgent($old, 'lead');
        $lead->subAgents()->attach(orphansAgent($old, 'helper'));
        $before = orphansSnapshot();

        expect(fn () => app(ReassignVirtualAgentsAction::class)->execute(new ReassignVirtualAgentsData(agentIds: [(string) $lead->getKey()]), $target))
            ->toThrow(VirtualAgentReassignmentException::class, 'helper');

        expect(orphansSnapshot())->toBe($before);
    });

    it('fires its starting event and no finished event when it refuses', function (): void {
        $target = orphansOwner('target');
        orphansAgent($target, 'reviewer');
        $orphan = orphansAgent(orphansDeadOwner('dead'), 'reviewer');

        $events = [];
        Event::listen(VirtualAgentsReassigningActionEvent::class, function () use (&$events): void {
            $events[] = 'reassigning';
        });
        Event::listen(VirtualAgentsReassignedActionEvent::class, function () use (&$events): void {
            $events[] = 'reassigned';
        });

        expect(fn () => app(ReassignVirtualAgentsAction::class)->execute(new ReassignVirtualAgentsData(agentIds: [(string) $orphan->getKey()]), $target))
            ->toThrow(VirtualAgentReassignmentException::class);

        expect($events)->toBe(['reassigning']);
    });
});

describe('usage errors (D-024)', function (): void {
    it('refuses a half-given reassign pair, changing nothing', function (array $options, string $message): void {
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $before = orphansSnapshot();

        [$code, $output] = orphansRun([...$options, '--force' => true]);

        expect($code)->not->toBe(0)
            ->and($output)->toContain($message)
            ->and(orphansSnapshot())->toBe($before);
    })->with([
        'type only' => [['--reassign-type' => OwnerModel::class], '--reassign-type and --reassign-id'],
        'id only' => [['--reassign-id' => '1'], '--reassign-type and --reassign-id'],
    ]);

    it('refuses --delete combined with --reassign-*, changing nothing', function (array $given): void {
        orphansAgent(orphansDeadOwner('dead'), 'reviewer');
        $target = orphansOwner('target');
        $before = orphansSnapshot();

        $options = array_intersect_key(orphansTarget($target), array_flip($given));

        [$code, $output] = orphansRun([...$options, '--delete' => true, '--force' => true]);

        expect($code)->not->toBe(0)
            ->and($output)->toContain('--delete cannot be combined with --reassign-type or --reassign-id')
            ->and(orphansSnapshot())->toBe($before);
    })->with([
        'both' => [['--reassign-type', '--reassign-id']],
        'type only' => [['--reassign-type']],
        'id only' => [['--reassign-id']],
    ]);
});
