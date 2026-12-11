<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntries;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualServerEntryRule;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreateVirtualServerAction: the server, its owner when it has one,
 * and the registered tools, virtual agents and concrete agents it exposes.
 * A new server has no instructions: it is served once a version of them is
 * published.
 *
 * `ownerType` and `ownerId` are the stored pair: the owner's morph class and
 * key (`ownerInput()` gives them for an owner model). Validate with the owner
 * they name (`rules($owner)`): the slug is unique among that owner's servers
 * (or among unowned servers), and virtual agent slugs resolve within the
 * owner first, then among unowned agents, so an unowned server lists unowned
 * agents only (NEX-11 D-017). Every entry's MCP name must be valid, and no
 * two entries across the lists may share one (`VirtualServerEntryRule`).
 */
final readonly class CreateVirtualServerData extends Data
{
    /**
     * @param  list<string>  $tools
     * @param  list<string>  $virtualAgents
     * @param  list<string>  $concreteAgents
     */
    public function __construct(
        public string $name,
        public string $slug,
        public ?string $description = null,
        public array $tools = [],
        public array $virtualAgents = [],
        public array $concreteAgents = [],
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
                Rule::unique(VirtualServerModel::class, 'slug')->where('owner_key', $ownerKey),
            ],
            'owner_type' => ['nullable', 'required_with:owner_id', 'string', 'max:'.Owners::TYPE_LENGTH, Owners::typeRule()],
            'owner_id' => ['nullable', 'required_with:owner_type', 'string', 'max:'.Owners::ID_LENGTH],
            'description' => ['nullable', 'string'],
            ...self::entryRules($ownerKey),
        ];
    }

    /**
     * The rules of the three lists of a server of the given owner, shared
     * with the update (`$server` is the server it changes, whose lists stand
     * in for those the input leaves out).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function entryRules(string $ownerKey, ?VirtualServerModel $server = null): array
    {
        $entries = app(VirtualServerEntries::class);

        return [
            'tools' => ['sometimes', 'array'],
            'tools.*' => ['string', 'distinct', Rule::in($entries->offeredTools()), new VirtualServerEntryRule('tools', $ownerKey, $server)],
            'virtual_agents' => ['sometimes', 'array'],
            'virtual_agents.*' => ['string', 'distinct', new VirtualServerEntryRule('virtual_agents', $ownerKey, $server)],
            'concrete_agents' => ['sometimes', 'array'],
            'concrete_agents.*' => ['string', 'distinct', Rule::in($entries->concreteAgents()), new VirtualServerEntryRule('concrete_agents', $ownerKey, $server)],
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
