<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Concerns;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Cortex\Support\Owners;

/**
 * Input schemas the virtual agent tools share: the agent payload of the
 * create and update tools, and the owner fields every tool that names, lists
 * or creates virtual agents takes.
 */
trait DescribesVirtualAgentPayload
{
    /**
     * The owner pair that names a virtual agent beside its slug: a lookup
     * key only, never a change of owner.
     *
     * @return array<string, Type>
     */
    private function ownerLookupSchema(JsonSchema $schema): array
    {
        return [
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('The agent\'s owner type (a morph alias or model class name), with owner_id, when the agent has an owner. Leave both out for an unowned agent. Only looks the agent up: its owner never changes.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The agent\'s owner id, with owner_type.'),
        ];
    }

    /**
     * The owner a new virtual agent belongs to.
     *
     * @return array<string, Type>
     */
    private function ownerCreateSchema(JsonSchema $schema): array
    {
        return [
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('The owner type (a morph alias or model class name) to create the agent for, with owner_id. Leave both out for an unowned agent. The slug is unique within the owner, and the owner never changes.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The owner id, with owner_type.'),
        ];
    }

    /**
     * The owner scope of a list of virtual agents: one owner, none, or every
     * owner.
     *
     * @return array<string, Type>
     */
    private function ownerScopeSchema(JsonSchema $schema): array
    {
        return [
            'owner_type' => $schema->string()->max(Owners::TYPE_LENGTH)
                ->description('List the virtual agents of this owner type (a morph alias or model class name) and owner_id. Without both, only unowned virtual agents are listed. With all_owners, owner_type alone filters by owner type.'),
            'owner_id' => $schema->string()->max(Owners::ID_LENGTH)
                ->description('The owner id, with owner_type. Not allowed with all_owners.'),
            'all_owners' => $schema->boolean()
                ->description('List every owner\'s virtual agents and the unowned ones. Needs the global cortex.virtual-agents.view ability. Defaults to false.'),
        ];
    }

    /**
     * Schema for the virtual agent fields shared by the create and update tools.
     *
     * @return array<string, Type>
     */
    private function agentPayloadSchema(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('Optional description of the agent\'s purpose. Also shown to parent agents when this agent is a sub-agent.'),
            'provider' => $schema->string()->description('AI provider name (e.g. anthropic, openai). Defaults to the app\'s ai.default config.'),
            'model' => $schema->string()->description('Model identifier for the provider.'),
            'settings' => $schema->object([
                'temperature' => $schema->number()->description('Sampling temperature (0-2).'),
                'max_steps' => $schema->integer()->description('Maximum agentic tool-use steps.'),
                'max_tokens' => $schema->integer()->description('Maximum output tokens.'),
                'top_p' => $schema->number()->description('Nucleus sampling threshold (0-1).'),
            ])->description('Generation settings.'),
            'tools' => $schema->array()->items($schema->string())
                ->description('Registered tool names available to the agent. Replaces the whole list.'),
            'sub_agents' => $schema->array()->items($schema->string())
                ->description('Slugs of virtual agents to delegate to as sub-agents. Replaces the whole list.'),
            'concrete_sub_agents' => $schema->array()->items($schema->string())
                ->description('Names of registered concrete agents to delegate to as sub-agents. Replaces the whole list.'),
        ];
    }
}
