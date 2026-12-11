<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Data\Missing;

/**
 * Input for UpdateVirtualServerAction: the fields to change. Fields left out
 * are kept; a list given replaces the current one.
 *
 * The server's slug and owner never change here (`owner_type` and
 * `owner_id` only name the server to update). Validate against the server
 * (`rules($server)`): virtual agent slugs resolve within its owner first,
 * then among unowned agents, and the lists the input leaves out keep their
 * entries when MCP names are compared across the lists.
 */
final readonly class UpdateVirtualServerData extends Data
{
    /**
     * @param  list<string>|Missing  $tools
     * @param  list<string>|Missing  $virtualAgents
     * @param  list<string>|Missing  $concreteAgents
     */
    public function __construct(
        public string|Missing $name = new Missing,
        public string|null|Missing $description = new Missing,
        public array|Missing $tools = new Missing,
        public array|Missing $virtualAgents = new Missing,
        public array|Missing $concreteAgents = new Missing,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?VirtualServerModel $server = null): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            ...CreateVirtualServerData::entryRules($server === null ? '' : $server->owner_key, $server),
        ];
    }
}
