<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\DuplicateVirtualAgentSlugException;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use Workbench\App\Models\Organization;

/*
 * The owner migration (AC 1). Staged runs use their own in-memory SQLite
 * connection, so the suite's migrated `testing` database and its teardown
 * rollback are left alone; the rest run the migration on the suite's
 * database and leave it migrated. tests/Modes/RenamedTables repeats the
 * flows with every table renamed.
 */

function ownerMigrationPath(): string
{
    return dirname(__DIR__, 2).'/database/migrations/2026_12_11_000001_add_owner_to_cortex_virtual_agents.php';
}

function ownerMigration(): Migration
{
    /** @var Migration */
    return require ownerMigrationPath();
}

/**
 * @return list<string>
 */
function ownerMigrationEarlierSteps(): array
{
    $all = glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [];
    sort($all);

    return array_values(array_filter($all, fn (string $file): bool => strcmp(basename($file), basename(ownerMigrationPath())) < 0));
}

function ownerMigrationStaged(string $path, string $command = 'migrate', array $options = []): void
{
    $exit = Artisan::call($command, [
        '--database' => 'owner_staged',
        '--path' => $path,
        '--realpath' => true,
        '--force' => true,
        ...$options,
    ]);

    expect($exit)->toBe(0, Artisan::output());
}

/**
 * The column lists of the table's unique indexes, primary key aside.
 *
 * @return list<list<string>>
 */
function ownerMigrationUniqueIndexes(?string $connection = null): array
{
    $unique = [];

    foreach (Schema::connection($connection)->getIndexes(Tables::name('virtual_agents')) as $index) {
        if ($index['unique'] && ! $index['primary']) {
            $unique[] = $index['columns'];
        }
    }

    sort($unique);

    return $unique;
}

