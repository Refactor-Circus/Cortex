<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Support\Authorization;

use RefactorCircus\Keystone\Authorization\Abilities;

/**
 * The abilities Cortex's bundled policies check, declared in Keystone's
 * `Abilities` registry from `CortexServiceProvider::boot()`, so a role store
 * can list and grant them.
 *
 * Most Cortex records have no owner, so their abilities are asked globally
 * (no scope). A redirect domain's, a virtual agent's and a virtual server's
 * are asked in the record's owner (an organization, a user) when it has one,
 * where a global grant counts too.
 *
 * `grantTo` names the default roles a role store may seed with each ability:
 * `admin` gets every ability but the install-wide trust settings (changing an
 * MCP server's tool list, and adding or removing redirect domains, which
 * decide where OAuth clients may send their codes); `member` may browse the
 * virtual and concrete agents. Anything else is for the application to grant.
 */
final class CortexAbilities
{
    /**
     * Every ability Cortex declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        'cortex.virtual-agents.view' => 'View virtual agents and their prompt versions.',
        'cortex.virtual-agents.create' => 'Create virtual agents.',
        'cortex.virtual-agents.update' => 'Edit virtual agents, and add and publish their prompt versions.',
        'cortex.virtual-agents.delete' => 'Delete virtual agents.',
        'cortex.virtual-agents.run' => 'Run virtual agents, which calls their provider and tools.',
        'cortex.concrete-agents.view' => 'View concrete agents, their overrides and prompt versions.',
        'cortex.concrete-agents.update' => "Override a concrete agent's prompt and toolset, and add and publish its prompt versions.",
        'cortex.concrete-agents.delete' => "Remove a concrete agent's override.",
        'cortex.concrete-agents.run' => 'Run concrete agents, which calls their provider and tools.',
        'cortex.tools.view' => 'View registered tools and their description overrides.',
        'cortex.tools.update' => "Override a tool's description, and add and publish its versions.",
        'cortex.tools.delete' => "Remove a tool's description override.",
        'cortex.servers.view' => 'View registered MCP servers and their instruction overrides.',
        'cortex.servers.update' => "Override an MCP server's instructions, and add and publish their versions.",
        'cortex.servers.delete' => "Remove an MCP server's instruction override.",
        'cortex.servers.manage-tools' => "Override or clear an MCP server's tool list, putting any registered tool in front of its clients.",
        'cortex.redirect-domains.view' => 'View the domains MCP clients may register OAuth redirect URIs on.',
        'cortex.redirect-domains.create' => 'Add redirect domains.',
        'cortex.redirect-domains.delete' => 'Remove redirect domains.',
        'cortex.settings.view' => "View Cortex's settings summary: providers, models and registry counts.",
        'cortex.audit.view' => "Read Cortex's whole history in the audit log.",
        'cortex.virtual-servers.view' => 'View virtual MCP servers and their instruction versions.',
        'cortex.virtual-servers.create' => 'Create virtual MCP servers.',
        'cortex.virtual-servers.update' => 'Edit virtual MCP servers, and add and publish their instruction versions.',
        'cortex.virtual-servers.delete' => 'Delete virtual MCP servers.',
        'cortex.virtual-servers.connect' => 'Connect to virtual MCP servers as an MCP client, and list and call the tools and agents they expose.',
    ];

    /**
     * Abilities the default `admin` role does not get: the install-wide trust
     * settings.
     *
     * @var array<int, string>
     */
    private const array NOT_FOR_ADMIN = [
        'cortex.servers.manage-tools',
        'cortex.redirect-domains.create',
        'cortex.redirect-domains.delete',
    ];

    /**
     * What the default `member` role holds.
     *
     * @var array<int, string>
     */
    private const array FOR_MEMBER = ['cortex.virtual-agents.view', 'cortex.concrete-agents.view'];

    /**
     * Define every Cortex ability in the registry. One already there is left
     * alone, so booting the provider again defines nothing twice.
     */
    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            if ($abilities->has($ability)) {
                continue;
            }

            $abilities->define($ability, $description, self::grantTo($ability));
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return array<int, string>
     */
    public static function grantTo(string $ability): array
    {
        $roles = [];

        if (! in_array($ability, self::NOT_FOR_ADMIN, true)) {
            $roles[] = 'admin';
        }

        if (in_array($ability, self::FOR_MEMBER, true)) {
            $roles[] = 'member';
        }

        return $roles;
    }
}
