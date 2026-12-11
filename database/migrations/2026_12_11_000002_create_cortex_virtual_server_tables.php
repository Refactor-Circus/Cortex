<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;

/**
 * Virtual MCP servers: the servers, their immutable instruction versions,
 * and the pivot naming the virtual agents each exposes.
 *
 * A server may belong to an owner, as a virtual agent may: a nullable
 * `owner_type` and `owner_id` (indexed together) and a non-null `owner_key`
 * (`''` unowned, `{owner_type}:{owner_id}` owned), with slugs unique per
 * owner on (`owner_key`, `slug`). The registered tools and concrete agents
 * it exposes are json lists defaulting to `[]`.
 *
 * The pivot's server key cascades, but its agent key has no foreign key: a
 * deleted virtual agent stays listed, so the server reports it as missing
 * instead of losing it silently. The published version pointer has no
 * foreign key either (it would be circular); publishing checks it.
 *
 * Each table is created only when it is not there yet, and `down()` drops
 * all three, so migrate, rollback, migrate leaves the schema as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        $servers = Tables::name('virtual_servers');

        if (! Schema::hasTable($servers)) {
            Schema::create($servers, function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->string('owner_type', Owners::TYPE_LENGTH)->nullable();
                $table->string('owner_id', Owners::ID_LENGTH)->nullable();
                $table->string('owner_key', Owners::KEY_LENGTH)->default('');
                $table->string('name');
                $table->string('slug');
                $table->text('description')->nullable();
                $table->ulid('published_version_id')->nullable()->index();
                // An expression default, which MySQL requires of a json column.
                $table->json('tools')->default(new Expression("('[]')"));
                $table->json('concrete_agents')->default(new Expression("('[]')"));
                $table->timestamps();

                $table->index(['owner_type', 'owner_id']);
                $table->unique(['owner_key', 'slug']);
            });
        }

        if (! Schema::hasTable(Tables::name('virtual_server_versions'))) {
            Schema::create(Tables::name('virtual_server_versions'), function (Blueprint $table) use ($servers): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('virtual_server_id')->constrained($servers)->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->text('content');
                $table->timestamps();

                $table->unique(['virtual_server_id', 'version']);
            });
        }

        $pivot = Tables::name('virtual_server_agents');

        if (! Schema::hasTable($pivot)) {
            Schema::create($pivot, function (Blueprint $table) use ($servers, $pivot): void {
                $table->foreignUlid('virtual_server_id')->constrained($servers)->cascadeOnDelete();
                $table->ulid('virtual_agent_id')->index();

                // Named for the table: the derived name passes MySQL's 64 characters.
                $table->unique(['virtual_server_id', 'virtual_agent_id'], $pivot.'_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('virtual_server_agents'));
        Schema::dropIfExists(Tables::name('virtual_server_versions'));
        Schema::dropIfExists(Tables::name('virtual_servers'));
    }
};
