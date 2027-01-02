<?php

declare(strict_types=1);

use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentOverrideDeletedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentToolsUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverridePolicy;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverrideVersionPolicy;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\ConcreteServerToolsClearedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\ConcreteServerToolsUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionDeletedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpInstructionVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Policies\McpInstructionPolicy;
use RefactorCircus\Cortex\Domains\ConcreteServer\Policies\McpInstructionVersionPolicy;
use RefactorCircus\Cortex\Domains\RedirectDomain\Events\RedirectDomainCreatedActionEvent;
use RefactorCircus\Cortex\Domains\RedirectDomain\Events\RedirectDomainDeletedActionEvent;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\RedirectDomain\Policies\RedirectDomainPolicy;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionDeletedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Events\ToolDescriptionVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel;
use RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionPolicy;
use RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionVersionPolicy;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\AgentsSearchedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy;
use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentVersionPolicy;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerPolicy;
use RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerVersionPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of Cortex's records is stored in. Set these before
    | running the migrations: the migrations, models, validation rules and
    | queries all read them. Keys left out keep their default.
    |
    | virtual_agent_sub_agents: The pivot linking a virtual agent to the
    |                           virtual agents it may call as sub-agents.
    | virtual_server_agents:    The pivot linking a virtual MCP server to the
    |                           virtual agents it exposes. A deleted agent's
    |                           row stays, so the server reports it missing.
    |
    */

    'tables' => [
        'virtual_agents' => 'cortex_virtual_agents',
        'virtual_agent_versions' => 'cortex_virtual_agent_versions',
        'virtual_agent_sub_agents' => 'cortex_virtual_agent_sub_agents',
        'tool_descriptions' => 'cortex_tool_descriptions',
        'tool_description_versions' => 'cortex_tool_description_versions',
        'mcp_instructions' => 'cortex_mcp_instructions',
        'mcp_instruction_versions' => 'cortex_mcp_instruction_versions',
        'concrete_agent_overrides' => 'cortex_concrete_agent_overrides',
        'concrete_agent_override_versions' => 'cortex_concrete_agent_override_versions',
        'redirect_domains' => 'cortex_redirect_domains',
        'virtual_servers' => 'cortex_virtual_servers',
        'virtual_server_versions' => 'cortex_virtual_server_versions',
        'virtual_server_agents' => 'cortex_virtual_server_agents',
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth Redirect Domains
    |--------------------------------------------------------------------------
    |
    | MCP clients register themselves through laravel/mcp's dynamic client
    | registration (Mcp::oauthRoutes()), which only accepts redirect URIs on
    | the origins in `mcp.redirect_domains`. While this is enabled, Cortex
    | also accepts every origin stored in its redirect domains table, managed
    | through the JSON API ({prefix}/redirect-domains) and the MCP tools, so a
    | new client needs no deploy. A domain may belong to an owner
    | (Roster adds them per organization and per user) or to none.
    |
    | Registration is anonymous: any client may register on any allowed
    | origin, whoever added it. Users still approve each client on the OAuth
    | consent screen. The JSON API and MCP tools that manage the list follow
    | the RedirectDomainModel policy (under Policies, below) and your route
    | middleware, so keep auth middleware in front of them. The configured domains, `*` and
    | localhost keep working as laravel/mcp documents; only config can allow
    | `*`. Set this to false to use the configured domains alone.
    |
    */

    'redirect_domains' => [
        'enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Publication Cache
    |--------------------------------------------------------------------------
    |
    | Published virtual agent prompts, tool description overrides, MCP server
    | instruction overrides and concrete agent overrides are cached so agent runs and MCP listings don't
    | hit the database on every request; the publishing actions invalidate
    | explicitly. When Redis is
    | available it is preferred and read via Cache::flexible()
    | (fresh/stale seconds below); any other store caches
    | until invalidation. Set `store` to pin a store, or
    | `enabled` to false to read straight from the
    | database on every pull.
    |
    | On Redis a publish clears the key, but a read or background refresh
    | already under way can write the previous content back, so a publish
    | may take up to `fresh` seconds to reach every worker. Lower `fresh`
    | (or pin a non-Redis `store`) where a publish must show at once.
    |
    */

    'cache' => [
        'enabled' => true,
        'store' => null,
        'fresh' => 300,
        'stale' => 86400,
    ],

    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    |
    | The providers (and models) offered when configuring an agent, keyed by
    | provider name with a list of model names. Leave empty to offer every
    | text-capable provider configured for laravel/ai along with the
    | models it declares (default, smartest, cheapest).
    |
    */

    'providers' => [
        // 'anthropic' => ['claude-sonnet-5-5', 'claude-opus-5-5'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tools
    |--------------------------------------------------------------------------
    |
    | Tools available to agents. Each class must implement
    | Laravel\Ai\Contracts\Tool or extend Laravel\Mcp\Server\Tool (MCP tools
    | are wrapped for agent use automatically). String keys set the tool's
    | registered name; unkeyed entries derive it from the tool itself.
    | An array entry sets tags too. Tools may also be registered at runtime
    | via Cortex::tools()->register($name, $class, $tags).
    |
    */

    'tools' => [
        // 'search' => \App\Ai\Tools\SearchTool::class,
        // \App\Mcp\Tools\LookupTool::class,
        // 'lookup' => ['class' => \App\Mcp\Tools\LookupTool::class, 'tags' => ['catalog']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tool Tags
    |--------------------------------------------------------------------------
    |
    | Tags group tools; the tools API and MCP tool filter by one. A tool
    | gets the tags given when it is registered (the `tags` of an array
    | entry above, or register($name, $class, $tags)) plus one per matching
    | namespace pattern below, where `{tag}` stands for one namespace
    | segment: `App\Domains\{tag}\` tags App\Domains\Order\...\ShowOrderTool
    | as `order`. Tags are kebab-cased.
    |
    */

    'tool_tags' => [
        'namespaces' => [
            'App\\Domains\\{tag}\\',
            'App\\Modules\\{tag}\\',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Concrete Agents
    |--------------------------------------------------------------------------
    |
    | Class-based agents to manage in Cortex. Each class must implement
    | Laravel\Ai\Contracts\Agent. Registered agents can be run and attached
    | to virtual agents as sub-agents. Extend RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent (or
    | use the HasCortexOverrides trait) so the prompt and toolset published
    | in Cortex replace the ones declared in code. String keys set the
    | agent's registered name; unkeyed entries derive it from the class
    | basename. Agents may also be registered at runtime via
    | Cortex::agents()->register($name, $class).
    |
    */

    'agents' => [
        // 'triage' => \App\Ai\Agents\TriageAgent::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP API Routes
    |--------------------------------------------------------------------------
    |
    | Whether the Cortex management API routes load, and the prefix and
    | middleware applied to them, which the audit history route at
    | {prefix}/history shares (see Keen history below).
    |
    | enabled:    true (the default) or false, from CORTEX_ROUTES_ENABLED.
    | prefix:     The URL prefix, `cortex` by default.
    | middleware: The routes manage and execute agents, so they run behind
    |             `auth:api` by default, Laravel Passport's guard (run
    |             `php artisan passport:install`, put the `api` guard on the
    |             `passport` driver in config/auth.php and add HasApiTokens
    |             to your user model). Keep an authentication middleware
    |             here: to use another guard, replace the entry, e.g.
    |             ['api', 'auth:sanctum']. A browser front end signs its
    |             users in to that guard with Passport's `laravel_token`
    |             cookie (CreateFreshApiToken).
    |
    | The package's openapi.json documents every route, and client/ holds the
    | typed TypeScript client generated from it (@refactor-circus/cortex-client,
    | paths relative to the prefix). Regenerate both with
    | `composer client:generate` after changing a route.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('CORTEX_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'cortex',
        'middleware' => ['api', 'auth:api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Servers
    |--------------------------------------------------------------------------
    |
    | Cortex registers its MCP server on two transports.
    |
    | web:   Streamable HTTP at `mcp/cortex`, on by default
    |        (CORTEX_MCP_WEB_ENABLED). It manages and executes agents, so it
    |        runs behind `auth:api` (Passport) by default, as the API routes
    |        do. Keep an authentication middleware here: to use another
    |        guard, replace the entry, e.g. ['api', 'auth:sanctum'].
    | local: `php artisan mcp:start cortex`, over stdio. On only when
    |        APP_ENV is `local` (CORTEX_MCP_LOCAL_ENABLED overrides it). It
    |        has no signed-in user, so with authorization on its tools
    |        refuse every call the bundled policies decide.
    |
    | The `servers` list holds MCP server classes whose instructions Cortex
    | manages (versioned overrides replacing the code-declared value when
    | published) and whose tool list it can override (see the updateTools
    | ability under Policies). Cortex's own server is always registered as
    | 'cortex', and its tools cannot be overridden.
    | String keys set the server's registered name; unkeyed entries
    | derive it from the class. Servers may also be registered at
    | runtime via Cortex::servers()->register($name, $class).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('CORTEX_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/cortex',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('CORTEX_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'cortex',
        ],
        'servers' => [
            // 'support' => \App\Mcp\SupportServer::class,
        ],

        /*
        |----------------------------------------------------------------------
        | MCP Warning Rate Limit
        |----------------------------------------------------------------------
        |
        | warning_ttl: How long, in seconds, Cortex stays quiet about a stored
        |              server override it cannot serve as saved once it has
        |              logged it: a stale, failing or ambiguous tool entry,
        |              a tools value that is not a list, the missing `tools`
        |              column, or a failed server context rebuild. Each logs
        |              once per server and entry per window, across requests,
        |              through the publication cache store, so use a store
        |              every node shares. Default 3600 (one hour); values
        |              below 1 count as 1. Lower it while fixing overrides,
        |              raise it to quiet a busy log.
        |
        */

        'warning_ttl' => 3600,

        /*
        |----------------------------------------------------------------------
        | Virtual MCP Servers
        |----------------------------------------------------------------------
        |
        | Serves the MCP servers defined in Cortex's database (the
        | `{prefix}/virtual-servers` API and MCP tools) to MCP clients over
        | Streamable HTTP, one route for all of them: `{route}/{server}`,
        | where `{server}` is the server's ULID, owned or not. The management
        | API still addresses servers by slug and owner.
        |
        | enabled:    false (the default) or true, from
        |             CORTEX_MCP_VIRTUAL_ENABLED. Only a strict true serves.
        | route:      The path prefix, `mcp/virtual` by default; the server's
        |             ULID is appended as `{server}`.
        | middleware: Empty by default, and while it is empty the route is
        |             not registered at all and a warning says why. It must
        |             authenticate: add an authentication middleware, e.g.
        |             ['api', 'auth:api'] (Passport) or ['api', 'auth:sanctum'].
        |             The ULID is not a secret. Every request checks the
        |             `connect` ability on the server for the caller.
        |
        | Exposed tools run as the connecting caller, each with its own
        | authorization, and each exposed agent also checks `run`. Agents
        | spend model tokens: there is no rate limit, cost cap or concurrency
        | limit on them, only the agent's own timeout and a prompt length
        | cap (AgentAsMcpTool::MAX_PROMPT_LENGTH). Grant `connect` and `run`
        | with that cost in mind.
        |
        */

        'virtual' => [
            'enabled' => filter_var(env('CORTEX_MCP_VIRTUAL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/virtual',
            'middleware' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | Whether Cortex's JSON API, MCP tools and history check the policies
    | below and the `cortex.*` abilities (README: "Permissions").
    |
    | enabled: true (the default) or false, from CORTEX_AUTHORIZATION_ENABLED.
    |          This is a security setting. Off, every signed-in caller passes
    |          every Cortex check and can do everything: run agents, change
    |          prompts, server tool lists and redirect domains. The route
    |          and MCP middleware still authenticate them, and guests are
    |          still refused. Turn it off only for an operator-only install
    |          or a trusted server-to-server integration.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('CORTEX_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Policies
    |--------------------------------------------------------------------------
    |
    | The policy the Gate uses for each model. While authorization is on,
    | the JSON API and MCP tools check every call against these, as the
    | authenticated user (or as a guest when nobody is signed in). The
    | bundled policies ask the named `cortex.*` abilities (README:
    | "Permissions"), from the role store or else your Gate; guests are
    | refused. Most records have no owner, so the abilities are asked
    | globally; a redirect domain, virtual agent or virtual server with an
    | owner is asked in the owner's scope, or by `view` / `update` on the
    | owner (a global grant counts for every owner). With authorization off,
    | the bundled policies let every signed-in user in. Versions defer to
    | their virtual agent, virtual server or override: reading one needs
    | `view` on it, adding or publishing one needs `update`.
    | Point a model at your own class to replace its policy; a model left
    | out keeps the bundled policy. A policy of your own without the
    | owner-aware abilities (`viewOwned`, `connectOwned`, ...) refuses every
    | owned record.
    |
    | connect:     The VirtualServerModel ability that lets an MCP client
    |              connect to a virtual server and list and call its tools
    |              (`cortex.virtual-servers.connect`; `connectOwned` for an
    |              owned server).
    |
    | updateTools: The McpInstructionModel ability that overrides or clears a
    |              concrete MCP server's tool list. The bundled policy asks
    |              `cortex.servers.manage-tools`, which the default admin
    |              role is not given: whoever holds it can put any
    |              registered Cortex tool in front of every client of that
    |              server. Outside `local` Cortex logs a warning at boot
    |              while a policy of yours lets guests in. A policy of your
    |              own without an updateTools method denies it. To narrow it
    |              further, extend the bundled policy (README: "Who may
    |              change a server's tools"):
    |
    |              public function updateTools(?Authenticatable $user, McpInstructionModel $instruction): bool
    |              {
    |                  if ($instruction->server === 'billing') {
    |                      return false;
    |                  }
    |
    |                  return parent::updateTools($user, $instruction);
    |              }
    |
    */

    'policies' => [
        VirtualAgentModel::class => VirtualAgentPolicy::class,
        VirtualAgentVersionModel::class => VirtualAgentVersionPolicy::class,
        ConcreteAgentOverrideModel::class => ConcreteAgentOverridePolicy::class,
        ConcreteAgentOverrideVersionModel::class => ConcreteAgentOverrideVersionPolicy::class,
        ToolDescriptionModel::class => ToolDescriptionPolicy::class,
        ToolDescriptionVersionModel::class => ToolDescriptionVersionPolicy::class,
        McpInstructionModel::class => McpInstructionPolicy::class,
        McpInstructionVersionModel::class => McpInstructionVersionPolicy::class,
        RedirectDomainModel::class => RedirectDomainPolicy::class,
        VirtualServerModel::class => VirtualServerPolicy::class,
        VirtualServerVersionModel::class => VirtualServerVersionPolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Auditing
    |--------------------------------------------------------------------------
    |
    | Cortex keeps no audit log of its own: it records through Keen
    | (refactor-circus/keen). Cortex requires it, so Keen is always installed;
    | run Keen's migrations before the first agent run. Keen
    | records every change Cortex makes, every agent run (`virtual_agent.ran`,
    | `concrete_agent.ran`) and every agent tool call to a tool registered
    | with Cortex (`agent_tool_call.recorded`: the tool, its package, the
    | argument names, the duration and whether it failed). It never records
    | agent inputs, responses or tool argument values. Cortex serves its
    | history through Keen (see Keen history below). To drop only the
    | tool-call entries, list AgentToolCallRecordedActionEvent in
    | `keen.ignore`.
    |
    | enabled: true (the default) or false, from CORTEX_AUDIT_ENABLED. Off,
    |          Keen writes no entries for Cortex (changes, agent runs and
    |          agent tool calls alike) and serves no history for it: the
    |          route answers 404 and the history tool is not offered.
    |          Agents and their tools work the same either way.
    |
    | With Laravel Pennant, `audit.enabled` is only the starting value of the
    | `cortex.keen` flag, which then decides, for everyone.
    |
    */

    'audit' => [
        'enabled' => filter_var(env('CORTEX_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Spotlight
    |--------------------------------------------------------------------------
    |
    | refactor-circus/spotlight, the suite's analytics, tracks these events
    | for signed-in users when it is installed. Without it, nothing reads
    | this section.
    |
    | enabled: On by default (CORTEX_SPOTLIGHT_ENABLED). With Laravel Pennant
    |          this is only the starting value of `cortex.spotlight`.
    | events:  The events to track, by class, and the name of each in your
    |          analytics. Each stores the keys of its models and its enums,
    |          numbers and booleans, never text. Remove a line to stop
    |          tracking it, or add any other event of Cortex's, such as a
    |          failed one (`...FailedActionEvent`). `spotlight.events` in
    |          Spotlight's own config wins over this list.
    |
    */

    'spotlight' => [
        'enabled' => filter_var(env('CORTEX_SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'events' => [
            ConcreteAgentRanActionEvent::class => 'Agent Ran',
            VirtualAgentRanActionEvent::class => 'Virtual Agent Ran',
            AgentsSearchedActionEvent::class => 'Agents Searched',
            ConcreteAgentOverrideDeletedActionEvent::class => 'Concrete Agent Override Deleted',
            ConcreteAgentToolsUpdatedActionEvent::class => 'Concrete Agent Tools Updated',
            ConcreteAgentVersionCreatedActionEvent::class => 'Concrete Agent Version Created',
            ConcreteAgentVersionPublishedActionEvent::class => 'Concrete Agent Version Published',
            ConcreteServerToolsUpdatedActionEvent::class => 'Concrete Server Tools Updated',
            ConcreteServerToolsClearedActionEvent::class => 'Concrete Server Tools Cleared',
            McpInstructionVersionCreatedActionEvent::class => 'MCP Instruction Version Created',
            McpInstructionVersionPublishedActionEvent::class => 'MCP Instruction Version Published',
            McpInstructionDeletedActionEvent::class => 'MCP Instruction Deleted',
            ToolDescriptionVersionCreatedActionEvent::class => 'Tool Description Version Created',
            ToolDescriptionVersionPublishedActionEvent::class => 'Tool Description Version Published',
            ToolDescriptionDeletedActionEvent::class => 'Tool Description Deleted',
            RedirectDomainCreatedActionEvent::class => 'Redirect Domain Created',
            RedirectDomainDeletedActionEvent::class => 'Redirect Domain Deleted',
            VirtualAgentCreatedActionEvent::class => 'Virtual Agent Created',
            VirtualAgentUpdatedActionEvent::class => 'Virtual Agent Updated',
            VirtualAgentDeletedActionEvent::class => 'Virtual Agent Deleted',
            VirtualAgentVersionCreatedActionEvent::class => 'Virtual Agent Version Created',
            VirtualAgentVersionPublishedActionEvent::class => 'Virtual Agent Version Published',
            VirtualServerCreatedActionEvent::class => 'Virtual Server Created',
            VirtualServerUpdatedActionEvent::class => 'Virtual Server Updated',
            VirtualServerDeletedActionEvent::class => 'Virtual Server Deleted',
            VirtualServerVersionCreatedActionEvent::class => 'Virtual Server Version Created',
            VirtualServerVersionPublishedActionEvent::class => 'Virtual Server Version Published',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Keen history
    |--------------------------------------------------------------------------
    |
    | Whether Cortex serves its audit history through Keen. Keen reads these
    | strictly: only the boolean true serves, so each is coerced here. Keen's
    | own `keen.history.enabled` switches every package's history off.
    |
    | routes: true (the default) or false, from CORTEX_KEEN_HISTORY_ROUTES:
    |         `GET {prefix}/history` (`cortex.history.index`), behind the
    |         routes' middleware. Read when the routes load, so re-run
    |         `php artisan route:cache` after changing it.
    | mcp:    true (the default) or false, from CORTEX_KEEN_HISTORY_MCP:
    |         `list-cortex-history-tool` on Cortex's MCP server, found
    |         through tool search, while `audit.enabled` is on. It is never
    |         offered to agents.
    |
    | Both need a signed-in user and Cortex's history rule: one record's
    | history needs `view` on it, the whole history `cortex.audit.view`.
    |
    */

    'keen' => [
        'history' => [
            'routes' => filter_var(env('CORTEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
            'mcp' => filter_var(env('CORTEX_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

];
