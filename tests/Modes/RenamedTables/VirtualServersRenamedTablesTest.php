<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use Workbench\App\Models\Organization;

/*
 * Virtual servers (AC 1) with every table renamed through `cortex.tables`:
 * `crm_virtual_servers`, `crm_virtual_server_versions` and
 * `crm_virtual_server_agents` here. The management API and the serve route
 * add their steps to this flow as they land.
 */

function renamedVirtualServerMigration(): Migration
{
    /** @var Migration */
    return require dirname(__DIR__, 3).'/database/migrations/2026_12_11_000002_create_cortex_virtual_server_tables.php';
}

it('migrates the three tables under their configured names, and drops them on the way down', function (): void {
    foreach (['crm_virtual_servers', 'crm_virtual_server_versions', 'crm_virtual_server_agents'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue()
            ->and(Schema::hasTable(str_replace('crm_', 'cortex_', $table)))->toBeFalse();
    }

    $pivotKeys = Schema::getForeignKeys('crm_virtual_server_agents');

    expect($pivotKeys)->toHaveCount(1)
        ->and($pivotKeys[0]['foreign_table'])->toBe('crm_virtual_servers');

    renamedVirtualServerMigration()->down();

    foreach (['crm_virtual_servers', 'crm_virtual_server_versions', 'crm_virtual_server_agents'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    renamedVirtualServerMigration()->up();

    expect(Schema::hasTable('crm_virtual_servers'))->toBeTrue();
});

it('creates, versions and publishes a server on renamed tables', function (): void {
    $agent = VirtualAgentModel::factory()->create(['slug' => 'reviewer']);

    $server = VirtualServerModel::query()->create([
        'name' => 'Support',
        'slug' => 'support',
        'tools' => ['echo'],
        'concrete_agents' => ['echo-agent'],
    ]);
    $server->virtualAgents()->attach($agent);

    $first = $server->versions()->create(['version' => 1, 'content' => 'v1']);
    $second = $server->versions()->create(['version' => 2, 'content' => 'v2']);

    $server->published_version_id = (string) $second->getKey();
    $server->save();

    $fresh = VirtualServerModel::query()->sole();

    expect($fresh->getTable())->toBe('crm_virtual_servers')
        ->and($fresh->publishedVersion?->content)->toBe('v2')
        ->and($fresh->publishedVersion?->getTable())->toBe('crm_virtual_server_versions')
        ->and($fresh->virtualAgents->pluck('slug')->all())->toBe(['reviewer'])
        ->and($fresh->tools)->toBe(['echo'])
        ->and(DB::table('crm_virtual_server_versions')->count())->toBe(2)
        ->and(DB::table('crm_virtual_server_agents')->count())->toBe(1);

    // Re-publishing the older version moves the pointer back.
    $fresh->published_version_id = (string) $first->getKey();
    $fresh->save();

    expect(VirtualServerModel::query()->sole()->publishedVersion?->content)->toBe('v1');

    // Deleting the server takes its versions and pivot rows with it.
    $fresh->delete();

    expect(DB::table('crm_virtual_server_versions')->count())->toBe(0)
        ->and(DB::table('crm_virtual_server_agents')->count())->toBe(0)
        ->and(VirtualServerVersionModel::query()->count())->toBe(0);
});

it('lets two owners share a server slug on the renamed table', function (): void {
    $first = Organization::query()->create(['name' => 'First', 'slug' => 'first']);
    $second = Organization::query()->create(['name' => 'Second', 'slug' => 'second']);

    VirtualServerModel::factory()->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($first)->create(['slug' => 'support']);
    VirtualServerModel::factory()->ownedBy($second)->create(['slug' => 'support']);

    expect(DB::table('crm_virtual_servers')->where('slug', 'support')->count())->toBe(3)
        ->and(VirtualServerModel::query()->ownedBy($first)->sole()->getTable())->toBe('crm_virtual_servers');

    expect(fn () => VirtualServerModel::factory()->ownedBy($second)->create(['slug' => 'support']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a deleted virtual agent in the renamed pivot', function (): void {
    $agent = VirtualAgentModel::factory()->create(['slug' => 'reviewer']);
    $server = VirtualServerModel::factory()->create();
    $server->virtualAgents()->attach($agent);

    $agent->delete();

    expect(DB::table('crm_virtual_server_agents')->where('virtual_agent_id', $agent->getKey())->count())->toBe(1);
});
