<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Cortex\Database\Factories\VirtualServerVersionFactory;
use RefactorCircus\Cortex\Exceptions\ImmutableVersionException;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One immutable version of a virtual server's instructions. Updating or
 * deleting one through the model throws; a change is a new version, and a
 * version goes only with its server (the foreign key cascades).
 *
 * @property string $id
 * @property string $virtual_server_id
 * @property int $version
 * @property string $content
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class VirtualServerVersionModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<VirtualServerVersionFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'version',
        'content',
    ];

    public function getTable(): string
    {
        return Tables::name('virtual_server_versions');
    }

    protected static function booted(): void
    {
        self::updating(function (): never {
            throw ImmutableVersionException::for('Virtual server instruction');
        });

        self::deleting(function (): never {
            throw ImmutableVersionException::for('Virtual server instruction');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<VirtualServerModel, $this>
     */
    public function virtualServer(): BelongsTo
    {
        return $this->belongsTo(VirtualServerModel::class, 'virtual_server_id');
    }

    protected static function newFactory(): VirtualServerVersionFactory
    {
        return VirtualServerVersionFactory::new();
    }
}
