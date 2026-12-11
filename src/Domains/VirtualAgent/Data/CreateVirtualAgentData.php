<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\SubAgentSlugsExist;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreateVirtualAgentAction: the agent, its owner when it has one,
 * its prompt (published as version 1), and the tools and sub-agents it may
 * use.
 *
 * `ownerType` and `ownerId` are the stored pair: the owner's morph class and
 * key (`ownerInput()` gives them for an owner model). Validate with the owner
 * they name (`rules($owner)`): the slug is unique among that owner's agents
 * (or among unowned agents), sub-agents resolve within the owner first, then
 * among unowned agents (an unowned agent may name unowned agents only,
 * D-017), and an owner's agent may not take the slug of an unowned sub-agent
 * one of the owner's agents already uses, which it would shadow (AC 11).
 */
final readonly class CreateVirtualAgentData extends Data
{
    /**
     * @param  array<string, int|float>|null  $settings
     * @param  list<string>  $tools
     * @param  list<string>  $subAgents
     * @param  list<string>  $concreteSubAgents
     */
    public function __construct(
        public string $name,
        public string $slug,
        public string $instructions,
        public ?string $description = null,
        public ?string $provider = null,
        public ?string $model = null,
        public ?array $settings = null,
        public array $tools = [],
        public array $subAgents = [],
        public array $concreteSubAgents = [],
        public ?string $ownerType = null,
        public ?string $ownerId = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?Model $owner = null): array
    {
        $ownerKey = Owners::keyFor($owner);

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique(VirtualAgentModel::class, 'slug')->where('owner_key', $ownerKey),
                SubAgentSlugsExist::notShadowing($ownerKey),
            ],
            'owner_type' => ['nullable', 'required_with:owner_id', 'string', 'max:'.Owners::TYPE_LENGTH, Owners::typeRule()],
            'owner_id' => ['nullable', 'required_with:owner_type', 'string', 'max:'.Owners::ID_LENGTH],
            'description' => ['nullable', 'string'],
            'instructions' => ['required', 'string'],
            'provider' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'settings' => ['nullable', 'array:temperature,max_steps,max_tokens,top_p'],
            'settings.temperature' => ['sometimes', 'numeric', 'between:0,2'],
            'settings.max_steps' => ['sometimes', 'integer', 'min:1'],
            'settings.max_tokens' => ['sometimes', 'integer', 'min:1'],
            'settings.top_p' => ['sometimes', 'numeric', 'between:0,1'],
            'tools' => ['sometimes', 'array'],
            'tools.*' => ['string', Rule::in(app(ToolRegistry::class)->names())],
            'sub_agents' => ['sometimes', 'array'],
            'sub_agents.*' => ['string', 'distinct', new SubAgentSlugsExist($ownerKey)],
            'concrete_sub_agents' => ['sometimes', 'array'],
            'concrete_sub_agents.*' => ['string', 'distinct', Rule::in(app(AgentRegistry::class)->names())],
        ];
    }

    /**
     * The stored owner pair of an owner, as input: its morph class and its
     * key (a request may name it by route key), or nulls for none.
     *
     * @return array{owner_type: string|null, owner_id: string|null}
     */
    public static function ownerInput(?Model $owner): array
    {
        if ($owner === null) {
            return ['owner_type' => null, 'owner_id' => null];
        }

        /** @var int|string $id */
        $id = $owner->getKey();

        return ['owner_type' => $owner->getMorphClass(), 'owner_id' => (string) $id];
    }
}