function ownerMigrationInsert(string $slug, string $ownerKey = '', ?string $connection = null): void
{
    DB::connection($connection)->table(Tables::name('virtual_agents'))->insert([
        'id' => (string) Str::ulid(),
        'name' => ucfirst($slug),
        'slug' => $slug,
        'owner_key' => $ownerKey,
        'tools' => '[]',
        'concrete_sub_agents' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function (): void {
    config()->set('database.connections.owner_staged', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
});

it('gives existing agents the empty owner key and swaps the slug index for one per owner', function (): void {
    foreach (ownerMigrationEarlierSteps() as $step) {
        ownerMigrationStaged($step);
    }

    $table = Tables::name('virtual_agents');

    DB::connection('owner_staged')->table($table)->insert([
        ['id' => (string) Str::ulid(), 'name' => 'Reviewer', 'slug' => 'reviewer', 'tools' => '[]', 'concrete_sub_agents' => '[]'],
        ['id' => (string) Str::ulid(), 'name' => 'Writer', 'slug' => 'writer', 'tools' => '[]', 'concrete_sub_agents' => '[]'],
    ]);

    expect(ownerMigrationUniqueIndexes('owner_staged'))->toBe([['slug']]);

    ownerMigrationStaged(ownerMigrationPath());

    $rows = DB::connection('owner_staged')->table($table)->orderBy('slug')->get();

    expect(Schema::connection('owner_staged')->hasColumns($table, ['owner_type', 'owner_id', 'owner_key']))->toBeTrue()
        ->and($rows->pluck('owner_key')->all())->toBe(['', ''])
        ->and($rows->pluck('owner_type')->all())->toBe([null, null])
        ->and($rows->pluck('owner_id')->all())->toBe([null, null])
        ->and(ownerMigrationUniqueIndexes('owner_staged'))->toBe([['owner_key', 'slug']]);

    // The owner pair is indexed together.
    $pairIndexed = collect(Schema::connection('owner_staged')->getIndexes($table))
        ->contains(fn (array $index): bool => $index['columns'] === ['owner_type', 'owner_id']);

    expect($pairIndexed)->toBeTrue();
});

it('lets two owners and no owner each have the same slug, once each', function (): void {
    $first = Organization::query()->create(['name' => 'First', 'slug' => 'first']);
    $second = Organization::query()->create(['name' => 'Second', 'slug' => 'second']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($first)->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($second)->create(['slug' => 'reviewer']);

    expect(VirtualAgentModel::query()->where('slug', 'reviewer')->count())->toBe(3);

    expect(fn () => VirtualAgentModel::factory()->ownedBy($first)->create(['slug' => 'reviewer']))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => ownerMigrationInsert('reviewer'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuses to roll back while two agents share a slug, changing nothing', function (): void {
    $owner = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($owner)->create(['slug' => 'reviewer']);

    $thrown = null;

    try {
        ownerMigration()->down();
    } catch (DuplicateVirtualAgentSlugException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(CortexException::class)
        ->and($thrown?->getMessage())->toContain('duplicate slug')
        ->and($thrown?->getMessage())->toContain('reviewer')
        ->and(Schema::hasColumns(Tables::name('virtual_agents'), ['owner_type', 'owner_id', 'owner_key']))->toBeTrue()
        ->and(ownerMigrationUniqueIndexes())->toBe([['owner_key', 'slug']])
        ->and(VirtualAgentModel::query()->ownedBy($owner)->sole()->slug)->toBe('reviewer');
});

it('rolls back clean data to the unique slug index, dropping every owner', function (): void {
    $owner = Organization::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    VirtualAgentModel::factory()->ownedBy($owner)->create(['slug' => 'writer']);

    ownerMigration()->down();

    $table = Tables::name('virtual_agents');

    expect(Schema::hasColumn($table, 'owner_type'))->toBeFalse()
        ->and(Schema::hasColumn($table, 'owner_id'))->toBeFalse()
        ->and(Schema::hasColumn($table, 'owner_key'))->toBeFalse()
        ->and(ownerMigrationUniqueIndexes())->toBe([['slug']])
        ->and(DB::table($table)->orderBy('slug')->pluck('slug')->all())->toBe(['reviewer', 'writer']);

    // Running it again is a no-op, and migrating again restores the columns.
    ownerMigration()->down();
    ownerMigration()->up();

    expect(ownerMigrationUniqueIndexes())->toBe([['owner_key', 'slug']])
        ->and(DB::table($table)->pluck('owner_key')->unique()->all())->toBe(['']);
});

it('is safe to run again', function (): void {
    VirtualAgentModel::factory()->create(['slug' => 'reviewer']);

    // The suite's database already ran it.
    ownerMigration()->up();
    ownerMigration()->up();

    expect(ownerMigrationUniqueIndexes())->toBe([['owner_key', 'slug']])
        ->and(Schema::hasColumns(Tables::name('virtual_agents'), ['owner_type', 'owner_id', 'owner_key']))->toBeTrue()
        ->and(VirtualAgentModel::query()->sole()->owner_key)->toBe('');
});

it('finds the old slug index by its columns, whatever it is named', function (): void {
    foreach (ownerMigrationEarlierSteps() as $step) {
        ownerMigrationStaged($step);
    }

    $table = Tables::name('virtual_agents');
    $schema = Schema::connection('owner_staged');

    foreach ($schema->getIndexes($table) as $index) {
        if ($index['columns'] === ['slug']) {
            $schema->table($table, fn ($blueprint) => $blueprint->dropUnique($index['name']));
        }
    }

    $schema->table($table, fn ($blueprint) => $blueprint->unique(['slug'], 'host_renamed_slug_index'));

    ownerMigrationStaged(ownerMigrationPath());

    expect(ownerMigrationUniqueIndexes('owner_staged'))->toBe([['owner_key', 'slug']]);
});

it('keeps the longest owner key within its column and the unique index within MySQL utf8mb4', function (): void {
    $longest = mb_strlen(Owners::key(str_repeat('t', Owners::TYPE_LENGTH), str_repeat('9', Owners::ID_LENGTH)));

    // InnoDB's DYNAMIC row format caps an index at 3072 bytes, and utf8mb4
    // takes up to 4 bytes a character: owner_key (255) plus slug (255).
    $slugLength = 255;
    $indexBytes = (Owners::KEY_LENGTH + $slugLength) * 4;

    expect($longest)->toBe(Owners::TYPE_LENGTH + 1 + Owners::ID_LENGTH)
        ->and($longest)->toBeLessThanOrEqual(Owners::KEY_LENGTH)
        ->and(Owners::KEY_LENGTH)->toBe(255)
        ->and($indexBytes)->toBeLessThanOrEqual(3072);
});
