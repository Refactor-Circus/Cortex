<div align="center">
    <img src="art/icon.png" width="160" alt="Cortex icon">
    <h1>Cortex</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/refactor-circus/cortex"><img src="https://img.shields.io/packagist/v/refactor-circus/cortex.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/cortex"><img src="https://img.shields.io/packagist/php-v/refactor-circus/cortex.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/cortex"><img src="https://badge.laravel.cloud/badge/refactor-circus/cortex?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/refactor-circus/cortex/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/refactor-circus/cortex/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/refactor-circus/cortex"><img src="https://img.shields.io/packagist/dt/refactor-circus/cortex.svg?style=flat-square" alt="Total Downloads"></a>
</p>

AI orchestration for Laravel. Cortex manages **virtual agents, concrete agents, tools, and MCP servers** on top of the [Laravel AI SDK](https://laravel.com/docs/ai-sdk), exposed through a JSON API and an [MCP](https://laravel.com/docs/mcp) server mirroring the same operations. The API is described by a committed [OpenAPI document](#openapi) and a [typed TypeScript client](#typescript-client); [Atrium v2](#a-ui-with-atrium-v2) is the optional UI built on them.

- **Virtual agents** are database records that combine their own versioned prompt, registered tools, provider/model settings, and other agents (virtual or concrete) as sub-agents. Prompt content is immutable per version and a published pointer decides what runs; roll back by publishing an older version.
- **Concrete agents** are classes in your code. Register them with Cortex to list, run and attach them as sub-agents, and override their prompt (versioned, publishable) and toolset without a deploy.
- **Tools** are PHP classes implementing `Laravel\Ai\Contracts\Tool` or extending `Laravel\Mcp\Server\Tool` (wrapped automatically), registered by name in the Cortex tool registry. Their descriptions can be overridden at runtime with versioned, publishable content.
- **MCP servers** registered with Cortex (concrete servers: classes in your code) get the same treatment for their instructions: versioned, publishable overrides that replace the code-declared instructions served to MCP clients, manageable over HTTP and MCP. Their tool list can be overridden too, picked from the server's own tools and the registered Cortex tools.
- **Virtual MCP servers** are database records, optionally owned, that expose a chosen set of registered tools, virtual agents and concrete agents to MCP clients, with versioned, published instructions (see [Virtual MCP servers](#virtual-mcp-servers)).
- **Suite packages** are offered to agents on their own: every Refactor Circus package with an MCP server has its server and tools registered with Cortex, unless it is switched off (see [Suite packages](#suite-packages)).

Run either kind via the API, the MCP server, or the `Cortex` facade. Every change, agent run and agent tool call is recorded in the suite's audit log, [Keen](#auditing).

## Installation

```bash
composer require refactor-circus/cortex
```

Cortex stands on [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), the shared runtime of the Refactor Circus suite, which Composer installs with it. Its event contracts, base requests and MCP bases are shared by every package of the suite.

Cortex requires [refactor-circus/keen](https://github.com/Refactor-Circus/Keen), the suite's audit log, which Composer installs with it too. Cortex records its changes, agent runs and agent tool calls through Keen, and Keen serves Cortex's history (see [Auditing](#auditing)). Run Keen's migrations before the first agent run: the `php artisan migrate` below runs them with Cortex's.

Cortex's JSON API and MCP web transport authenticate with [Laravel Passport](https://laravel.com/docs/passport), which Composer installs with it. If the application does not run Passport yet, install it, put the `api` guard on the `passport` driver in `config/auth.php`, and give your user model Passport's tokens:

```bash
php artisan passport:install
```

```php
// config/auth.php
'guards' => [
    // ...
    'api' => ['driver' => 'passport', 'provider' => 'users'],
],
```

```php
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
}
```

Publish and run the migrations:

```bash
php artisan vendor:publish --tag="cortex-migrations"
php artisan migrate
```

Publish the config file to customize routes, MCP transports, and tools:

```bash
php artisan vendor:publish --tag="cortex-config"
```

Cortex's PHP ships no UI. For screens, install [Atrium v2](#a-ui-with-atrium-v2): Cortex ships the Atrium front-end module that manages it through its JSON API.

## Configuration

```php
return [
    // ...Cortex's own sections: tables, redirect_domains, cache, providers,
    // tools, tool_tags, agents...
    'tables' => [
        // 'virtual_agents' => 'cortex_virtual_agents', ... one entry per Cortex table, pivots included
    ],
    'cache' => ['enabled' => true, 'store' => null, 'fresh' => 300, 'stale' => 86400],
    'providers' => [
        // 'anthropic' => ['claude-sonnet-5-5', 'claude-opus-5-5'],
    ],
    'tools' => [
        // 'search' => \App\Ai\Tools\SearchTool::class,
        // \App\Mcp\Tools\LookupTool::class,
    ],
    'agents' => [
        // 'triage' => \App\Ai\Agents\TriageAgent::class,
    ],

    // The sections every suite package shares, in this order:
    'routes' => [
        'enabled' => filter_var(env('CORTEX_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN), // the JSON API, and the GET {prefix}/history (see keen.history)
        'prefix' => 'cortex',
        'middleware' => ['api', 'auth:api'],
    ],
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
        'warning_ttl' => 3600,
        'virtual' => [ // virtual MCP servers, served at {route}/{server ULID}
            'enabled' => filter_var(env('CORTEX_MCP_VIRTUAL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/virtual',
            'middleware' => [], // must authenticate, e.g. ['api', 'auth:api']; empty = not served
        ],
    ],
    'authorization' => [
        'enabled' => filter_var(env('CORTEX_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],
    'policies' => [
        // VirtualAgentModel::class => VirtualAgentPolicy::class, ... one entry per Cortex model
    ],
    'audit' => [
        'enabled' => filter_var(env('CORTEX_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN), // see Auditing
    ],
    'keen' => [
        'history' => [
            'routes' => filter_var(env('CORTEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN), // GET {prefix}/history, see History
            'mcp' => filter_var(env('CORTEX_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),       // Keen's history tool on CortexServer, see History
        ],
    ],
];
```

The JSON API, the web MCP transport, authorization and auditing are on by default; the local MCP transport (`php artisan mcp:start cortex`) is on only while `APP_ENV` is `local`, and the virtual MCP servers' route (`cortex.mcp.virtual`) only once you turn it on. Every switch reads `"false"`, `"0"` and the like from `.env` as off, and a published config that leaves a switch out keeps its default (routes, web MCP, authorization, audit and the Keen history flags on, local MCP off). Cortex has no `cortex` section of its own: the `{key}.cortex.*` sections are other packages', which Cortex reads to [offer them to agents](#suite-packages).

`tables` names the table each Cortex record lives in. Rename them before running the migrations: the migrations, models, validation rules and queries all read them through `RefactorCircus\Cortex\Support\Tables`. A published config that lists only some tables keeps the defaults for the rest.

> [!WARNING]
> The API routes and MCP server manage **and execute** agents, so they authenticate by default with Passport's `auth:api` guard: `['api', 'auth:api']` on the routes (the audit history route included) and on the MCP web transport, both on by default. Keep an authentication middleware on both. A request without a Passport token or Passport's `laravel_token` cookie gets 401 before any policy is asked. To keep another guard, replace the entry in your published config, e.g. `'middleware' => ['api', 'auth:sanctum']`. Atrium 2.1 calls the same routes, so its users pass the same middleware.

> [!WARNING]
> Virtual MCP servers (`cortex.mcp.virtual`) are off by default. They are served only while `enabled` is strictly `true` and `middleware` is not empty; otherwise the route is not registered and a warning says why. The middleware list must authenticate: put an authentication middleware in it, such as `['api', 'auth:api']`. Every request then checks the `connect` ability for the signed-in caller. Each server is served at `{route}/{server}`, where `{server}` is the server's ULID. The ULID is in every client's config, so it is not a secret and must never stand in for authentication. Exposed agents spend model tokens for every caller allowed to `connect` and `run`. There is no rate limit, cost cap or concurrency limit on them, only the agent's own timeout and the prompt length cap `AgentAsMcpTool::MAX_PROMPT_LENGTH`. See [Virtual MCP servers](#virtual-mcp-servers).

## Authorization

`cortex.authorization.enabled` (`CORTEX_AUTHORIZATION_ENABLED`) switches every check below, and means the same as in every suite package. On (the default), the JSON API, the MCP tools and the history ask the policies and abilities as described here. Off, every signed-in caller passes every Cortex check and can do everything (run agents, change prompts, server tool lists and redirect domains); the route and MCP middleware still authenticate them, and guests are still refused. Turn it off only for an operator-only install or a trusted server-to-server integration. A config published before v2.1 that holds a plain `'authorization' => false` is still read.

With authorization on, every API endpoint and MCP tool that touches a model checks it through the Gate, using the policies in `cortex.policies`. It checks as the signed-in user, or as a guest when nobody is signed in. Listing or creating checks `viewAny` or `create` against the model class. Reading, changing, deleting, publishing or running checks `view`, `update`, `delete`, `publish` or `run` against the record.

For a record without an owner, the bundled policies ask a named ability for each check, globally, through the suite's permissions (Keystone's `Permissions`): `view` asks `cortex.virtual-agents.view`, `run` asks `cortex.virtual-agents.run`, and so on (see [Permissions](#permissions)). A role store such as Guardian answers them; without one your Gate does, so an ability you never define is refused. Guests are refused. Virtual agents, virtual MCP servers and redirect domains may belong to an owner; those follow the hybrid rule, asked in the owner's scope or of the owner's own policy (see [Owned virtual agents](#owned-virtual-agents), [Virtual MCP servers](#virtual-mcp-servers) and [who may manage an owner's domains](#who-may-manage-an-owners-domains)). Version policies defer to their virtual agent, virtual server or override through the Gate: reading a version needs `view` on it, adding or publishing one needs `update`. Point a model at your own policy class in `cortex.policies` to decide differently.

Changing a concrete MCP server's tool list checks its own ability, `updateTools`, which asks `cortex.servers.manage-tools`. Read [who may change a server's tools](#who-may-change-a-servers-tools) before granting it.

### Permissions

Cortex declares these abilities in Keystone's ability registry when it boots, so a role store lists them and seeds its default roles with them (`php artisan guardian:sync-permissions` with Guardian). The default `admin` role gets every ability but the install-wide trust settings: changing an MCP server's tool list, and adding or removing redirect domains, which decide where OAuth clients may send their codes. The default `member` role may browse the agents. Grant the rest yourself.

| Ability | Allows | Granted to |
| --- | --- | --- |
| `cortex.virtual-agents.view` | View virtual agents and their prompt versions; the provider list; globally, list every owner's agents (`all_owners`) | admin, member |
| `cortex.virtual-agents.create` | Create virtual agents (in the owner's scope for an owner's) | admin |
| `cortex.virtual-agents.update` | Edit virtual agents, and add and publish their prompt versions (in the owner's scope for an owner's) | admin |
| `cortex.virtual-agents.delete` | Delete virtual agents (in the owner's scope for an owner's) | admin |
| `cortex.virtual-agents.run` | Run virtual agents, which calls their provider and tools (in the owner's scope for an owner's) | admin |
| `cortex.concrete-agents.view` | View concrete agents, their overrides and prompt versions | admin, member |
| `cortex.concrete-agents.update` | Override a concrete agent's prompt and toolset, and add and publish its prompt versions | admin |
| `cortex.concrete-agents.delete` | Remove a concrete agent's override | admin |
| `cortex.concrete-agents.run` | Run concrete agents | admin |
| `cortex.tools.view` | View registered tools and their description overrides | admin |
| `cortex.tools.update` | Override a tool's description, and add and publish its versions | admin |
| `cortex.tools.delete` | Remove a tool's description override | admin |
| `cortex.servers.view` | View registered MCP servers and their instruction overrides | admin |
| `cortex.servers.update` | Override an MCP server's instructions, and add and publish their versions | admin |
| `cortex.servers.delete` | Remove an MCP server's instruction override | admin |
| `cortex.servers.manage-tools` | Override or clear an MCP server's tool list (`updateTools`) | nobody |
| `cortex.redirect-domains.view` | List redirect domains (in the owner's scope for an owner's) | admin |
| `cortex.redirect-domains.create` | Add redirect domains (in the owner's scope for an owner's) | nobody |
| `cortex.redirect-domains.delete` | Remove redirect domains (in the owner's scope for an owner's) | nobody |
| `cortex.virtual-servers.view` | View virtual MCP servers and their instruction versions; globally, list every owner's servers (`all_owners`) | admin |
| `cortex.virtual-servers.create` | Create virtual MCP servers (in the owner's scope for an owner's) | admin |
| `cortex.virtual-servers.update` | Edit virtual MCP servers, and add and publish their instruction versions (in the owner's scope for an owner's) | admin |
| `cortex.virtual-servers.delete` | Delete virtual MCP servers (in the owner's scope for an owner's) | admin |
| `cortex.virtual-servers.connect` | Connect to a virtual MCP server as an MCP client, and list and call what it exposes; each exposed agent also asks `run` (in the owner's scope for an owner's) | admin |
| `cortex.settings.view` | Read the settings summary (`GET /cortex/settings-summary`, `show-settings-summary-tool`) | admin |
| `cortex.audit.view` | Read Cortex's whole audit history (`GET /cortex/history` without a subject); one record's history needs `view` on it | admin |

A virtual-agent or virtual-server ability granted globally counts for every owner's agents or servers as well. The default `member` role holds `cortex.virtual-agents.view` globally, so its users may view every owner's agents and list them with `all_owners`; where owners' agents must stay private to them, grant it in each owner's scope instead.

Without a role store, grant them on your Gate, for instance to everyone you let into Cortex:

```php
use Illuminate\Support\Facades\Gate;

Gate::before(fn (User $user, string $ability) => str_starts_with($ability, 'cortex.') && $user->is_staff ? true : null);
```

**Full guide:** [Policies](docs/policies.md). It covers what each endpoint and MCP tool checks, and how to replace a policy.

## A UI with Atrium v2

Cortex's PHP is API and MCP only: it ships no views or screens. [Atrium](https://github.com/refactor-circus/atrium) v2 is the optional UI, and Cortex ships its Atrium front-end module: JavaScript only, built from `atrium/` to `dist/atrium/` and declared in `composer.json` under `extra.atrium`, so Atrium's page loads it once Atrium is installed (`php artisan atrium:discover`) and its Cortex integration is on. Hosts never run Node. The module manages virtual agents and their prompt versions, concrete agents and their overrides, runs, tools, MCP servers and virtual MCP servers by calling Cortex's JSON API through [`@refactor-circus/cortex-client`](#typescript-client), and puts an owner's [redirect domains](#oauth-redirect-domains) on that owner's pages. Its Cortex integration is configured on Atrium's side, under `atrium.integrations.cortex.*`; see Atrium's README.

What the integration adds to Atrium is declared in a static JSON manifest, `atrium/src/integration.json` (no PHP): its Pennant feature flag, the seven navigation items, the `cortex` settings panel and search source, the fifteen screens under `/cortex/…`, and the redirect-domains hook that puts the `cortex.mcp` tab and the `cortex.redirect-domains` section on other packages' detail screens (by default Roster's organization as a tab and user as an aside; a host replaces that with `atrium.integrations.cortex.redirect_domains.screens`). The build validates it and writes `dist/atrium/integration.json`, which `extra.atrium.integration` points Atrium at. To change it, edit `atrium/src/integration.json` and rebuild as below. The module's components compose Nuxt UI, as Atrium's own do; a guard test enforces it.

Cortex maintainers rebuild the module after changing `atrium/` (needs Node and pnpm): `pnpm -C atrium install`, `pnpm -C atrium typecheck`, `pnpm -C atrium test`, `pnpm -C atrium build`, then commit `dist/atrium/`. A test fails while the committed build is older than its sources.

Because Atrium v2 calls the same routes as any other client:

- keep `cortex.routes.enabled` on (the default);
- `cortex.routes.middleware` decides who gets through. Its default `['api', 'auth:api']` already lets Atrium 2.1's users in: Atrium's page runs Passport's `CreateFreshApiToken`, and the module's calls send the `laravel_token` cookie with the CSRF header to the page's origin. If you replace the guard, make sure Atrium's users still pass it;
- every call is checked against the same [policies](#authorization) as any other API call.

## Registering Tools

Tools implement `Laravel\Ai\Contracts\Tool` or extend `Laravel\Mcp\Server\Tool` — MCP tools are wrapped for agent use automatically. Register them in `config/cortex.php` under `tools` (string keys set the registered name; unkeyed entries derive it from the tool itself), or at runtime:

```php
use RefactorCircus\Cortex\Facades\Cortex;

Cortex::tools()->register('search', \App\Ai\Tools\SearchTool::class);
```

### Tool Tags

Tags group tools, so a tool list or an agent's tool picker can filter by them. A tool gets the tags given when it is registered plus one per matching namespace pattern:

```php
// config/cortex.php
'tools' => [
    'lookup' => ['class' => \App\Mcp\Tools\LookupTool::class, 'tags' => ['catalog']],
],

'tool_tags' => [
    // `{tag}` is one namespace segment: App\Domains\Order\Mcp\ShowOrderTool is tagged `order`.
    'namespaces' => ['App\\Domains\\{tag}\\', 'App\\Modules\\{tag}\\'],
],

// or at runtime:
Cortex::tools()->register('search', \App\Ai\Tools\SearchTool::class, ['catalog']);
```

Tags are kebab-cased. `GET /cortex/tools?tag=catalog` and the `list-tools-tool` MCP tool's `tag` argument list only the tools carrying a tag, and every listed tool includes its `tags`.

### Tool Description Overrides

A tool's code-declared description can be overridden without a deploy: each tool has an optional, immutably versioned description with a published pointer — same model as agent prompts. Manage overrides through the API (`/cortex/tools/{tool}/description`). Extend `RefactorCircus\Cortex\Domains\Tool\Support\Tool` (or use the `RefactorCircus\Cortex\Domains\Tool\Concerns\HasVersionedDescription` trait on an existing MCP tool) so the tool also serves its published override when used directly outside Cortex.

## Suite packages

Cortex offers every Refactor Circus suite package's MCP server and tools to its agents, and the package calls nothing. Cortex walks Keystone's `PackageRegistry` with `PackageRegistry::each()`, so a package registered after Cortex boots is taken too, and for each package with an MCP server it registers the server in `Cortex::servers()` and the server's tools in `Cortex::tools()`. The tools are the ones the server really serves: Cortex builds the server's MCP context (`createContext()`) and reads the tools it was built with, so a tool the package adds there beside its `TOOLS`, such as Keen's history tool from `Keen::historyTools('{key}')`, is offered too, under the package's own flags (`{key}.keen.history.mcp`, `{key}.audit.enabled`). The context is read once per tool registry and not filtered by a tool's `shouldRegister()`; each call still runs the tool's own authorization, so the history tool refuses a guest. A server whose `createContext()` throws is reported and its declared `TOOLS` are offered. A package without an MCP server is ignored.

Each package's own config decides, under its `cortex` section. A package whose config has no such section is on by default, with these defaults:

| Key | Default | Does |
| --- | --- | --- |
| `{key}.cortex.enabled` | `true` | Off (`false`, or `"false"` from `.env`, as with `{KEY}_CORTEX_ENABLED=false`), the package's server and tools are not registered, its tools' agent calls are neither in the `cortex` surface nor audited, and its declared instructions and descriptions are served instead of published overrides. |
| `{key}.cortex.server` | the package key | The name the server is registered under. |
| `{key}.cortex.tags` | `[server name]` | The tags of the package's tools. |
| `{key}.cortex.tools` | `null` (every tool) | A list of the package's bare tool names to offer (`list-invoices-tool`, not `billing__list-invoices-tool`). Unknown names are ignored, `[]` offers no tool (the server is still registered), and a value that is not a list of strings counts as `null`. |

**Agent-facing tool names.** Every tool Cortex pulls from a suite package is registered in `Cortex::tools()` as `{key}__{tool}`: the package key, two underscores, the tool's own name. Billing's `list-invoices-tool` reaches agents as `billing__list-invoices-tool`, so two packages offering a tool of the same name (`showroom__list-channels-tool`, `impex__list-channels-tool`) are both registered and neither is skipped. The prefix is always the package key, even when `{key}.cortex.server` renames the server. `__` is used because model tool names allow only letters, digits, `_` and `-`, up to 64 characters. The package's own MCP server keeps serving the bare names, and tools registered directly (`cortex.tools`, `Cortex::tools()->register()`) and Cortex's own keep their names. Use the agent-facing name wherever Cortex asks for a registered tool name: a virtual agent's `tools`, a concrete agent's or concrete server's tool list, `GET /cortex/tools`.

Cortex never renames or drops a package tool to fit those rules. When a `{key}__{tool}` is over 64 characters or has any other character, reading `Cortex::tools()` throws an `InvalidPackageToolNameException` (a `CortexException`) naming the package, the tool and the rule, on every read until the package renames the tool or `{key}.cortex.tools` leaves it out. A disabled package's tools are never checked.

The registries read these keys when they are first resolved. A server name, or a package tool's `{key}__{tool}` name, already taken through `cortex.mcp.servers`, `cortex.tools` or `register()` keeps its registration: the package's is skipped, logged with `Log::warning` and listed by `Cortex::packages()->skipped()`. Cortex's own package is the exception: its server is always `cortex` and its management tools are never offered to agents.

Published instruction overrides for a package's server and description overrides for its tools are served the way Cortex's own are, through Keystone's `McpHooks`, on the server's MCP transports and to agents alike. Description overrides for a package's tools stay keyed by the bare tool name: `/cortex/tools/{tool}/description` takes either the bare name or the agent-facing `{key}__{tool}` and stores the override under the bare name, and `Cortex::packages()->for($key)->description()` takes the bare name. Packages offering a tool of the same name therefore share the override published under it. A package tool whose bare name is also a directly registered tool's name is not served that tool's override.

**The `cortex` surface.** While an agent calls a tool registered with Cortex, between laravel/ai's `InvokingTool` and its `ToolInvoked` (or `ToolFailed`), Cortex enters the `cortex` surface: `Surface::entered()` is `cortex`, so a suite package's MCP request run by the tool records `cortex` where an MCP client's records `mcp`. The surface is restored when the call ends, even when recording it fails. Calls to tools Cortex does not hold leave the surface alone. A pulled tool keeps its own policy and ability checks: through an agent it refuses a guest or a user without the ability as it does over MCP.

**`Cortex::packages()`** answers what Cortex made of each package:

```php
use RefactorCircus\Cortex\Facades\Cortex;

$billing = Cortex::packages()->for('billing'); // a Package or its key; an unknown key throws a CortexException

$billing->active();                          // it has a server and billing.cortex.enabled is on
$billing->serverName();                      // 'billing', or billing.cortex.server
$billing->tags();                            // ['billing'], or billing.cortex.tags
$billing->tools();                           // the tool classes (or instances) offered to agents, as billing__{tool}
$billing->instructions();                    // the published instructions override, or null
$billing->description('list-invoices-tool'); // the published description override of one of its tools (bare name), or null

Cortex::packages()->all();     // the active packages, in registration order
Cortex::packages()->skipped(); // [['kind' => 'tool', 'name' => 'billing__list-invoices-tool', 'package' => 'billing'], ...]
```

`Cortex::tools()->register()` takes a tool instance as well as a class string, as the pull does for tools a server adds in `createContext()`: `get()` returns a `Laravel\Ai\Contracts\Tool` instance as given and wraps a `Laravel\Mcp\Server\Tool` instance for agent use.

## Concrete Agents

A concrete agent is a `Laravel\Ai\Contracts\Agent` class. Extend `RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent` and declare the prompt and toolset in `defaultInstructions()` and `defaultTools()`:

```php
use RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent;

class TriageAgent extends Agent
{
    public function __construct(private SearchIssues $search) {}

    public function defaultInstructions(): string
    {
        return 'Decide whether the report duplicates an open issue.';
    }

    public function defaultTools(): iterable
    {
        return [$this->search];
    }
}
```

Register it in `config/cortex.php` under `agents` (string keys set the registered name; unkeyed entries use the kebab-cased class basename), or at runtime:

```php
Cortex::agents()->register('triage', \App\Ai\Agents\TriageAgent::class);
```

Wherever the agent runs — your own `TriageAgent::make()->prompt(...)`, the API or MCP — it uses the published Cortex overrides when they exist and its code declarations otherwise:

- **Prompt:** versioned and publishable, like tool descriptions. Removing the override restores the code prompt.
- **Tools:** a replacement list picked from the class's own tools (by the name the model sees) and the registered Cortex tools (by registered name). Clearing it restores the code toolset. Names that no longer resolve are skipped at run time.

Mark an agent `#[RefactorCircus\Cortex\Domains\ConcreteAgent\Support\LockedTools]` when its safety depends on the exact tools it holds. Cortex still manages its prompt, but rejects toolset overrides (clearing one is still allowed) and ignores any saved earlier. The API reports `tools_overridable: false`.

Agents that cannot change their base class can use the `RefactorCircus\Cortex\Domains\ConcreteAgent\Concerns\HasCortexOverrides` trait instead. Registered agents without it are still listed, runnable and usable as sub-agents, but ignore overrides.

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/cortex.php` | Default | What it covers |
|---|---|---|---|
| `cortex.api` | `routes.enabled` | on | The JSON API |
| `cortex.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `cortex.history.api` | `keen.history.routes` | on | The route that lists this package's history, served through Keen |
| `cortex.history.mcp` | `keen.history.mcp` | on | The history tool on the MCP server |
| `cortex.virtual-servers` | `mcp.virtual.enabled` | off | Serving virtual MCP servers |
| `cortex.keen` | `audit.enabled` | on | Keen recording this package's changes, and serving their history. One value for everyone |
| `cortex.spotlight` | `spotlight.enabled` | on | Tracking this package's events with Spotlight, when it is installed |

`Feature::for(null)->activate('cortex.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('cortex.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it.

A suite package holds the flag for offering its own server and tools to agents, `{key}.cortex` (`{key}.cortex.enabled`, on), and declares it on its own definition:

```php
->feature('cortex', config: 'cortex.enabled', default: true, everyone: true)
```

Cortex defines no flag for another package. For one that declares none it reads `{key}.cortex.enabled` from the config. It has one value for everyone, because agents also run where no one is signed in; a value set for one user is ignored. A change takes effect on the next read of the registries, without a restart.

## API

Everything is available over the REST API (prefix `cortex` by default):

| Method | URI | Purpose |
| --- | --- | --- |
| GET/POST | `/cortex/virtual-agents` | List / create virtual agents (create stores the prompt as version 1, published); every virtual agent route takes an owner pair, see [Owned virtual agents](#owned-virtual-agents) |
| GET/PATCH/DELETE | `/cortex/virtual-agents/{slug}` | Show / update / delete |
| POST | `/cortex/virtual-agents/{slug}/run` | Run with `{"input": "..."}` — returns `{text, usage}` |
| GET/POST | `/cortex/virtual-agents/{slug}/versions` | List / create immutable prompt versions |
| GET | `/cortex/virtual-agents/{slug}/versions/{version}` | Show a version |
| POST | `/cortex/virtual-agents/{slug}/versions/{version}/publish` | Publish a version |
| GET | `/cortex/concrete-agents` | List registered concrete agents with their live prompt and tools |
| GET | `/cortex/concrete-agents/{agent}` | Show one, with its code defaults and overrides |
| POST | `/cortex/concrete-agents/{agent}/run` | Run with `{"input": "..."}` — returns `{text, usage}` |
| PUT | `/cortex/concrete-agents/{agent}/tools` | Set the toolset override with `{"tools": [...]}`, or clear it with `{"tools": null}` |
| DELETE | `/cortex/concrete-agents/{agent}/override` | Remove the prompt and toolset overrides |
| GET/POST | `/cortex/concrete-agents/{agent}/versions` | List / create immutable prompt override versions |
| POST | `/cortex/concrete-agents/{agent}/versions/{version}/publish` | Publish a prompt override version |
| GET | `/cortex/search?q=` | Search virtual and concrete agents by name (route `cortex.search.index`) |
| GET | `/cortex/runnable-agents` | List the agents the caller may run (route `cortex.runnable-agents.index`) |
| GET | `/cortex/settings-summary` | Providers, registry counts and the cache switch (route `cortex.settings-summary.show`) |
| GET | `/cortex/providers` | List providers with their models and default model |
| GET | `/cortex/tools?tag=` | List registered tools with their schemas and tags, optionally one tag's |
| GET/DELETE | `/cortex/tools/{tool}/description` | Show / remove the description override |
| GET/POST | `/cortex/tools/{tool}/description/versions` | List / create immutable override versions |
| POST | `/cortex/tools/{tool}/description/versions/{version}/publish` | Publish an override version |
| GET | `/cortex/servers` | List registered MCP servers with their effective instructions |
| GET/DELETE | `/cortex/servers/{server}/instructions` | Show / remove the instruction override (a tool override stays) |
| PUT | `/cortex/servers/{server}/tools` | Set the tool override with `{"tools": [...]}` |
| DELETE | `/cortex/servers/{server}/tools` | Clear the tool override and serve the code tools again |
| GET/POST | `/cortex/servers/{server}/instructions/versions` | List / create immutable override versions |
| POST | `/cortex/servers/{server}/instructions/versions/{version}/publish` | Publish an override version |
| GET/POST | `/cortex/virtual-servers` | List / create virtual MCP servers; every virtual server route takes an owner pair, see [Virtual MCP servers](#virtual-mcp-servers) |
| GET/PATCH/DELETE | `/cortex/virtual-servers/{server}` | Show / update / delete (`{server}` is the slug) |
| GET/POST | `/cortex/virtual-servers/{server}/versions` | List / create immutable instruction versions (`{"content": "...", "publish": true}` publishes on create) |
| GET | `/cortex/virtual-servers/{server}/versions/{version}` | Show a version |
| POST | `/cortex/virtual-servers/{server}/versions/{version}/publish` | Publish a version, an older one included |
| GET/POST | `/cortex/redirect-domains` | List (optionally one owner's, with `owner_type` and `owner_id`) / add OAuth redirect domains |
| DELETE | `/cortex/redirect-domains/{id}` | Remove a redirect domain |
| GET | `/cortex/history` | Cortex's audit history, newest first, served by Keen (see [Auditing](#auditing)); 404 while `cortex.audit.enabled` is off |

Virtual agent create/update payloads accept `instructions` (the prompt; required on create), `tools` (registered tool names), `sub_agents` (virtual agent slugs) and `concrete_sub_agents` (registered concrete agent names). Updating with changed `instructions` saves them as a new published version; unchanged instructions leave the history alone. The lists use sync semantics — send the desired end state. Circular sub-agent references are rejected. Sub-agents are offered to the parent under their slug or registered class name.

```json
{
    "name": "Coordinator",
    "slug": "coordinator",
    "instructions": "Coordinate the support team.",
    "provider": "anthropic",
    "model": "claude-sonnet-5-5",
    "settings": {"temperature": 0.3, "max_steps": 10},
    "tools": ["search"],
    "sub_agents": ["researcher"],
    "concrete_sub_agents": ["triage"]
}
```

### Agent search, runnable agents and settings summary

Three reads serve a UI's search box, run form and settings panel. Each has an MCP tool with the same answer.

- **Search:** `GET /cortex/search?q=triage` (route `cortex.search.index`, MCP tool `search-agents-tool`). `q` is required, at most 255 characters. It answers up to 5 virtual agents whose name or slug contains `q` (`%` and `_` match themselves), ordered by name, then up to 5 registered concrete agents whose name contains it, case-insensitively, ordered by name. The caller needs `viewAny` on `VirtualAgentModel` or on `ConcreteAgentOverrideModel`; each half is searched only under its own `viewAny`, and each result is kept only when the caller may `view` it.
- **Runnable agents:** `GET /cortex/runnable-agents` (route `cortex.runnable-agents.index`, MCP tool `list-runnable-agents-tool`). Every virtual agent, then every registered concrete agent, each ordered by name, kept only when the caller may `run` it. Unpaginated. The caller needs `viewAny` on either agent model.
- **Settings summary:** `GET /cortex/settings-summary` (route `cortex.settings-summary.show`, MCP tool `show-settings-summary-tool`). It answers the providers curated in `cortex.providers` (`[]` when none are) and the counts of registered tools, concrete agents and MCP servers, and says whether the [publication cache](#publication-cache) is on. `can_list_all_owners` says whether the caller may list every owner's virtual agents with `all_owners`. It needs the `cortex.settings.view` ability.

Search and runnable agents answer the same item shape, where `key` is a virtual agent's slug or a concrete agent's registered name, the name that `virtual-agents.run` or `concrete-agents.run` takes:

```json
{"data": [
    {"type": "virtual_agent", "key": "coordinator", "name": "Coordinator"},
    {"type": "concrete_agent", "key": "triage", "name": "triage"}
]}
```

```json
{"data": {
    "providers": [{"name": "anthropic", "models": ["claude-sonnet-5-5", "claude-opus-5-5"]}],
    "tool_count": 4,
    "agent_count": 1,
    "server_count": 2,
    "cache_enabled": true,
    "can_list_all_owners": false
}}
```

Search and runnable agents take the same owner pair or `all_owners` as the virtual agent list (see [Owned virtual agents](#owned-virtual-agents)); an owned virtual agent's item adds its `owner_type` and `owner_id`.

### OpenAPI

`openapi.json`, at the package root, describes every `cortex.*` route: its method, its path relative to `cortex.routes.prefix` (the document's server is `/cortex`) and the request and response shapes Scramble infers. Its `info.version` is `3.2.0`. `GET /history` in it is the history route Cortex serves through Keen. It is exported from the package's workbench, so it describes Cortex's routes with the default prefix, whatever your application adds.

Maintainers regenerate it with `composer openapi:export` after changing a route; a test fails while the committed file is stale. `dedoc/scramble` is a dev dependency of Cortex only, so your application does not install it.

### TypeScript client

`client/` holds `@refactor-circus/cortex-client`, a typed [openapi-fetch](https://openapi-ts.dev/openapi-fetch/) client generated from `openapi.json`. It ships as TypeScript source (no build step) and is not published to npm: consume it from the Cortex repository at the tag you use, as Atrium v2 does.

```ts
import { createCortexClient } from '@refactor-circus/cortex-client';

const cortex = createCortexClient({
    baseUrl: 'https://app.test/cortex', // your host, with cortex.routes.prefix
    headers: { Authorization: `Bearer ${token}` },
});

const { data, error } = await cortex.GET('/search', { params: { query: { q: 'triage' } } });
```

`createCortexClient({ baseUrl, headers?, fetch?, credentials? })` returns openapi-fetch's `Client<paths>`; the `paths`, `components` and `operations` types are exported beside it. Pass `credentials: 'include'` for a host that authenticates with session cookies.

`composer client:generate` re-exports `openapi.json`, installs the client's packages, regenerates `client/src/schema.d.ts` and type-checks the client. It needs Node and npm. The first line of `schema.d.ts` holds the sha256 of the `openapi.json` it came from, and a test fails when the two disagree, so `composer test` itself needs no Node.

## Running Agents from Code

```php
use RefactorCircus\Cortex\Facades\Cortex;

$response = Cortex::runVirtualAgent('coordinator', 'Summarize the open tickets.');
$response = Cortex::runConcreteAgent('triage', 'The export button does nothing.');

$response->text;

// Or build the laravel/ai agent yourself:
Cortex::virtualAgent('coordinator')->stream('...');
Cortex::concreteAgent('triage')->prompt('...');
```

Providers, models, and settings fall back to your app's `config/ai.php` defaults when not set on a virtual agent.

## Owned virtual agents

A virtual agent may belong to an owner, any model of your application (a workspace, an organization, a user), so each owner keeps its own agents. An owner's agents are apart from every other owner's and from the unowned ones in listing, lookup, slug uniqueness and authorization: two workspaces may each have a `reviewer`. Calls that name no owner work on unowned agents, as before.

- **Naming the owner.** The API and the MCP tools take the owner as `owner_type` (its morph alias, or its model class name when it has none; at most 64 characters, no `:`) and `owner_id` (its key; at most 128 characters). `POST /cortex/virtual-agents` with the pair creates the agent for that owner. Every route and tool that takes a slug takes the pair as a lookup key, in the query for `GET` and `DELETE` and in the body or the query for `POST` and `PATCH`; without it the slug resolves among unowned agents. An agent's owner never changes. A half-named pair answers 422; an owner the caller may not reach, or that does not exist, 403.
- **Listing.** `GET /cortex/virtual-agents`, `/cortex/search` and `/cortex/runnable-agents` with the pair answer that owner's agents (search and runnable agents add the concrete agents as before); without it, the unowned ones. The boolean `all_owners` (`all_owners=true`) lists every owner's agents and the unowned ones for callers holding the global `cortex.virtual-agents.view` ability, and the settings summary's `can_list_all_owners` says whether the caller does. Lists order by `slug`, then by owner.
- **Who may.** Owned agents follow the hybrid rule: the `cortex.virtual-agents.*` ability in the owner's scope, or `view` (to list, view and run) or `update` (to create, update, delete and publish) on the owner by its own policy. A global grant counts for every owner. The Gate is asked the owner-aware abilities `viewAnyOwned`, `createOwned`, `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned`, so a policy of yours without them refuses every owned agent.
- **Sub-agents.** An owned agent may use its owner's agents, unowned agents and concrete agents, resolved within the owner first; an unowned agent may use only unowned and concrete ones.
- **From code.** Pass the owner to the facade: `Cortex::runVirtualAgent('reviewer', $input, owner: $workspace)` or `Cortex::virtualAgent('reviewer', owner: $workspace)`.
- **Atrium.** The virtual-agent screens show and filter by owner, and search and the run picker list owned agents for callers allowed to see them. Atrium creates unowned agents only.
- **Owner deletion.** Nothing cascades: run `php artisan cortex:virtual-agents:orphans` when an owner is deleted to list, `--delete` or reassign (`--reassign-type=`, `--reassign-id=`) its agents, and never reuse a deleted owner's id.

**Full guide:** [Policies](docs/policies.md#owned-virtual-agents). It covers the rule per operation, writes that bypass the model, morph map changes and the orphans command.

## Providers

`GET /cortex/providers` offers the providers and models a virtual agent may use. By default every text-capable provider configured for laravel/ai is offered, along with the models it declares (default, smartest, cheapest). Set `cortex.providers` to curate the list — it becomes authoritative when non-empty, with the first model of each provider used as its default:

```php
'providers' => [
    'anthropic' => ['claude-sonnet-5-5', 'claude-opus-5-5'],
],
```

## Publication Cache

Published virtual agent prompts, tool description overrides, MCP server instruction and tool overrides, virtual MCP server instructions, concrete agent overrides and the stored OAuth redirect domains are cached so agent runs, tool listings, and MCP handshakes don't hit the database on every request; publishing invalidates explicitly. When Redis is available it is preferred and read via `Cache::flexible()` using the `cache.fresh`/`cache.stale` windows (stale-while-revalidate); any other store caches until invalidation. Pin a store with `cache.store`, or set `cache.enabled` to `false` to read from the database on every pull.

On Redis, a publish clears the cached key, but a read or a `flexible()` background refresh already under way can write the previous content back; the stale value then lives until its `cache.fresh` window ends, so a publish can take up to `cache.fresh` seconds (300 by default) to reach every worker. Lower `cache.fresh`, or pin a non-Redis store with `cache.store`, where publishes must show immediately.

## MCP Server

The `CortexServer` exposes the virtual agent, concrete agent, tool, and server operations as MCP tools (42 tools: virtual agent CRUD + run + prompt versions + publish, concrete agent list/show/run + prompt versions + publish + tools + remove overrides, list tools, server instructions + versions + publish, server tool override set/clear, OAuth redirect domains list/add/remove, `search-agents-tool`, `list-runnable-agents-tool`, `show-settings-summary-tool`, and the nine [virtual MCP server](#virtual-mcp-servers) tools). Keen's history tool for Cortex joins them while `cortex.keen.history.mcp` is on and Cortex audits (see [History](#history)). The provider and tool-description endpoints are HTTP-only. Cortex registers the server on two transports:

```php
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
],
```

The web transport serves streamable HTTP at `/mcp/cortex`, on by default behind Passport's `auth:api`; keep an authentication middleware on it. The local transport, on only while `APP_ENV` is `local`, is started with `php artisan mcp:start cortex` and inspectable with `php artisan mcp:inspector cortex`; it has no signed-in user, so while authorization is on its tools refuse what the bundled policies decide. Alternatively, set both to `false` and register the server yourself in `routes/ai.php`:

```php
use RefactorCircus\Cortex\Mcp\CortexServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/cortex', CortexServer::class)->middleware(['api', 'auth:api']);
```

### Server Instruction Overrides

An MCP server's code-declared instructions (the `#[Instructions]` attribute or `$instructions` property) can be overridden without a deploy: each registered server has an optional, immutably versioned instruction override with a published pointer — same model as agent prompts and tool descriptions. Manage overrides through the API (`/cortex/servers/{server}/instructions`) or the MCP tools.

Cortex's own server is always registered as `cortex`. Register additional servers in `config/cortex.php` under `mcp.servers` (string keys set the registered name; unkeyed entries derive it from the server's `#[Name]` attribute or class basename), or at runtime:

```php
use RefactorCircus\Cortex\Facades\Cortex;

Cortex::servers()->register('support', \App\Mcp\SupportServer::class);
```

For the published override to actually be served to MCP clients, the server class must extend `RefactorCircus\Cortex\Domains\ConcreteServer\Support\Server` (or use the `RefactorCircus\Cortex\Domains\ConcreteServer\Concerns\HasCortexOverrides` trait if it cannot change its base class; `HasVersionedInstructions` beside it is the same trait under its old name). Unregistered servers, and servers with no published version, keep serving their code-declared instructions.

The domain was called `McpServer` before. `RefactorCircus\Cortex\Domains\McpServer\Support\Server`, `...\Concerns\HasVersionedInstructions`, the two models (`...\Models\McpInstructionModel`, `...\Models\McpInstructionVersionModel`) and their two policies (`...\Policies\McpInstructionPolicy`, `...\Policies\McpInstructionVersionPolicy`) still load under their old names, as deprecated aliases of the `ConcreteServer` classes that go away in the next major release. See [Upgrading from the McpServer domain](#upgrading-from-the-mcpserver-domain).

### Overriding a Concrete Server's Tools

A concrete server is an MCP server class registered with Cortex. Its tool list can be replaced without a deploy, the way its instructions can: the override is a list of tool names, picked from the server's own code-declared tools and the registered Cortex tools, and every client of the server is then served exactly that list. It needs the same base class or trait as the instruction override.

- **API:** `PUT /cortex/servers/{server}/tools` (route `cortex.servers.tools.update`) with `{"tools": ["lookup", "search"]}` sets the override. `DELETE /cortex/servers/{server}/tools` (route `cortex.servers.tools.destroy`) clears it, and the server serves its code tools again.
- **MCP:** the `update-server-tools-tool` and `clear-server-tools-tool` tools on `CortexServer`, with the same input.
- **Code:** `app(UpdateConcreteServerToolsAction::class)->execute('support', UpdateConcreteServerToolsData::from(['tools' => ['lookup']], 'support'))`, and `ClearConcreteServerToolsAction` to clear.

The server list and the instructions show report four fields: `tools` (the effective list), `tools_overridden`, `missing_tools` (stored entries that are not served) and `ambiguous_tools` (stored entries that match both a code tool and a registered tool).

#### What gets served

- **Names.** An entry names a code-declared tool by its `name()` first, otherwise a registered Cortex tool by its registered name. When both match, the code tool wins: the entry is listed in `ambiguous_tools` and a warning is logged. Two entries that resolve to the same served name are refused (422 on the later one).
- **Order.** The stored order is a promise: clients get `tools/list` in the order you saved, and the `tools` field reports the same order.
- **Empty and null.** `[]` is a valid override that serves no tools at all; the API does not ask for confirmation. `null` (or no override) serves the code-declared tools.
- **Flat list.** A server whose code tools sit behind `ToolSearch` is served a flat list once overridden; the grouping is dropped.
- **Tools the server adds itself.** Tools a server adds in its constructor or `boot()` are served when an override names them. Validation and the `tools`/`missing_tools` fields read the server's `$tools` default by reflection, though, so a server that builds its tools dynamically shows only that reflected list there: the update refuses a tool added at runtime, and a stored entry naming one is served but reported in `missing_tools`.
- **Gating.** A selected tool keeps its own gating. A tool whose `shouldRegister()` is false stays hidden from `tools/list` and `tools/call`, and a `Laravel\Ai` tool keeps its own eligibility check, which sees the MCP request and its user.
- **Removed tools.** A tool the override leaves out is not just hidden: `tools/call` for it fails as an unknown tool.
- **Stale and failing entries.** An entry that no longer resolves (a code tool removed from the class, a tool no longer registered) or whose tool throws while it is built is skipped, the rest is served, a warning is logged and the entry is reported in `missing_tools`. A stored value that is not a list counts as no override. Each warning is logged once per server and entry per `cortex.mcp.warning_ttl` seconds (default 3600).
- **The `cortex` server.** Cortex's own server is the only one that cannot be overridden: the update and clear answer 422, and a stored row is ignored.
- **Cortex's management tools are not selectable.** `update-server-tools-tool` and the other `CortexServer` tools are not in the tool registry, so an override cannot put them on a server. Registering them with `Cortex::tools()->register()` makes them selectable, and puts Cortex's management in front of that server's clients: that is your call and your responsibility.
- **No history of its own.** The tool list is not versioned: there are no versions and no publish step, and saving replaces the list.

#### Who may change a server's tools

Setting and clearing the override checks `updateTools` on the server's override, through the `McpInstructionModel` policy in `cortex.policies`. The bundled policy asks `cortex.servers.manage-tools`, which no default role is given, and refuses guests. Whoever holds it can put any registered Cortex tool on the server, `Laravel\Ai` tools included, in front of every MCP client of that server, whatever that server's own transport auth. No per-tool ability is checked: `updateTools` is the trust boundary, so anyone you grant it can expose any registered tool, including tools you restrict elsewhere. If a policy of yours lets guests in, Cortex logs a warning when it boots outside the `local` environment (once per worker process, never in the console) naming the servers concerned.

To narrow it further, extend the bundled policy:

```php
use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Policies\McpInstructionPolicy;

class InstructionPolicy extends McpInstructionPolicy
{
    public function updateTools(?Authenticatable $user, McpInstructionModel $instruction): bool
    {
        if ($instruction->server === 'billing') {
            return false;
        }

        return parent::updateTools($user, $instruction);
    }
}

// config/cortex.php
'policies' => [
    McpInstructionModel::class => InstructionPolicy::class,
    // ...
],
```

A policy of your own that has no `updateTools` method denies it (the Gate's default): the routes answer 403 to a signed-in user and 401 to a guest, and the MCP tools refuse. Add the method when you want the feature.

#### Deleting instructions keeps the tool override

`DELETE /cortex/servers/{server}/instructions` and `delete-server-instructions-tool` clear the instructions only. They delete the versions and the published pointer, and remove the override row only when it holds no tool override:

- with no tool override the row goes, and the answer is unchanged: 204, and a text answer over MCP;
- with a tool override the row stays, the tools are still served, and the answer is the server's instructions resource (200, structured content over MCP) showing `tools_overridden: true`. Clear the tools with `DELETE /cortex/servers/{server}/tools`.

Before this release the delete always removed the whole override row.

The versions are deleted one model at a time, so each fires its own `McpInstructionVersionDeletingEvent` / `McpInstructionVersionDeletedEvent`, and a long history means as many deletes inside one transaction. Keen records one `mcp_instruction.deleted` audit entry for the whole delete; the per-version deletes show only as model events. Model events fire inside the transaction, so when it rolls back (a listener throws on a later version) the events of the versions already deleted have fired though the rows come back: treat those delete events as at-least-once.

#### Caching and revocation

The tool overrides are read through the [publication cache](#publication-cache) and forgotten after the write commits. Use a cache store that every node shares: a per-node store (`array`, `file`) never sees another node's invalidation and keeps serving the old list there.

A cleared or changed list is served from the next request on a non-Redis store. On Redis a read or background refresh already under way can write the previous list back, so revoking a tool can take up to `cortex.cache.fresh` seconds (300 by default) to reach every worker; lower it, or pin a non-Redis store, where revocation must be immediate. If the cache store fails while forgetting, the change is still saved and the failure is logged, but the old list is served until the next successful invalidation (or, on Redis, until its stale window ends).

The update, clear and delete re-read the override row with `lockForUpdate()` inside their transaction, so a tools save and an instructions delete never lose each other's write. The suite proves this on SQLite only, where the lock is a no-op; on MySQL and PostgreSQL the lock is expected to hold but is untested.

#### Upgrading from the McpServer domain

- **Run the new migration.** The override lives in a new nullable `tools` column on `cortex_mcp_instructions` (`2026_10_23_000002_add_tools_to_cortex_mcp_instructions.php`). If you never published Cortex's migrations, run `php artisan vendor:publish --tag="cortex-migrations"` and `php artisan migrate`. If you did, copy just that file from `vendor/refactor-circus/cortex/database/migrations` into `database/migrations` instead of publishing the tag again: publishing re-stamps every Cortex migration with a new timestamp, and `migrate` then fails on tables that already exist. The migration checks for the column first, so running it twice does nothing. Until it runs, servers serve their code tools (instructions overrides still apply) and Cortex logs a warning naming the migration. The column check is remembered per process, so restart Octane and queue workers after migrating.
- **Rolling back drops the tool overrides.** `migrate:rollback` of that migration drops the `tools` column and every stored tool override with it.
- **Renamed classes.** Classes moved from `RefactorCircus\Cortex\Domains\McpServer\...` to `RefactorCircus\Cortex\Domains\ConcreteServer\...`, names unchanged; `McpServerServiceProvider` is now `ConcreteServerServiceProvider`. Table names, route URIs and names, MCP tool names, config keys and server names are unchanged.
- **Deprecated aliases.** The old base class, trait, models and policies (listed under [Server Instruction Overrides](#server-instruction-overrides)) still load under their old names through a Composer `autoload.files` entry, so run `composer dump-autoload -o` after updating, and regenerate a pre-built or classmap-authoritative `vendor/`, or the old names are not found. A `cortex.policies` key that names an old model class is moved to the new class with a deprecation warning; key it by the new class. Move your references to the new names before the next major release.
- **Everything else moved without an alias.** Events, actions, Data objects, requests and exceptions of the old namespace have no alias. Asking for one logs a warning naming its new class, then fails as class not found. A listener registered by an old event class name (`Event::listen`, a subscriber, a `$listen` map) stops hearing the event silently, a `catch` of an old exception stops matching, and queued jobs or listeners serialized with an old class name fail to unserialize. Drain your queues before upgrading and re-register listeners by the new class names.
- **Keep the morph map keys.** Polymorphic columns and audit entries of the two models store, and keep storing, their old class names `RefactorCircus\Cortex\Domains\McpServer\Models\McpInstructionModel` and `RefactorCircus\Cortex\Domains\McpServer\Models\McpInstructionVersionModel`, which Cortex maps to the new classes in `Relation::morphMap()`. If you call `Relation::enforceMorphMap()` or `Relation::morphMap([...], false)`, keep those two keys, or stored rows stop resolving. Do not map the two model classes under another alias either: the new alias would win for writes and stored rows would mix two strings. Cortex logs a warning after boot when either happens.

### OAuth Redirect Domains

laravel/mcp's dynamic client registration (`Mcp::oauthRoutes()`) only accepts redirect URIs on the origins in `mcp.redirect_domains`, usually set from `MCP_REDIRECT_DOMAINS` in `.env`. Every new MCP client (Claude, ChatGPT, Cursor, an organization's own tool) would need a deploy. Cortex keeps a table of redirect domains beside that config and accepts both when a client registers, so new origins are added at runtime:

- **API and MCP:** `/cortex/redirect-domains` and the `list-redirect-domains-tool`, `create-redirect-domain-tool` and `delete-redirect-domain-tool` tools.
- **Code:** `app(CreateRedirectDomainAction::class)->execute(new CreateRedirectDomainData('claude.ai'), $owner)`.

A domain may belong to any model, such as an organization or a user, or to no one. The routes take the owner as `owner_type` (its morph class) and `owner_id`: `GET /cortex/redirect-domains?owner_type=organization&owner_id=1` lists only that owner's domains, and `POST /cortex/redirect-domains` with them adds a domain to that owner. Atrium v2 uses them to show an owner's domains on the owner's own pages. Hosts, origins and full redirect URLs are all stored as their origin: `claude.ai`, `https://claude.ai/` and `https://claude.ai/api/mcp/auth_callback` are all `https://claude.ai`. Only config can allow `*`.

Registration is anonymous, so every client may register on every allowed origin, whoever added it; the owner says who manages a domain, not who may use it. Users still approve each client on the consent screen. The configured domains, `*` and localhost keep working as laravel/mcp documents. Set `cortex.redirect_domains.enabled` to `false` to use the configured domains alone. The policy in `cortex.policies` receives the owner on `create`.

#### Who may manage an owner's domains

For a domain with an owner, the bundled `RedirectDomainPolicy` lets a signed-in user list, add and remove it when they hold `cortex.redirect-domains.view`, `.create` or `.delete` in the owner's scope (an organization role, say), or when they may update the owner, `$user->can('update', $owner)`, so the owner's own policy decides too. This applies over the JSON API and over MCP, and so in Atrium v2. Guests are refused. So is a domain whose owner row is gone. Domains without an owner need the abilities globally. To decide otherwise, point `RedirectDomainModel` at your own policy class in `cortex.policies`.

## Virtual MCP servers

A virtual MCP server is a database record that exposes a chosen set of registered tools, virtual agents and concrete agents to MCP clients, with its own versioned instructions. It needs no class or deploy. Servers are created and changed through the JSON API, the MCP tools or Atrium, and served on one route for all of them, `mcp/virtual/{server}`, where `{server}` is the server's ULID (the `id` its resource answers).

**Turning it on.** Serving is off by default. Set `cortex.mcp.virtual.enabled` to `true` (`CORTEX_MCP_VIRTUAL_ENABLED=true`) and give `cortex.mcp.virtual.middleware` a list that authenticates, such as `['api', 'auth:api']`. The route is registered only while `enabled` is strictly `true` and the list is not empty; otherwise a warning (`virtual-mcp-route-disabled`) names the reason. `cortex.mcp.virtual.route` (`mcp/virtual`) is the path prefix; the ULID is appended. The middleware list must authenticate: the ULID is not a secret, and a guest the list lets through is refused `connect` by the bundled policy anyway. Read the [warning banner](#configuration) before you turn it on.

**Defining a server.** `POST /cortex/virtual-servers` (`create-virtual-server-tool`):

```json
{
    "name": "Support desk",
    "slug": "support-desk",
    "description": "Tools and agents for the support team.",
    "tools": ["search", "billing__list-invoices-tool"],
    "virtual_agents": ["reviewer"],
    "concrete_agents": ["triage"]
}
```

- `tools` are registered tool names, as virtual agents use them. Only the tools offered to agents are accepted: Cortex's own management tools and the history tool answer 422.
- `virtual_agents` are slugs, resolved within the server's owner first, then among unowned agents. `concrete_agents` are registered names. Attaching an agent also needs `view` on it (`viewOwned` for an owned agent).
- Each entry is served under its MCP name: a tool's `name()`, an agent's slug or a concrete agent's registered name. The name must match `^[a-zA-Z0-9_-]{1,64}$`, and a name used in two lists answers 422 on the later list.
- The lists use sync semantics: `PATCH /cortex/virtual-servers/{server}` replaces each list it is given and leaves the others alone.
- Instructions are versioned like agent prompts. `POST /cortex/virtual-servers/{server}/versions` with `{"content": "...", "publish": true}` adds and publishes one, and `POST .../versions/{version}/publish` moves the published pointer to any version of the server, an older one included.

The server resource answers `id`, `owner_type`, `owner_id`, `published_version`, the three lists and `missing: {tools, virtual_agents, concrete_agents}`, always present. `missing` names the entries that no longer resolve: a tool no longer registered or offered, the id of a virtual agent deleted since, a concrete agent no longer registered.

**MCP tools.** `list-virtual-servers-tool`, `create-virtual-server-tool`, `show-virtual-server-tool`, `update-virtual-server-tool`, `delete-virtual-server-tool`, `list-virtual-server-versions-tool`, `create-virtual-server-version-tool`, `show-virtual-server-version-tool` and `publish-virtual-server-version-tool` take the same input and answer the same shapes as the routes.

**Owners.** A server may belong to an owner, exactly as a virtual agent may: `owner_type` and `owner_id` on create, as a lookup key on every slug-taking route and tool, `all_owners` on the list, the same 422 / 403 / 404 rules and the hybrid rule. An unowned server may not list an owned virtual agent; an owned server may list its owner's agents and unowned ones, never another owner's. Deleting an owner leaves its servers in place, served to nobody (404, and a `virtual-mcp-orphaned-owner` warning), until you run `php artisan cortex:virtual-agents:orphans --servers` (with `--agents` to handle agents in the same run) to list them, `--delete` them or reassign them with `--reassign-type=` and `--reassign-id=`.

**What a client gets.** Every request (`initialize`, `tools/list`, `tools/call`) checks `connect` on the server for the caller (`connectOwned` for an owned server), so revoked access takes effect on the next call. An unknown ULID, a malformed one, a refused caller and a server whose owner is gone all answer the same 404, so a client cannot tell them apart.

- **Instructions** are the published version's content, read through the [publication cache](#publication-cache) under the server id and forgotten on publish, update and delete. A server with no published version answers "This server has no published version.": a `tools/call` gets a tool error (`isError` true), and `initialize` and `tools/list` a JSON-RPC error.
- **Registered tools** run as the connecting caller, each with its own authorization, as they do through an agent.
- **Agents** are served as tools that take one required `prompt` string, at most `AgentAsMcpTool::MAX_PROMPT_LENGTH` characters, and run with the agent's own timeout and its published prompt. `tools/list` leaves out every agent the caller may not `run` (`runOwned` for an owned agent), name and description included, and a call re-checks `run`. A refused call answers `Unauthorized.`, an invalid prompt the field message, and a failed run (a provider error, a sub-agent cycle) `The agent run failed.`, each as a tool error while the server stays served.
- **Order.** Tools in their list order, then virtual agents by slug, then concrete agents.
- **Drift.** When a tool and an agent come to share an MCP name (an agent registered after the server was saved), the tool is served and a `virtual-mcp-name-collision` warning is logged. A stale entry is skipped, the rest is served and a `virtual-mcp-stale-entry` warning is logged. Each warning is logged once per server and entry per `cortex.mcp.warning_ttl` seconds.

**Cost.** Exposed agents spend model tokens on every call by a caller allowed to `connect` and `run`. Cortex puts no rate limit, cost cap or concurrency limit on them. Grant `cortex.virtual-servers.connect` and the agents' `run` with that in mind, and add a rate-limiting middleware to `cortex.mcp.virtual.middleware` if you need one.

**Auditing.** Server and version changes are audited like agents' (see [Auditing](#auditing)), and an agent run through a server is the usual run entry with the server's `virtual_server_id`.

**Full guide:** [Policies](docs/policies.md#virtual-mcp-servers). It covers the abilities per operation and the hybrid rule for owned servers.

## Auditing

Cortex keeps no audit log of its own: it requires refactor-circus/keen and records through it. Keen writes these entries with source `cortex`:

- **Changes.** Every action that changes a Cortex record (agents and their versions, virtual MCP servers and their versions, overrides and their versions, redirect domains) writes one entry. Records are named by what identifies them: a tool description by its `tool`, server instructions by their `server`, a concrete agent override by its `agent`, a redirect domain by its `domain`, and each version as `"{parent label} v{version}"`, such as `list-x-tool v3`.
- **Agent runs.** Each run writes one `virtual_agent.ran` entry, about the virtual agent, or one `concrete_agent.ran` entry. The context holds the run's `invocation_id`, the `provider` and `model` of a virtual agent's run (`null` when the response lacks them) or the registered `agent` of a concrete one, and the token usage as flat `prompt_tokens` and `completion_tokens`, plus `cache_read_tokens` and `reasoning_tokens` when the provider reports them. A failed run writes no entry.
- **Agent tool calls.** Each agent call to a tool registered with Cortex writes one `agent_tool_call.recorded` entry, with surface `cortex`. The context holds the `tool` (its registered name), the owning `package` (null for a tool of your own), the run's `invocation_id`, the call's `tool_invocation_id`, the `agent` class, `failed`, the exception class as `error` (failures only), `duration_ms` and `argument_keys`, the sorted argument names. Calls to tools Cortex does not hold are not recorded.

- **Owned virtual agents.** Every entry about a virtual agent (its runs and its changes) carries `owner_type` and `owner_id` as top-level context keys, null for an unowned agent, and Keen labels an owned agent `{slug} ({owner_type}:{owner_id})`, such as `reviewer (workspace:12)`.
- **Virtual MCP servers.** Creating, updating and deleting a server, and adding or publishing one of its versions (an older version published again included), each write one entry about the server, with `owner_type` and `owner_id` in context. A server is labelled `{slug}` or `{slug} ({owner_type}:{owner_id})`, and a version `{server label} v{n}`. An agent run through a virtual server writes its usual `virtual_agent.ran` or `concrete_agent.ran` entry, with the server's `virtual_server_id` added to the context.

No entry holds an agent's input, its response text or tool argument values.

If Keen cannot write an entry (its tables are missing, its database is down), the failure is reported through Laravel's `report()` and the run or tool call completes as if nothing happened; that entry is lost. Run Keen's migrations before the first agent run.

Long agent loops write one entry per tool call. To drop the tool-call entries only, list `RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordedActionEvent` in `keen.ignore`. Set `cortex.audit.enabled` (`CORTEX_AUDIT_ENABLED`) to false to record nothing of Cortex's: agents and their tools work the same, and no history is served.

### History

Cortex's history is served by Keen, in the places Cortex opts in to with Keen 4:

- `GET /cortex/history` (route `cortex.history.index`), under Cortex's `routes.prefix` and behind its `routes.middleware`, registered with `Keen::historyRoutes('cortex')` while `cortex.keen.history.routes` (`CORTEX_KEEN_HISTORY_ROUTES`) is on. It is read when the routes load, so re-run `php artisan route:cache` after changing it.
- Keen's history tool for `cortex`, which `CortexServer::createContext()` adds with `Keen::historyTools('cortex')` while `cortex.keen.history.mcp` (`CORTEX_KEEN_HISTORY_MCP`) is on, and which tool search finds beside Cortex's own tools. It is never offered to agents.

Both flags default to on and are read strictly: only `true` serves. Keen's `keen.history.enabled` switches every package's history off. Both answer Cortex's entries, newest first, with Keen's filters (see Keen's README, "Package history"). With `cortex.audit.enabled` off the route answers 404 and the tool is not offered. Cortex decides who may read it with `Keen::authorizeHistory('cortex', ...)`: guests are refused; with `cortex.authorization.enabled` off every signed-in user may read it; otherwise the whole history needs `cortex.audit.view`, and one record's history needs `view` on the record (`viewOwned` for an owned virtual agent or virtual server), or `viewAny` on its class once it is gone. The history of a virtual agent or virtual server that is gone, or whose owner is gone, needs `cortex.audit.view`; a server version's history follows its server.

## Events

- **Model events:** every Eloquent hook of every Cortex model fires its own class, such as `VirtualAgentCreatingEvent`, `VirtualAgentVersionSavedEvent` or `ConcreteAgentOverrideDeletedEvent`.
- **Action events:** every action fires a start and a finish event, such as `VirtualAgentVersionPublishingActionEvent` and `VirtualAgentVersionPublishedActionEvent`, or `VirtualAgentRunningActionEvent` and `VirtualAgentRanActionEvent`. The start event fires before the work. The finish event fires after the transaction commits, and only on success.
- **Listening to a whole family:** listen to `ModelLifecycleEvent`, `ActionStartingEvent` or `ActionFinishedEvent` (in `RefactorCircus\Keystone\Contracts`) to receive every event of that family.

**Full guide:** [Events](docs/events.md). It lists every action with its two events and what they carry.

## Failed actions and analytics

Every action that fires an event when it starts and when it finishes also fires one when it fails: `...FailedActionEvent`, named after the starting event. It carries the exception first, then what the starting event carried, and the exception still reaches the caller. Failed events fire at once, not after a commit, since the action's own work was rolled back.

```php
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentVersionCreatingFailedActionEvent;

Event::listen(function (ConcreteAgentVersionCreatingFailedActionEvent $event): void {
    report_to_ops($event->exception);
});
```

An exception often cannot be serialized, so in a queued listener copy what you need from it first. Listen for every failure in the suite with `RefactorCircus\Keystone\Contracts\ActionFailedEvent`.

With `keen.failures` on, [Keen](https://github.com/Refactor-Circus/Keen) records failed actions in the audit log too, without the message or the input.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `cortex.spotlight.events` are tracked for signed-in users. Set `CORTEX_SPOTLIGHT_ENABLED=false`, or turn off the `cortex.spotlight` flag, to stop. Cortex does not require Spotlight.

## Testing Your Integration

Fake agent responses with the Laravel AI SDK's testing helpers. Virtual agents all run through `RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent`; concrete agents are faked through their own class:

```php
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;

DbAgent::fake(['Canned response.']);
TriageAgent::fake(['Canned triage.']);

DbAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'tickets'));
```

## Upgrading to Keystone 4 and Keen 4

This release requires Keystone `^4.0` and Keen `^4.0`. In short (the full steps are in [UPGRADE.md](UPGRADE.md)):

1. **Cortex's history stays on** behind `cortex.keen.history.routes` and `cortex.keen.history.mcp`, both on by default; re-run `php artisan route:cache`.
2. **Agents get a package's history tool only where the package opts in** with `Keen::historyTools()` in its server's `createContext()`.
3. **Tool hooks are gone:** a tool another package hooked onto a server must be declared by the package that owns it.

## Upgrading to 3.2

Cortex 3.2 adds virtual MCP servers, off by default. In short (the full steps are in [UPGRADE.md](UPGRADE.md)):

1. **Run the migration:** `php artisan migrate` (publish or copy `2026_12_11_000002_create_cortex_virtual_server_tables.php` first).
2. **Grant the new abilities** `cortex.virtual-servers.{view,create,update,delete,connect}` where you want them; host policies and Gates without them refuse them.
3. **`CortexServer` serves nine more tools** (42), and a published config keeps working without the new `policies`, `tables` and `mcp.virtual` keys.

## Upgrading to 3.1

Cortex 3.1 adds a migration and changes the publication cache keys. In short (the full steps are in [UPGRADE.md](UPGRADE.md)):

1. **Run the migration, then deploy:** `php artisan migrate` (publish or copy `2026_12_11_000001_add_owner_to_cortex_virtual_agents.php` first) before the new code serves requests. Existing agents stay unowned.
2. **A cold publication cache once:** virtual agent cache keys now include the owner, so each published prompt is read from the database once after the deploy.
3. **No old processes once owned agents exist:** code before 3.1 resolves slugs without the owner and uses other cache keys. Restart queue workers and Octane with the deploy, and create owned agents only when no old process is left.
4. **MySQL:** the (`owner_key`, `slug`) unique index takes up to 2,040 bytes in utf8mb4, so the table needs the `DYNAMIC` (the default since MySQL 5.7.9) or `COMPRESSED` row format.
5. **Host policies** for `VirtualAgentModel` need the owner-aware `*Owned` abilities to allow owned agents, and middleware reading `$request->route('agent')` now gets the slug string.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Cortex! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Refactor Circus](https://github.com/Refactor-Circus)
- [All Contributors](../../contributors)

## License

Cortex is open-sourced software licensed under the [MIT license](LICENSE.md).
