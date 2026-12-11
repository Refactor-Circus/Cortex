<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Support\Tables;

/**
 * The `exists` rule for each `sub_agents.*` slug, answered from one query for
 * the whole list rather than one per slug. Errors keep `exists`' key and
 * message (`sub_agents.0`: "The selected sub_agents.0 is invalid.").
 *
 * A slug exists when an agent of the parent's owner (`$ownerKey`) or an
 * unowned agent has it, so another owner's agent is refused, and an
 * unowned parent (`''`) may name unowned agents only (D-017).
 *
 * An instance belongs to one validation: build a new one in each `rules()`.
 */
final class SubAgentSlugsExist implements DataAwareRule, ValidationRule
{
    /**
     * @param  string  $ownerKey  the parent agent's `owner_key`, `''` when unowned
     */
    public function __construct(private readonly string $ownerKey = '') {}

    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * @var array<string, true>|null
     */
    private ?array $existing = null;

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;
        $this->existing = null;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! isset($this->existing()[$value])) {
            $fail('validation.exists')->translate();
        }
    }

    /**
     * The rule for the slug of an owner's new agent: it may not take the
     * slug of an unowned agent that one of the owner's agents already has as
     * a sub-agent. Sub-agents resolve within the owner first, so the new
     * agent would shadow it (AC 11). Unowned agents shadow nothing.
     *
     * @param  string  $ownerKey  the new agent's `owner_key`, `''` when unowned
     * @return Closure(string, mixed, Closure): void
     */
    public static function notShadowing(string $ownerKey): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($ownerKey): void {
            if (is_string($value) && self::shadows($ownerKey, $value)) {
                $fail('The :attribute is the slug of an unowned sub-agent one of this owner\'s agents uses; an agent of the owner would shadow it.');
            }
        };
    }

    /**
     * The rule for each `sub_agents.*` slug an owner's existing agent is
     * given: the slug may not name an agent the owner owns while one of the
     * owner's agents still uses the unowned agent of that slug, which the
     * owner's agent already shadows (AC 11). Unowned agents shadow nothing.
     *
     * @param  string  $ownerKey  the parent agent's `owner_key`, `''` when unowned
     * @return Closure(string, mixed, Closure): void
     */
    public static function notShadowed(string $ownerKey): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($ownerKey): void {
            if (! is_string($value) || ! self::shadows($ownerKey, $value)) {
                return;
            }

            if (VirtualAgentModel::query()->where('owner_key', $ownerKey)->where('slug', $value)->exists()) {
                $fail('The :attribute names an agent of this owner that shadows the unowned agent of that slug, which one of the owner\'s agents uses.');
            }
        };
    }

    /**
     * Whether one of the owner's agents has the unowned agent of this slug
     * as a sub-agent.
     */
    private static function shadows(string $ownerKey, string $slug): bool
    {
        if ($ownerKey === '') {
            return false;
        }

        return VirtualAgentModel::query()
            ->where('owner_key', '')
            ->where('slug', $slug)
            ->whereIn('id', DB::table(Tables::name('virtual_agent_sub_agents'))
                ->select('sub_agent_id')
                ->whereIn('virtual_agent_id', VirtualAgentModel::query()->select('id')->where('owner_key', $ownerKey)))
            ->exists();
    }

    /**
     * @return array<string, true>
     */
    private function existing(): array
    {
        if ($this->existing !== null) {
            return $this->existing;
        }

        $selected = $this->data['sub_agents'] ?? [];
        $slugs = is_array($selected) ? array_values(array_unique(array_filter($selected, is_string(...)))) : [];

        $existing = $slugs === [] ? [] : VirtualAgentModel::query()
            ->whereIn('owner_key', array_values(array_unique(['', $this->ownerKey])))
            ->whereIn('slug', $slugs)
            ->pluck('slug')
            ->all();

        $this->existing = [];

        foreach ($existing as $slug) {
            $this->existing[(string) $slug] = true;
        }

        return $this->existing;
    }
}
