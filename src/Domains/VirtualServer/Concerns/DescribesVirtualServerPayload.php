<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Concerns;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Cortex\Support\Owners;

/**
 * Input schemas the virtual server tools share: the slug and owner pair that
 * name a server, the owner a new server belongs to, the owner scope of the
 * list, and the server payload of the create and update tools.
 */
trait DescribesVirtualServerPayload
{
    /**
     * The slug and owner pair that name a virtual server: a lookup key only,
     * never a change of owner.
     *
     * @return array<string, Type>
     */
    private function serverLookupSchema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->description('The virtual server slug.')->required(),
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('The server\'s owner type (a morph alias or model class name), with owner_id, when the server has an owner. Leave both out for an unowned server. Only looks the server up: its owner never changes.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The server\'s owner id, with owner_type.'),
        ];
    }

    /**
     * The owner a new virtual server belongs to.
     *
     * @return array<string, Type>
     */
    private function ownerCreateSchema(JsonSchema $schema): array
    {
        return [
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('The owner type (a morph alias or model class name) to create the server for, with owner_id. Leave both out for an unowned server. The slug is unique within the owner, and the owner never changes.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The owner id, with owner_type.'),
        ];
    }

    /**
     * The owner scope of a list of virtual servers: one owner, none, or
     * every owner.
     *
     * @return array<string, Type>
     */
    private function ownerScopeSchema(JsonSchema $schema): array
    {
        return [
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('List the virtual servers of this owner type (a morph alias or model class name) and owner_id. Without both, only unowned virtual servers are listed. With all_owners, owner_type alone filters by owner type.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The owner id, with owner_type. Not allowed with all_owners.'),
            'all_owners' => $schema->boolean()
                ->description('List every owner\'s virtual servers and the unowned ones. Needs the global cortex.virtual-servers.view ability. Defaults to false.'),
        ];
    }

    /**
     * The virtual server fields shared by the create and update tools.
     *
     * @return array<string, Type>
     */
    private function serverPayloadSchema(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('Optional description of the server\'s purpose.'),
            'tools' => $schema->array()->items($schema->string())
                ->description('Names of registered tools offered to agents that the server exposes, each a valid MCP name (letters, numbers, dashes, underscores, up to 64). Cortex\'s own management and history tools are refused, and no two entries across tools, virtual_agents and concrete_agents may share a name. Replaces the whole list.'),
            'virtual_agents' => $schema->array()->items($schema->string())
                ->description('Slugs of virtual agents the server exposes as tools, looked up within the server\'s owner first, then among unowned agents. Replaces the whole list.'),
            'concrete_agents' => $schema->array()->items($schema->string())
                ->description('Names of registered concrete agents the server exposes as tools. Replaces the whole list.'),
        ];
    }
}
