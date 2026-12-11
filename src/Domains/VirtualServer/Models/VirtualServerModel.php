<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Cortex\Database\Factories\VirtualServerFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Exceptions\InvalidVirtualServerOwnerException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * An MCP server defined in the database. It exposes registered tools
 * (`tools`, by registered name), concrete agents (`concrete_agents`, by
 * registered name) and virtual agents (`virtualAgents()`, the pivot) to MCP
 * clients. Only its instructions are versioned: each version is immutable,
 * and the published one is what clients get.
 *
 * A server may belong to an owner (any host model, `owner()`), named by
 * `owner_type` and `owner_id`; its slug is unique per owner. `owner_key`
 * (`''` unowned, `{owner_type}:{owner_id}` owned) is what the unique index
 * and `ownedBy()` use; it is not fillable, and the `saving` hook recomputes
 * it from the pair, refusing a half pair or a type containing `:`, exactly
 * as on virtual agents. Writes that bypass the model (query-builder
 * `update()`, `upsert()`, `insert()`) do not recompute it. Neither owner
 * column is fillable either: the owner is set explicitly, once, when the
 * server is created.
 *
 * @property string $id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $owner_key
 * @property Model|null $owner
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $published_version_id
 * @property list<string> $tools
 * @property list<string> $concrete_agents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class VirtualServerModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<VirtualServerFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'tools',
        'concrete_agents',
    ];

    protected $attributes = [
        'owner_key' => '',
        'tools' => '[]',
        'concrete_agents' => '[]',
    ];

    public function getTable(): string
    {
        return Tables::name('virtual_servers');
    }

    /**
     * Servers are managed by slug within their owner, so `route(...)` with a
     * server builds its slug URL. Clients connect by its ULID instead (D-101).
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Keep `owner_key` in step with `owner_type` and `owner_id` on every
     * save through the model.
     */
    protected static function booted(): void
    {
        self::saving(function (self $server): void {
            $type = $server->owner_type;
            $id = $server->owner_id;

            if (($type === null) !== ($id === null)) {
                throw InvalidVirtualServerOwnerException::halfPair($server->slug);
            }

            if ($type !== null && str_contains($type, Owners::SEPARATOR)) {
                throw InvalidVirtualServerOwnerException::separatorInType($server->slug, $type);
            }

            $server->owner_key = Owners::key($type, $id);
        });
    }

    /**
     * The owner, when the server has one.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner');
    }

    /**
     * Servers of one owner, or those of no owner when null, by `owner_key`
     * (the leading column of the unique index).
     *
     * @param  Builder<self>  $query
     */
    protected function scopeOwnedBy(Builder $query, ?Model $owner): void
    {
        $query->where($query->qualifyColumn('owner_key'), Owners::keyFor($owner));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tools' => 'array',
            'concrete_agents' => 'array',
        ];
    }

    /**
     * @return HasMany<VirtualServerVersionModel, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(VirtualServerVersionModel::class, 'virtual_server_id');
    }

    /**
     * @return BelongsTo<VirtualServerVersionModel, $this>
     */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(VirtualServerVersionModel::class, 'published_version_id');
    }

    /**
     * The virtual agents the server exposes. A deleted agent's pivot row
     * stays (its key has no foreign key), so it is absent here and the
     * server reports it as missing.
     *
     * @return BelongsToMany<VirtualAgentModel, $this>
     */
    public function virtualAgents(): BelongsToMany
    {
        return $this->belongsToMany(VirtualAgentModel::class, Tables::name('virtual_server_agents'), 'virtual_server_id', 'virtual_agent_id');
    }

    protected static function newFactory(): VirtualServerFactory
    {
        return VirtualServerFactory::new();
    }
}
