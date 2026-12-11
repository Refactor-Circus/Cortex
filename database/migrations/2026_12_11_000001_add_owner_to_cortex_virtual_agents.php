<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\DuplicateVirtualAgentSlugException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;

/**
 * Owned virtual agents: a nullable `owner_type` and `owner_id` (indexed
 * together) and a non-null `owner_key` (`''` unowned, `{owner_type}:{owner_id}`
 * owned), with the unique index on `slug` replaced by one on (`owner_key`,
 * `slug`), so each owner has its own slugs. Existing agents get `''`, so they
 * stay unowned.
 *
 * Every index is found by its columns, never by its name, and each step runs
 * only when it is still to do, so `up()` and `down()` are safe to run again,
 * under renamed tables (`cortex.tables`) too. On MySQL the (`owner_key`,
 * `slug`) index stays within utf8mb4's 3072-byte limit: 255 + 255 characters
 * of 4 bytes.
 *
 * Rolling back drops every agent's owner: all ownership data is lost, and
 * the owned agents become unowned. It refuses, changing nothing, while two
 * agents share a slug (under different owners), since the unique index on
 * `slug` could not come back.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = Tables::name('virtual_agents');

        if (! Schema::hasColumn($table, 'owner_key')) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('owner_type', Owners::TYPE_LENGTH)->nullable()->after('id');
                $table->string('owner_id', Owners::ID_LENGTH)->nullable()->after('owner_type');
                $table->string('owner_key', Owners::KEY_LENGTH)->default('')->after('owner_id');

                $table->index(['owner_type', 'owner_id']);
            });
        }

        if (! $this->hasUniqueIndex($table, ['owner_key', 'slug'])) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unique(['owner_key', 'slug']);
            });
        }

        $this->dropUniqueIndexes($table, ['slug']);
    }

    public function down(): void
    {
        $table = Tables::name('virtual_agents');

        if (! Schema::hasColumn($table, 'owner_key')) {
            return;
        }

        /** @var list<string> $duplicates */
        $duplicates = DB::table($table)
            ->select('slug')
            ->groupBy('slug')
            ->havingRaw('count(*) > 1')
            ->orderBy('slug')
            ->pluck('slug')
            ->all();

        if ($duplicates !== []) {
            throw DuplicateVirtualAgentSlugException::forSlugs($duplicates);
        }

        if (! $this->hasUniqueIndex($table, ['slug'])) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unique(['slug']);
            });
        }

        $this->dropUniqueIndexes($table, ['owner_key', 'slug']);

        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === ['owner_type', 'owner_id'] && ! $index['unique']) {
                Schema::table($table, function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }

        Schema::table($table, function (Blueprint $table): void {
            $table->dropColumn(['owner_type', 'owner_id', 'owner_key']);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['unique'] && ! $index['primary'] && $index['columns'] === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * Drop every unique index on exactly these columns, whatever its name.
     *
     * @param  list<string>  $columns
     */
    private function dropUniqueIndexes(string $table, array $columns): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['unique'] && ! $index['primary'] && $index['columns'] === $columns) {
                Schema::table($table, function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });
            }
        }
    }
};
