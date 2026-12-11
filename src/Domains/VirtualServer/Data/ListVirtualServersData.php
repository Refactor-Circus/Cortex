<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ListVirtualAgentsData;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListVirtualServersAction: the page to show.
 *
 * `allOwners` (`all_owners`) lists every owner's servers and the unowned
 * ones together (NEX-11 D-011), only to callers holding the global
 * `cortex.virtual-servers.view` ability (D-015); with it, `ownerType`
 * (`owner_type`) keeps the servers of that owner type alone, and an
 * `owner_id` is refused. Without it, the action lists one owner's servers,
 * or the unowned ones, by the owner it is given.
 */
final readonly class ListVirtualServersData extends Data
{
    public function __construct(
        public int $perPage = 15,
        public ?int $page = null,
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
     * The page rules and the owner scope rules virtual agent lists take.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return self::pagination()->rules() + ListVirtualAgentsData::ownerScopeRules();
    }
}
