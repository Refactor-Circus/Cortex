<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ReassignVirtualServersAction: the ids of the virtual servers to
 * move to the owner the action is given.
 */
final readonly class ReassignVirtualServersData extends Data
{
    /**
     * @param  list<string>  $serverIds
     */
    public function __construct(
        public array $serverIds,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'server_ids' => ['required', 'array', 'min:1'],
            'server_ids.*' => ['string', 'distinct'],
        ];
    }
}
