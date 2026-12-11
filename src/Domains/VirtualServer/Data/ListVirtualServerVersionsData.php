<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListVirtualServerVersionsAction: the page of versions to show,
 * newest first.
 */
final readonly class ListVirtualServerVersionsData extends Data
{
    public function __construct(
        public int $perPage = 15,
        public ?int $page = null,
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
        return self::pagination()->rules();
    }
}
