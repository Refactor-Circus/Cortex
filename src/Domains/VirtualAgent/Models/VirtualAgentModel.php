<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Cortex\Database\Factories\VirtualAgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\InvalidVirtualAgentOwnerException;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * An agent defined entirely in the database. Its prompt is versioned in
 * place: each version is immutable, and the published one is what runs.
 *
 * An agent may belong to an owner (any host model, `owner()`), named by
 * `owner_type` and `owner_id`; its slug is unique per owner. `owner_key`
 * (`''` unowned, `{owner_type}:{owner_id}` owned) is what the unique index
 * and `ownedBy()` use; it is not fillable, and the `saving` hook recomputes
 * it from the pair, refusing a half pair or a type containing `:`. Writes
 * that bypass the model (query-builder `update()`, `upsert()`, `insert()`)
 * do not recompute it, and a morph-map change leaves stored keys as they
 * were. Neither owner column is fillable either: the owner is set
 * explicitly, once, when the agent is created.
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
 * @property string|null $provider
 * @property string|null $model
 * @property array<string, mixed>|null $settings
 * @property list<string> $tools
 * @property list<string> $concrete_sub_agents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class VirtualAgentModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<VirtualAgentFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'provider',
        'model',
        'settings',
        'tools',
        'concrete_sub_agents',
    ];

    public function getTable(): string
    {
        return Tables::name('virtual_agents');
    }

    /**
     * Agents are addressed by slug, so `route(...)` with an agent builds its
     * slug URL; the `{agent}` parameter itself is a plain string the request
     * resolves within the owner it names.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected $attributes = [
        'owner_key' => '',
        'tools' => '[]',
        'concrete_sub_agents' => '[]',
    ];

    /**
     * Keep `owner_key` in step with `owner_type` and `owner_id` on every
     * save through the model.
     */
    protected static function booted(): void
    {
        self::saving(function (self $agent): void {
            $type = $agent->owner_type;
            $id = $agent->owner_id;

            if (($type === null) !== ($id === null)) {
                throw InvalidVirtualAgentOwnerException::halfPair($agent->slug);
            }

            if ($type !== null && str_contains($type, Owners::SEPARATOR)) {
                throw InvalidVirtualAgentOwnerException::separatorInType($agent->slug, $type);
            }

            $agent->owner_key = Owners::key($type, $id);
        });
    }

    /**
     * The owner, when the agent has one.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner');
    }

    /**
     * Agents of one owner, or those of no owner when null, by `owner_key`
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
            'settings' => 'array',
            'tools' => 'array',
            'concrete_sub_agents' => 'array',
        ];
    }

    /**
     * @return HasMany<VirtualAgentVersionModel, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(VirtualAgentVersionModel::class, 'virtual_agent_id');
    }

    /**
     * @return BelongsTo<VirtualAgentVersionModel, $this>
     */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(VirtualAgentVersionModel::class, 'published_version_id');
    }

    /**
     * @return BelongsToMany<VirtualAgentModel, $this>
     */
    public function subAgents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, Tables::name('virtual_agent_sub_agents'), 'virtual_agent_id', 'sub_agent_id');
    }

    /**
     * @return BelongsToMany<VirtualAgentModel, $this>
     */
    public function parentAgents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, Tables::name('virtual_agent_sub_agents'), 'sub_agent_id', 'virtual_agent_id');
    }

    protected static function newFactory(): VirtualAgentFactory
    {
        return VirtualAgentFactory::new();
    }
}
