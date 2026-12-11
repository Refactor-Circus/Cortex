<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for SearchAgentsAction: the text agent names (and virtual agent
 * slugs) must contain. It arrives as the `q` input.
 *
 * `allOwners` and `ownerType` scope the virtual agents searched as they
 * scope the agent list (`ListVirtualAgentsData::ownerScopeRules()`).
 */
final readonly class SearchAgentsData extends Data
{
    public function __construct(
        public string $query,
        public bool $allOwners = false,
        public ?string $ownerType = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'q' => ['required', 'string', 'max:255'],
            ...ListVirtualAgentsData::ownerScopeRules(),
        ];
    }

    /**
     * The query is read from the `q` input.
     *
     * @param  array<array-key, mixed>  $validated
     * @return array<array-key, mixed>
     */
    protected static function prepare(array $validated): array
    {
        if (array_key_exists('q', $validated)) {
            $validated['query'] = $validated['q'];
        }

        return $validated;
    }
}
