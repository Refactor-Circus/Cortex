<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Data;

use Closure;
use RefactorCircus\Cortex\Support\Owners;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListVirtualAgentsAction: the page to show. `summary` is for
 * lists that show each agent's published version number only: the version
 * content and sub-agents are not loaded. It is never read from input.
 *
 * `allOwners` (`all_owners`) lists every owner's agents and the unowned ones
 * together (D-011), only to callers holding the global
 * `cortex.virtual-agents.view` ability (D-015); with it, `ownerType`
 * (`owner_type`) keeps the agents of that owner type alone, and an
 * `owner_id` is refused. Without it, the action lists one owner's agents, or
 * the unowned ones, by the owner it is given.
 */
final readonly class ListVirtualAgentsData extends Data
{
    public function __construct(
        public int $perPage = 15,
        public ?int $page = null,
        public bool $summary = false,
        public bool $allOwners = false,
        public ?string $ownerType = null,
    ) {}

    /**
     * How the list pages; its tool states the same limits.
     */
    public static function pagination(): Pagination
    {
        return Pagination::pages();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return self::pagination()->rules() + self::ownerScopeRules();
    }

    /**
     * The rules of the owner scope a list of virtual agents takes, shared by
     * the agent list, search and the runnable agents: a boolean `all_owners`
     * (`true`/`false` from a query string too), an `owner_type` to filter it
     * by, and no `owner_id` beside it.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function ownerScopeRules(): array
    {
        return [
            'all_owners' => ['sometimes', self::booleanRule()],
            'owner_type' => ['sometimes', 'nullable', 'string', 'max:'.Owners::TYPE_LENGTH, Owners::typeRule()],
            'owner_id' => ['prohibited_if_accepted:all_owners'],
        ];
    }

    /**
     * Laravel's `boolean` rule, also taking the `true` and `false` a query
     * string sends.
     *
     * @return Closure(string, mixed, Closure): void
     */
    private static function booleanRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                $fail('The :attribute field must be true or false.');
            }
        };
    }
}
