<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\Tables;
use Workbench\App\Models\Organization;

/*
 * The virtual server migration (AC 1): three tables, their defaults, unique
 * indexes and foreign keys, and a migrate, rollback, migrate cycle that
 * leaves the schema as it was. Staged runs use their own in-memory SQLite
 * connection, so the suite's migrated `testing` database is left alone.
 */

function virtualServerMigrationPath(): string
{
    return dirname(__DIR__, 2).'/database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php';
}

function virtualServerMigration(): Migration
{
    /** @var Migration */
    return require virtualServerMigrationPath();
}

/**
 * @return list<string>
 */
function virtualServerTables(): array
{
    return [Tables::name('virtual_servers'), Tables::name('virtual_server_versions'), Tables::name('virtual_server_agents')];
}

/**
 * The column lists of a table's unique indexes, primary key aside.
 *
 * @return list<list<string>>
 */
function virtualServerUniqueIndexes(string $table, ?string $connection = null): array
{
    $unique = [];

    foreach (Schema::connection($connection)->getIndexes($table) as $index) {
        if ($index['unique'] && ! $index['primary']) {
            $unique[] = $index['columns'];
        }
    }

    sort($unique);

    return $unique;
}

/**
 * Everything the schema says about the three tables: columns, indexes and
 * foreign keys, in a stable order.
 *
 * @return array<string, mixed>
 */
function virtualServerSchema(?string $connection = null): array
{
    $schema = Schema::connection($connection);
    $snapshot = [];

    foreach (virtualServerTables() as $table) {
        $indexes = $schema->getIndexes($table);
        $foreignKeys = $schema->getForeignKeys($table);

        usort($indexes, fn (array $a, array $b): int => $a['columns'] <=> $b['columns']);
        usort($foreignKeys, fn (array $a, array $b): int => $a['columns'] <=> $b['columns']);

        $snapshot[$table] = [
            'columns' => array_map(fn (array $column): array => [
                'name' => $column['name'],
                'type' => $column['type_name'],
                'nullable' => $column['nullable'],
                'default' => $column['default'],
            ], $schema->getColumns($table)),
            'indexes' => array_map(fn (array $index): array => [$index['columns'], $index['unique'], $index['primary']], $indexes),
            'foreign_keys' => array_map(fn (array $key): array => [$key['columns'], $key['foreign_table'], $key['foreign_columns'], $key['on_delete']], $foreignKeys),
        ];
    }

    return $snapshot;
}

function virtualServerStaged(string $command): void
{
    $exit = Artisan::call($command, [
        '--database' => 'server_staged',
        '--path' => virtualServerMigrationPath(),
        '--realpath' => true,
        '--force' => true,
    ]);

    expect($exit)->toBe(0, Artisan::output());
}

