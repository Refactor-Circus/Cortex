<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A virtual server with its three lists and, per list, the entries that
 * went stale since they were listed (`missing`, D-016): always present,
 * empty lists when nothing is stale.
 *
 * @mixin VirtualServerModel
 */
final class VirtualServerResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The server\'s ULID, which MCP clients connect with (`mcp/virtual/{id}`).')->required(),
            'name' => $schema->string()->required(),
            'slug' => $schema->string()->required(),
            'owner_type' => $schema->string()->nullable()->description('The owner\'s morph type, null when the server has no owner.')->required(),
            'owner_id' => $schema->string()->nullable()->description('The owner\'s key, null when the server has no owner.')->required(),
            'description' => $schema->string()->nullable()->required(),
            'published_version' => $schema->integer()->nullable()->description('The published instructions version number, null while none is published.')->required(),
            'tools' => $schema->array()->items($schema->string())->description('Registered tool names.')->required(),
            'virtual_agents' => $schema->array()->items($schema->string())->description('Virtual agent slugs, of the server\'s owner or unowned.')->required(),
            'concrete_agents' => $schema->array()->items($schema->string())->description('Registered concrete agent names.')->required(),
            'missing' => $schema->object([
                'tools' => $schema->array()->items($schema->string())->description('Listed tools no longer offered to agents.')->required(),
                'virtual_agents' => $schema->array()->items($schema->string())->description('Ids of listed virtual agents deleted since.')->required(),
                'concrete_agents' => $schema->array()->items($schema->string())->description('Listed concrete agents no longer registered.')->required(),
            ])->description('The stale entries of each list, which the server skips.')->required(),
            'created_at' => $schema->string()->nullable()->required(),
            'updated_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entries = app(VirtualServerEntries::class);

        /** @var VirtualServerModel $server */
        $server = $this->resource;

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'owner_type' => $this->owner_type,
            'owner_id' => $this->owner_id,
            'description' => $this->description,
            'published_version' => $this->publishedVersion?->version,
            'tools' => array_values($this->tools),
            'virtual_agents' => $entries->virtualAgentSlugs($server),
            'concrete_agents' => array_values($this->concrete_agents),
            'missing' => $entries->missing($server),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
