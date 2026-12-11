<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;

/**
 * The rule for each entry of one of a virtual server's lists (`tools.*`,
 * `virtual_agents.*`, `concrete_agents.*`), beside the `in` rules that check
 * tools and concrete agents are registered:
 *
 * - a virtual agent slug must name the server owner's agent or an unowned
 *   one (`validation.exists` otherwise, so an unowned server refuses an
 *   owned agent and an owned server another owner's, D-017);
 * - the author must be allowed to view an agent they attach (`view`, or
 *   `viewOwned` for an owned virtual agent);
 * - the entry's MCP name must match `VirtualServerEntries::NAME_PATTERN`;
 * - no entry of an earlier list may have the same MCP name, so the later
 *   field is the one refused. For a partial update, a list left out keeps
 *   the server's current entries and counts wherever it stands.
 *
 * An instance belongs to one validation: build a new one in each `rules()`.
 */
final class VirtualServerEntryRule implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * The MCP names of each list's entries, as given or as stored.
     *
     * @var array<string, list<string>>|null
     */
    private ?array $names = null;

    /**
     * The virtual agents the given slugs resolve to, by slug.
     *
     * @var array<string, VirtualAgentModel>|null
     */
    private ?array $agents = null;

    /**
     * The registered tools a server may list, as keys.
     *
     * @var array<string, int>|null
     */
    private ?array $offered = null;

    private ?VirtualServerEntries $entries = null;

    /**
     * @param  string  $list  one of `VirtualServerEntries::LISTS`
     * @param  string  $ownerKey  the server's `owner_key`, `''` when unowned
     * @param  VirtualServerModel|null  $server  the server being updated, whose lists stand in for those left out
     */
    public function __construct(
        private readonly string $list,
        private readonly string $ownerKey = '',
        private readonly ?VirtualServerModel $server = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;
        $this->names = null;
        $this->agents = null;
        $this->offered = null;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $name = match ($this->list) {
            'tools' => $this->offers($value) ? $this->entries()->toolName($value) : null,
            'virtual_agents' => $this->virtualAgent($value, $fail),
            default => $this->concreteAgent($value, $fail),
        };

        if ($name === null) {
            return;
        }

        if (! VirtualServerEntries::isValidName($name)) {
            $fail("The :attribute is served under the name [{$name}], which is not a valid MCP tool name: use letters, digits, _ and - only, up to 64 characters.");

            return;
        }

        $other = $this->takenBy($name);

        if ($other !== null) {
            $fail("The :attribute is served under the name [{$name}], which an entry of {$other} already has.");
        }
    }

    /**
     * The MCP name of a virtual agent entry, or null once refused.
     */
    private function virtualAgent(string $slug, Closure $fail): ?string
    {
        $agent = $this->agents()[$slug] ?? null;

        if ($agent === null) {
            $fail('validation.exists')->translate();

            return null;
        }

        if (! Gate::allows($agent->owner_type === null ? 'view' : 'viewOwned', $agent)) {
            $fail('The :attribute names a virtual agent you may not view.');

            return null;
        }

        return $slug;
    }

    /**
     * The MCP name of a concrete agent entry, or null when it is not
     * registered (the `in` rule refuses it) or refused.
     */
    private function concreteAgent(string $name, Closure $fail): ?string
    {
        if (! in_array($name, $this->entries()->concreteAgents(), true)) {
            return null;
        }

        if (! Gate::allows('view', ConcreteAgentOverrideModel::query()->firstOrNew(['agent' => $name]))) {
            $fail('The :attribute names a concrete agent you may not view.');

            return null;
        }

        return $name;
    }

    /**
     * The list, before this one or left out of the input, that already has
     * an entry of this name.
     */
    private function takenBy(string $name): ?string
    {
        $position = array_search($this->list, VirtualServerEntries::LISTS, true);

        foreach (VirtualServerEntries::LISTS as $index => $list) {
            $counts = $index < $position || ($index > $position && ! array_key_exists($list, $this->data));

            if ($counts && in_array($name, $this->names()[$list], true)) {
                return $list;
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $entries = $this->entries();
        $tools = $this->given('tools') ?? $this->server?->tools ?? [];
        $concrete = $this->given('concrete_agents') ?? $this->server?->concrete_agents ?? [];
        $slugs = $this->given('virtual_agents');

        return $this->names = [
            'tools' => array_values(array_map(
                $entries->toolName(...),
                array_filter($tools, $this->offers(...)),
            )),
            'virtual_agents' => $slugs === null
                ? ($this->server === null ? [] : $entries->virtualAgentSlugs($this->server))
                : array_map(strval(...), array_keys($this->agents())),
            'concrete_agents' => array_values(array_intersect($concrete, $entries->concreteAgents())),
        ];
    }

    /**
     * Whether a registered tool may be listed, from one read of the offered
     * tools per validation.
     */
    private function offers(string $tool): bool
    {
        $this->offered ??= array_flip($this->entries()->offeredTools());

        return isset($this->offered[$tool]);
    }

    /**
     * @return array<string, VirtualAgentModel>
     */
    private function agents(): array
    {
        return $this->agents ??= $this->entries()->virtualAgents($this->given('virtual_agents') ?? [], $this->ownerKey);
    }

    /**
     * The distinct strings the input gives for a list, or null when it
     * leaves the list out.
     *
     * @return list<string>|null
     */
    private function given(string $list): ?array
    {
        if (! array_key_exists($list, $this->data)) {
            return null;
        }

        $value = $this->data[$list];

        return is_array($value) ? array_values(array_unique(array_filter($value, is_string(...)))) : [];
    }

    private function entries(): VirtualServerEntries
    {
        return $this->entries ??= app(VirtualServerEntries::class);
    }
}