function virtualServerInsert(string $slug, string $ownerKey = ''): string
{
    $id = (string) Str::ulid();

    DB::table(Tables::name('virtual_servers'))->insert([
        'id' => $id,
        'name' => ucfirst($slug),
        'slug' => $slug,
        'owner_key' => $ownerKey,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

beforeEach(function (): void {
    config()->set('database.connections.server_staged', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
});

it('creates the server, version and pivot tables with their columns', function (): void {
    expect(Schema::hasColumns(Tables::name('virtual_servers'), [
        'id', 'owner_type', 'owner_id', 'owner_key', 'name', 'slug', 'description',
        'published_version_id', 'tools', 'concrete_agents', 'created_at', 'updated_at',
    ]))->toBeTrue()
        ->and(Schema::hasColumns(Tables::name('virtual_server_versions'), [
            'id', 'virtual_server_id', 'version', 'content', 'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumns(Tables::name('virtual_server_agents'), ['virtual_server_id', 'virtual_agent_id']))->toBeTrue();
});

it('defaults the json lists to [] and the owner key to the empty string', function (): void {
    $columns = collect(Schema::getColumns(Tables::name('virtual_servers')))->keyBy('name');

    expect((string) $columns['tools']['default'])->toContain('[]')
        ->and($columns['tools']['nullable'])->toBeFalse()
        ->and((string) $columns['concrete_agents']['default'])->toContain('[]')
        ->and($columns['concrete_agents']['nullable'])->toBeFalse()
        ->and((string) $columns['owner_key']['default'])->toContain("''")
        ->and($columns['owner_key']['nullable'])->toBeFalse()
        ->and($columns['owner_type']['nullable'])->toBeTrue()
        ->and($columns['owner_id']['nullable'])->toBeTrue()
        ->and($columns['description']['nullable'])->toBeTrue()
        ->and($columns['published_version_id']['nullable'])->toBeTrue();

    // A row written past the model gets the defaults.
    $id = (string) Str::ulid();

    DB::table(Tables::name('virtual_servers'))->insert(['id' => $id, 'name' => 'Raw', 'slug' => 'raw']);

    $row = DB::table(Tables::name('virtual_servers'))->where('id', $id)->first();

    expect(json_decode((string) $row?->tools, true))->toBe([])
        ->and(json_decode((string) $row?->concrete_agents, true))->toBe([])
        ->and($row?->owner_key)->toBe('');
});

it('has the unique indexes on (owner_key, slug), (virtual_server_id, version) and the pivot pair', function (): void {
    expect(virtualServerUniqueIndexes(Tables::name('virtual_servers')))->toBe([['owner_key', 'slug']])
        ->and(virtualServerUniqueIndexes(Tables::name('virtual_server_versions')))->toBe([['virtual_server_id', 'version']])
        ->and(virtualServerUniqueIndexes(Tables::name('virtual_server_agents')))->toBe([['virtual_server_id', 'virtual_agent_id']]);
});

it('cascades from the server only: the pivot has no foreign key to virtual agents', function (): void {
    $versionKeys = Schema::getForeignKeys(Tables::name('virtual_server_versions'));
    $pivotKeys = Schema::getForeignKeys(Tables::name('virtual_server_agents'));

    expect($versionKeys)->toHaveCount(1)
        ->and($versionKeys[0]['columns'])->toBe(['virtual_server_id'])
        ->and($versionKeys[0]['foreign_table'])->toBe(Tables::name('virtual_servers'))
        ->and(strtolower((string) $versionKeys[0]['on_delete']))->toBe('cascade')
        ->and($pivotKeys)->toHaveCount(1)
        ->and($pivotKeys[0]['columns'])->toBe(['virtual_server_id'])
        ->and($pivotKeys[0]['foreign_table'])->toBe(Tables::name('virtual_servers'))
        ->and(strtolower((string) $pivotKeys[0]['on_delete']))->toBe('cascade');

    // The published version pointer has no foreign key either.
    expect(Schema::getForeignKeys(Tables::name('virtual_servers')))->toBe([]);
});

it('keeps a deleted virtual agent in the pivot, so it surfaces as missing, and cascades a deleted server', function (): void {
    $agent = VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    $server = VirtualServerModel::factory()->published()->create(['slug' => 'support']);
    $server->virtualAgents()->attach($agent);

    $agent->delete();

    $pivot = DB::table(Tables::name('virtual_server_agents'));

    expect($pivot->count())->toBe(1)
        ->and(DB::table(Tables::name('virtual_server_agents'))->value('virtual_agent_id'))->toBe((string) $agent->getKey())
        ->and($server->virtualAgents()->count())->toBe(0);

    $server->delete();

    expect(DB::table(Tables::name('virtual_server_agents'))->count())->toBe(0)
        ->and(VirtualServerVersionModel::query()->count())->toBe(0);
});

it('lets two owners and no owner each have the same slug, once each', function (): void {
    $first = Organization::query()->create(['name' => 'First', 'slug' => 'first']);
    $second = Organization::query()->create(['name' => 'Second', 'slug' => 'second']);

    VirtualServerModel::factory()->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($first)->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($second)->create(['slug' => 'support']);

    expect(VirtualServerModel::query()->where('slug', 'support')->count())->toBe(3);

    expect(fn () => VirtualServerModel::factory()->ownedBy($first)->create(['slug' => 'support']))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => virtualServerInsert('support'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps one version number per server', function (): void {
    $server = VirtualServerModel::factory()->create();

    VirtualServerVersionModel::factory()->for($server, 'virtualServer')->create(['version' => 1]);

    expect(fn () => VirtualServerVersionModel::factory()->for($server, 'virtualServer')->create(['version' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);

    // Another server has its own numbers.
    VirtualServerVersionModel::factory()->for(VirtualServerModel::factory()->create(), 'virtualServer')->create(['version' => 1]);

    expect(VirtualServerVersionModel::query()->count())->toBe(2);
});

it('drops all three tables on the way down, and builds them again on the way up', function (): void {
    virtualServerMigration()->down();

    foreach (virtualServerTables() as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    // Down again is a no-op.
    virtualServerMigration()->down();
    virtualServerMigration()->up();

    foreach (virtualServerTables() as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

it('is safe to run up again on a migrated database', function (): void {
    $server = VirtualServerModel::factory()->create(['slug' => 'support']);
    $before = virtualServerSchema();

    virtualServerMigration()->up();

    expect(virtualServerSchema())->toBe($before)
        ->and(VirtualServerModel::query()->sole()->is($server))->toBeTrue();
});

it('leaves the schema identical after migrate, rollback, migrate', function (): void {
    virtualServerStaged('migrate');

    $first = virtualServerSchema('server_staged');

    virtualServerStaged('migrate:rollback');

    foreach (virtualServerTables() as $table) {
        expect(Schema::connection('server_staged')->hasTable($table))->toBeFalse();
    }

    virtualServerStaged('migrate');

    expect(virtualServerSchema('server_staged'))->toBe($first)
        ->and($first)->toHaveKeys(virtualServerTables());
});
