<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\DuplicateVirtualAgentSlugException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use Workbench\App\Models\Organization;

/*
 * The owner migration (AC 1) with every table renamed through
 * `cortex.tables`: `crm_virtual_agents` here.
 */

function renamedOwnerMigration(): Migration
{
    /** @var Migration */
    return require dirname(__DIR__, 3).'/database/migrations/2026_12_11_000001_add_owner_to_cortex_virtual_agents.php';
}

/**
 * @return list<list<string>>
 */
function renamedOwnerUniqueIndexes(): array
{
    $unique = [];

    foreach (Schema::getIndexes('crm_virtual_agents') as $index) {
        if ($index['unique'] && ! $index['primary']) {
            $unique[] = $index['columns'];
        }
    }

    sort($unique);

    return $unique;
}

it('migrates the renamed table, giving existing agents the empty owner key', function (): void {
    // Back to before the migration, with an agent stored then.
    renamedOwnerMigration()->down();

    expect(Schema::hasColumn('crm_virtual_agents', 'owner_key'))->toBeFalse()
        ->and(renamedOwnerUniqueIndexes())->toBe([['slug']]);

    DB::table('crm_virtual_agents')->insert([
        'id' => (string) Str::ulid(),
        'name' => 'Reviewer',
        'slug' => 'reviewer',
        'tools' => '[]',
        'concrete_sub_agents' => '[]',
    ]);

    renamedOwnerMigration()->up();
    renamedOwnerMigration()->up();

    expect(DB::table('crm_virtual_agents')->where('slug', 'reviewer')->value('owner_key'))->toBe('')
        ->and(Schema::hasColumns('crm_virtual_agents', ['owner_type', 'owner_id', 'owner_key']))->toBeTrue()
        ->and(renamedOwnerUniqueIndexes())->toBe([['owner_key', 'slug']])
        ->and(Schema::hasTable('cortex_virtual_agents'))->toBeFalse();
});

it('lets two owners share a slug on the renamed table', function (): void {
    $first = Organization::query()->create(['name' => 'First', 'slug' => 'first']);
    $second = Organization::query()->create(['name' => 'Second', 'slug' => 'second']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($first)->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($second)->create(['slug' => 'reviewer']);

    expect(DB::table('crm_virtual_agents')->where('slug', 'reviewer')->count())->toBe(3)
        ->and(VirtualAgentModel::query()->ownedBy($first)->sole()->getTable())->toBe('crm_virtual_agents');

    expect(fn () => VirtualAgentModel::factory()->ownedBy($second)->create(['slug' => 'reviewer']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuses to roll back the renamed table while two agents share a slug', function (): void {
    $owner = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($owner)->create(['slug' => 'reviewer']);

    expect(fn () => renamedOwnerMigration()->down())
        ->toThrow(DuplicateVirtualAgentSlugException::class, 'duplicate slug');

    expect(Schema::hasColumn('crm_virtual_agents', 'owner_key'))->toBeTrue()
        ->and(renamedOwnerUniqueIndexes())->toBe([['owner_key', 'slug']]);
});

it('rolls back clean data on the renamed table', function (): void {
    $owner = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($owner)->create(['slug' => 'writer']);

    renamedOwnerMigration()->down();

    expect(Schema::hasColumn('crm_virtual_agents', 'owner_key'))->toBeFalse()
        ->and(Schema::hasColumn('crm_virtual_agents', 'owner_type'))->toBeFalse()
        ->and(renamedOwnerUniqueIndexes())->toBe([['slug']])
        ->and(DB::table('crm_virtual_agents')->orderBy('slug')->pluck('slug')->all())->toBe(['reviewer', 'writer']);

    renamedOwnerMigration()->up();

    expect(renamedOwnerUniqueIndexes())->toBe([['owner_key', 'slug']]);
});
