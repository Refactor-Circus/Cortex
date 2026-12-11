<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A reference to a virtual or concrete agent, as search and the runnable
 * agents list return it: its kind, the key its routes take (a virtual
 * agent's slug, a concrete agent's registered name) and its name. An owned
 * virtual agent also gives its `owner_type` and `owner_id`, which its
 * routes and tools take beside the slug; other agents leave them out.
 *
 * @property array{type: string, key: string, name: string, owner_type?: string, owner_id?: string} $resource
 */
final class AgentReferenceResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(['virtual_agent', 'concrete_agent'])->required(),
            'key' => $schema->string()->required(),
            'name' => $schema->string()->required(),
            'owner_type' => $schema->string()->description('The owner\'s morph type, for an owned virtual agent only.'),
            'owner_id' => $schema->string()->description('The owner\'s key, for an owned virtual agent only.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->resource['type'],
            'key' => $this->resource['key'],
            'name' => $this->resource['name'],
            'owner_type' => $this->when(isset($this->resource['owner_type']), fn (): ?string => $this->resource['owner_type'] ?? null),
            'owner_id' => $this->when(isset($this->resource['owner_id']), fn (): ?string => $this->resource['owner_id'] ?? null),
        ];
    }
}
