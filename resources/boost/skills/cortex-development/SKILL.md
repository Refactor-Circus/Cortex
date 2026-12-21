---
name: cortex-development
description: >
  Configure and apply the Cortex package in Laravel applications: DB-backed
  virtual agents with versioned prompts, registered concrete (class-based)
  agents with overridable prompts and toolsets, a tool registry with
  versioned description overrides, and an MCP server registry with versioned
  instruction overrides and tool list overrides, and DB-defined virtual MCP
  servers that expose chosen tools and agents to MCP clients, exposed through a JSON API
  (described by openapi.json and a typed TypeScript client) and an MCP
  server, with Atrium v2 as the optional UI. Offers every suite package's
  MCP server and tools to agents, and audits changes, agent runs and agent
  tool calls through Keen.
license: MIT
metadata:
  author: Jay Fletcher
---

# Cortex

Use this skill when a Laravel application needs to integrate the `refactor-circus/cortex` package to configure or run virtual agents (DB records with immutably versioned prompts), manage concrete agents defined in code, and register AI tools, all built on the Laravel AI SDK.

## Primary Goal

- apply the `refactor-circus/cortex` package's public API in the smallest correct way

## Workflow

### 1. Install and migrate

```bash
composer require refactor-circus/cortex
php artisan passport:install   # unless the app already runs Passport
php artisan vendor:publish --tag="cortex-migrations"
php artisan migrate
```

Cortex requires `refactor-circus/keen` (the suite's audit log) and `refactor-circus/keystone`, both installed with it; `migrate` runs Keen's migrations too. Run them before the first agent run: Cortex records every run and agent tool call through Keen.

The routes authenticate with Passport's `auth:api` guard: put the `api` guard on the `passport` driver in `config/auth.php` (`'api' => ['driver' => 'passport', 'provider' => 'users']`) and give the user model `Laravel\Passport\HasApiTokens` (implementing `Laravel\Passport\Contracts\OAuthenticatable`).

Publish config only when route prefix, middleware, MCP transports, or config-registered tools must change:

```bash
php artisan vendor:publish --tag="cortex-config"
```

### 2. Secure the surface before enabling it

The API routes and MCP server manage **and execute** agents. The routes and the MCP web transport are on by default and default to `['api', 'auth:api']` (Passport), so a guest gets 401; the local transport is on only while `APP_ENV` is `local`; Atrium 2.1 (step 3) signs its users in to that guard with Passport's cookie. Never drop the auth middleware; to keep another guard, replace it (e.g. `['api', 'auth:sanctum']`):

```php
// config/cortex.php
// shared suite sections, last in the file, in this order:
'routes' => ['enabled' => filter_var(env('CORTEX_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN), 'prefix' => 'cortex', 'middleware' => ['api', 'auth:api']],
'mcp' => [
    'web' => ['enabled' => filter_var(env('CORTEX_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN), 'route' => 'mcp/cortex', 'middleware' => ['api', 'auth:api']],
    'local' => ['enabled' => filter_var(env('CORTEX_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN), 'handle' => 'cortex'], // php artisan mcp:start cortex
    'servers' => [], 'warning_ttl' => 3600,
    'virtual' => ['enabled' => filter_var(env('CORTEX_MCP_VIRTUAL_ENABLED', false), FILTER_VALIDATE_BOOLEAN), 'route' => 'mcp/virtual', 'middleware' => []], // step 11; middleware must authenticate
],
'authorization' => ['enabled' => filter_var(env('CORTEX_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN)],
'policies' => [/* Model::class => Policy::class */],
'audit' => ['enabled' => filter_var(env('CORTEX_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN)],
```

`cortex.authorization.enabled` (default `true`, the same meaning in every suite package) switches the checks below: off, every signed-in caller passes every Cortex check and can do everything, while the route and MCP middleware still authenticate and guests are still refused. A legacy plain `'authorization' => false` is read as off. Never turn it off on a multi-user install.

With authorization on, every API endpoint and MCP tool that touches a model is also checked through the Gate against `cortex.policies`, as the signed-in user or as a guest. For records without an owner, the bundled policies ask named abilities globally through Keystone's `Permissions` (a role store such as Guardian, or else the host Gate) and refuse guests: `cortex.virtual-agents.{view,create,update,delete,run}`, `cortex.concrete-agents.{view,update,delete,run}`, `cortex.tools.{view,update,delete}`, `cortex.servers.{view,update,delete,manage-tools}`, `cortex.redirect-domains.{view,create,delete}` (in the owner's scope for an owned domain, where a user who may update the owner is also allowed), `cortex.virtual-servers.{view,create,update,delete,connect}`, `cortex.settings.view` and `cortex.audit.view`. The default `admin` role gets all but `cortex.servers.manage-tools` and redirect-domain create/delete; `member` gets the two agent `view`s. Without a role store, grant them on the Gate (`Gate::define('cortex.virtual-agents.view', ...)` or `Gate::before`). To decide differently, extend the bundled policy (e.g. `RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy`), override the ability (`update`, `delete`, `publish`, `run`, ...) and point the model at it in `cortex.policies`. Version policies defer to their virtual agent or override: `view` to read, `update` to add or publish.

Owned virtual agents (step 6) follow the hybrid rule: the `cortex.virtual-agents.*` ability in the owner's scope, or `view` (list, view, run) / `update` (create, update, delete, publish) on the owner by its own policy; a global grant counts for every owner. The Gate is asked the owner-aware abilities `viewAnyOwned($user, $owner)`, `createOwned($user, $owner)`, `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned` for them, so a host policy without those refuses every owned agent; extend the bundled policy to inherit them. Overriding `view`, `update` and the rest changes unowned agents only.

### 3. Add a UI with Atrium v2 (optional)

Cortex's PHP is API and MCP only: no views, screens or Blade directives. For screens, install Atrium 2.1 (`refactor-circus/atrium`; the module is built for its shared API `2.0`, which Atrium 2.0 refuses): Cortex ships its Atrium front-end module (JavaScript built to `dist/atrium/`, declared in `composer.json` `extra.atrium`), which Atrium's page loads and which manages virtual agents, concrete agents, runs, tools, MCP servers and owners' redirect domains by calling Cortex's JSON API through `@refactor-circus/cortex-client`. Configure its Cortex integration on Atrium's side (`atrium.integrations.cortex.*`, see Atrium's README), keep `cortex.routes.enabled` on, and make sure Atrium's users pass `cortex.routes.middleware`; every call is checked against `cortex.policies` like any other API call.

### 4. Register tools

Tools implement `Laravel\Ai\Contracts\Tool` (`description()`, `handle()`, `schema()`) or extend `Laravel\Mcp\Server\Tool` (wrapped for agent use automatically). String config keys set the registered name; unkeyed entries derive it from the tool:

```php
// config/cortex.php
'tools' => [
    'search' => \App\Ai\Tools\SearchTool::class,
    \App\Mcp\Tools\LookupTool::class,
],

// or at runtime (e.g. in a service provider):
use RefactorCircus\Cortex\Facades\Cortex;
Cortex::tools()->register('search', \App\Ai\Tools\SearchTool::class);
```

Tag tools to group them for tool lists and agent tool pickers: `Cortex::tools()->register($name, $class, ['catalog'])`, a config entry `'lookup' => ['class' => LookupTool::class, 'tags' => ['catalog']]`, or namespace patterns under `cortex.tool_tags.namespaces` (default `App\\Domains\\{tag}\\` and `App\\Modules\\{tag}\\`, `{tag}` = one namespace segment, kebab-cased). Packages registering their own tools should tag them with the package name. Filter with `GET /cortex/tools?tag=` or the `list-tools-tool` `tag` argument.

To let a tool's description be overridden at runtime (versioned + published like agent prompts), extend `RefactorCircus\Cortex\Domains\Tool\Support\Tool` or use the `RefactorCircus\Cortex\Domains\Tool\Concerns\HasVersionedDescription` trait. Manage overrides through the `/cortex/tools/{tool}/description` endpoints.

MCP server *instructions* work the same way. Cortex's own server is always registered as `cortex`; register app servers under `cortex.mcp.servers` config (string keys name them; unkeyed entries derive the name from `#[Name]` or the class basename) or at runtime with `Cortex::servers()->register('support', \App\Mcp\SupportServer::class)`. For published overrides to be served to MCP clients, the server must extend `RefactorCircus\Cortex\Domains\ConcreteServer\Support\Server` or use the `RefactorCircus\Cortex\Domains\ConcreteServer\Concerns\HasCortexOverrides` trait. The old `Domains\McpServer\Support\Server` and `Concerns\HasVersionedInstructions` names still load as deprecated aliases (removed next major); write new code against `Domains\ConcreteServer`.

A registered server's *tool list* can be overridden too: `PUT /cortex/servers/{server}/tools` `{tools: [...]}` or the `update-server-tools-tool` MCP tool stores a list of names (a code tool's `name()` first, otherwise a registered Cortex tool name; the code tool wins when both match), and clients get exactly that list in that order (`[]` serves no tools). `DELETE /cortex/servers/{server}/tools` or `clear-server-tools-tool` restores the code tools. The `cortex` server cannot be overridden. Stale entries are skipped and reported in `missing_tools`. Both check the `updateTools` ability, which the bundled policy answers with `cortex.servers.manage-tools` (no default role holds it): grant it only to users you trust to put any registered tool in front of that server's clients. The tool override needs the `tools` column migration (`vendor:publish --tag="cortex-migrations"`, `migrate`).

### 5. Register concrete agents

Class-based agents extend `RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent` and declare `defaultInstructions()` and `defaultTools()`:

```php
use RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent;

class TriageAgent extends Agent
{
    public function defaultInstructions(): string
    {
        return 'Decide whether the report duplicates an open issue.';
    }

    public function defaultTools(): iterable
    {
        return [new \App\Ai\Tools\SearchIssues];
    }
}
```

Register under `cortex.agents` config (string keys name them; unkeyed entries use the kebab-cased class basename) or with `Cortex::agents()->register('triage', TriageAgent::class)`. The agent then runs everywhere with the published Cortex prompt override and toolset override when they exist. The toolset override picks from the class's own tools and registered Cortex tools and stores registered names; unresolvable names are skipped at run time. Add `#[RefactorCircus\Cortex\Domains\ConcreteAgent\Support\LockedTools]` to keep the code toolset: Cortex then rejects toolset overrides (only `null` is accepted) and ignores saved ones, while the prompt stays overridable. Use the `RefactorCircus\Cortex\Domains\ConcreteAgent\Concerns\HasCortexOverrides` trait if the class cannot extend the base. Registered agents without it can still be listed, run and used as sub-agents, but ignore overrides.

### 6. Manage agents via the API (or MCP tools)

- `POST /cortex/virtual-agents` — `{name, slug, instructions, provider?, model?, settings?, tools?, sub_agents?, concrete_sub_agents?}`. `instructions` becomes prompt version 1, published. `tools` are registered tool names; `sub_agents` are virtual agent slugs; `concrete_sub_agents` are registered concrete agent names. The lists use sync semantics (send the full desired list). Circular sub-agent references are rejected.
- `PATCH /cortex/virtual-agents/{slug}` — same fields; changed `instructions` are saved as a new published version.
- `GET /cortex/virtual-agents` `?page=&per_page=` — paginated (`per_page` 1-100, default 15), as are the version lists.
- `GET|POST /cortex/virtual-agents/{slug}/versions`, `GET .../versions/{version}`, `POST .../versions/{version}/publish` — prompt versions (rollback = publish an older version).
- `POST /cortex/virtual-agents/{slug}/run` `{input}` — execute; returns `{text, usage}`.
- `GET /cortex/concrete-agents`, `GET /cortex/concrete-agents/{agent}` — registered concrete agents with live and code-declared prompt and tools.
- `GET|POST /cortex/concrete-agents/{agent}/versions`, `POST .../versions/{version}/publish` — prompt override versions.
- `PUT /cortex/concrete-agents/{agent}/tools` `{tools: [...] | null}` — set or clear the toolset override; `DELETE /cortex/concrete-agents/{agent}/override` removes both overrides.
- `POST /cortex/concrete-agents/{agent}/run` `{input}` — execute; returns `{text, usage}`.
- `GET /cortex/search?q=` (route `cortex.search.index`, MCP `search-agents-tool`) — up to 5 virtual agents (name or slug contains `q`) then up to 5 concrete agents (name contains `q`, case-insensitive), as `{type: virtual_agent|concrete_agent, key, name}`; `key` is the slug or registered name. Needs `viewAny` on either agent model; each result is kept only when the caller may `view` it.
- `GET /cortex/runnable-agents` (route `cortex.runnable-agents.index`, MCP `list-runnable-agents-tool`) — every virtual then concrete agent the caller may `run`, same item shape, unpaginated.
- `GET /cortex/settings-summary` (route `cortex.settings-summary.show`, MCP `show-settings-summary-tool`) — `{providers: [{name, models}], tool_count, agent_count, server_count, cache_enabled, can_list_all_owners}`; needs `cortex.settings.view`; `GET /cortex/providers` needs `viewAny` on virtual agents.
- `GET /cortex/providers` — providers with models and default model. Curate via `cortex.providers` config (authoritative when non-empty); otherwise every text-capable laravel/ai provider is offered.
- `GET /cortex/tools` — registered tools with JSON schemas.
- `GET|DELETE /cortex/tools/{tool}/description`, `GET|POST .../description/versions`, `POST .../versions/{version}/publish` — versioned tool description overrides.
- `GET /cortex/servers` — registered MCP servers with their effective instructions.
- `GET|DELETE /cortex/servers/{server}/instructions`, `GET|POST .../instructions/versions`, `POST .../versions/{version}/publish` — versioned server instruction overrides (rollback = publish an older version). The delete keeps a tool override (answering 200 with the instructions resource when one is kept, 204 otherwise).
- `PUT|DELETE /cortex/servers/{server}/tools` — set (`{tools: [...]}`) or clear a server's tool override; needs `updateTools`.
- `GET /cortex/history` — Cortex's audit history, newest first (route `cortex.history.index`), served by Keen under Cortex's prefix and middleware while `cortex.keen.history.routes` is on; 404 while `cortex.audit.enabled` is off.

The MCP server (`RefactorCircus\Cortex\Mcp\CortexServer`) exposes the virtual agent, concrete agent, tool-list, server-instruction, server-tool and redirect-domain operations as 42 MCP tools (the nine virtual MCP server tools of step 11 included), including `search-agents-tool`, `list-runnable-agents-tool`, `show-settings-summary-tool`, `update-server-tools-tool` and `clear-server-tools-tool`. Keen's history tool for `cortex` sits beside them (`CortexServer::createContext()` adds it while `cortex.keen.history.mcp` and `cortex.audit.enabled` are on). The provider and tool-description endpoints are HTTP-only. Structured answers match the JSON API: the record under `data` (lists add `meta` when paginated), and every such tool declares an `outputSchema()`. A guest the policies refuse gets 401 over HTTP, a signed-in user 403; missing records answer `{"message": "Not found."}`.

Owned virtual agents: a virtual agent may belong to an owner (any model). Name it with `owner_type` (morph alias, or model class name without one; max 64, no `:`) and `owner_id` (max 128). `POST /cortex/virtual-agents` with the pair creates the agent for that owner; every slug route and tool takes the pair as a lookup key (query for `GET`/`DELETE`, body or query for `POST`/`PATCH`), and without it the slug resolves among unowned agents, so always send the pair for an owned agent. Slugs are unique per owner, and an agent's owner never changes. The list, search and runnable agents answer that owner's agents with the pair, unowned ones without it, and every owner's with the boolean `all_owners` set to true (needs the global `cortex.virtual-agents.view`; the settings summary's `can_list_all_owners` tells a UI). A half pair answers 422, an unreachable or missing owner 403. An owned agent's sub-agents may be its owner's agents, unowned agents or concrete agents; an unowned agent may not use an owned one. Deleting an owner never deletes its agents: run `php artisan cortex:virtual-agents:orphans` (`--delete`, or `--reassign-type=` with `--reassign-id=`) when an owner is deleted, and never reuse an owner's id.

For a JavaScript or TypeScript front end, use the committed `openapi.json` (every `cortex.*` route, paths relative to `cortex.routes.prefix`) or the typed client in the package's `client/` folder, `@refactor-circus/cortex-client` (TypeScript source, not on npm): `createCortexClient({ baseUrl: 'https://app.test/cortex', headers, fetch, credentials })` returns an openapi-fetch `Client<paths>`, e.g. `client.GET('/search', { params: { query: { q } } })`. Cortex maintainers regenerate both with `composer client:generate` (needs Node); tests fail while either is stale.

From code, call the Actions with their typed input (`RefactorCircus\Keystone\Data\Data` classes in each domain's `Data` namespace), never arrays: `app(CreateVirtualAgentAction::class)->execute(new CreateVirtualAgentData(name: 'Support', slug: 'support-agent', instructions: '...'))`, or `CreateVirtualAgentData::from($input)` to validate untrusted input first. `UpdateVirtualAgentData` changes only the fields given. Cortex stands on `refactor-circus/keystone`: its event contracts live in `RefactorCircus\Keystone\Contracts`.

Published agent prompts, concrete agent overrides, description overrides, and server instruction overrides are cached (`cortex.cache` config: Redis preferred with stale-while-revalidate, other stores cache until publish invalidates; disable with `'cache' => ['enabled' => false]`).

### 7. Run agents from code

```php
use RefactorCircus\Cortex\Facades\Cortex;

$response = Cortex::runVirtualAgent('coordinator', 'Summarize the open tickets.');
$response->text;

Cortex::virtualAgent('coordinator')->stream('...'); // full laravel/ai agent
Cortex::runConcreteAgent('triage', '...');

// An owner's agent: resolved within that owner, never among unowned ones.
Cortex::runVirtualAgent('reviewer', $input, owner: $workspace);
```

Provider/model/settings fall back to the app's `config/ai.php` defaults when unset on a virtual agent.

### 8. React to changes

- Model events: one class per Eloquent hook per model, e.g. `RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentVersionCreatedEvent` (`$event->version`).
- Action events: a start and a finish event per action, e.g. `VirtualAgentVersionPublishingActionEvent` then `VirtualAgentVersionPublishedActionEvent` (`$event->agent`), or `VirtualAgentRunningActionEvent` then `VirtualAgentRanActionEvent` (`$event->agent`, `$event->data->input`, `$event->response`). Each action writes inside one database transaction; finish events fire after commit and only on success.
- Listen to `RefactorCircus\Keystone\Contracts\ActionFinishedEvent` or `ModelLifecycleEvent` to see a whole family. In tests, fake only the events you assert on: `Event::fake([VirtualAgentVersionPublishedActionEvent::class])`.

### 9. Test the integration

```php
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;

DbAgent::fake(['Canned response.']);      // virtual agents
TriageAgent::fake(['Canned triage.']);    // concrete agents fake through their own class
// ...run the agent via API, MCP, or Cortex::runVirtualAgent()...
DbAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'tickets'));
```

Always fake — unfaked runs require a configured AI provider.

### 10. Suite packages and auditing

Every Refactor Circus suite package with an MCP server is offered to agents without any call from the package: Cortex walks Keystone's `PackageRegistry` and registers each package's server and tools (every tool the server's `createContext()` builds it with, so Keen's history tool from `Keen::historyTools('{key}')` counts while `{key}.keen.history.mcp` is on). Each package's own config decides, and a package with no `cortex` section is on:

```php
// config/billing.php, the package's own file
'cortex' => [
    'enabled' => filter_var(env('BILLING_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN), // `{key}.cortex.enabled`: off hides the server and tools from agents
    'server' => 'billing',                    // `{key}.cortex.server`: the registered name (default: the key)
    'tags' => ['billing'],                     // `{key}.cortex.tags`: the tools' tags (default: [server name])
    'tools' => ['list-invoices-tool'],         // `{key}.cortex.tools`: only these tools, by bare name (null = all, [] = none)
],
```

Agents see each package tool as `{key}__{tool}` (billing's `list-invoices-tool` is `billing__list-invoices-tool`), so packages offering a tool of the same name never collide; use that name in virtual agents' `tools` and other registered-tool lists. The package's own MCP server, `{key}.cortex.tools`, published description overrides and `Cortex::packages()` keep the bare names; directly registered tools and Cortex's own keep their names. Keep each `{key}__{tool}` within 64 characters of letters, digits, `_` and `-`: Cortex throws an `InvalidPackageToolNameException` for one that is not, and never renames it. A name already registered through `cortex.mcp.servers`, `cortex.tools` or `register()` wins; the package's is skipped and listed by `Cortex::packages()->skipped()`. Ask what Cortex made of a package with `Cortex::packages()->for('billing')` (`active()`, `serverName()`, `tags()`, `tools()`, `instructions()`, `description($tool)`). While an agent calls a tool registered with Cortex, the request runs in the `cortex` surface (`Surface::entered()` is `cortex`), so suite packages record it as `cortex`, not `mcp`; the tool's own policy checks still apply.

Keen records, with source `cortex`: every change, one `virtual_agent.ran` / `concrete_agent.ran` entry per run (ids, provider, model, `prompt_tokens`, `completion_tokens`) and one `agent_tool_call.recorded` entry per agent tool call (tool, package, ids, agent, `failed`, `error`, `duration_ms`, `argument_keys`). Never inputs, responses or argument values. A failed audit write is reported and the run continues. Drop tool-call entries with `keen.ignore` (`AgentToolCallRecordedActionEvent`), or everything with `cortex.audit.enabled` false. History (`GET /cortex/history` and Keen's history tool for `cortex`) is served by Keen where Cortex opts in (`cortex.keen.history.routes` / `.mcp`, both on by default); Cortex's rule (`Keen::authorizeHistory('cortex', ...)`) asks `cortex.audit.view` for the whole history and `view` for one record.

### 11. Virtual MCP servers

A virtual MCP server is a DB record that exposes a chosen set of registered tools, virtual agents and concrete agents to MCP clients, with versioned, published instructions; use it instead of writing a server class when the set changes at runtime or belongs to an owner.

- Manage: `GET|POST /cortex/virtual-servers` `{name, slug, description?, tools?, virtual_agents?, concrete_agents?, owner_type?, owner_id?}`, `GET|PATCH|DELETE /cortex/virtual-servers/{slug}`, `GET|POST .../versions` `{content, publish?}`, `GET .../versions/{version}`, `POST .../versions/{version}/publish` (any version, an older one included). MCP: `list-virtual-servers-tool`, `create-virtual-server-tool`, `show-virtual-server-tool`, `update-virtual-server-tool`, `delete-virtual-server-tool`, `list-virtual-server-versions-tool`, `create-virtual-server-version-tool`, `show-virtual-server-version-tool`, `publish-virtual-server-version-tool`.
- Lists: `tools` are registered tool names offered to agents (Cortex's management tools are refused), `virtual_agents` are slugs (the server's owner first, then unowned), `concrete_agents` are registered names. Each MCP name must match `^[a-zA-Z0-9_-]{1,64}$`, and a name in two lists answers 422. The resource's `missing` names stale entries per list.
- Owners: the same `owner_type` / `owner_id` / `all_owners` rules as owned virtual agents. An unowned server may not list owned agents; an owned one may list its owner's and unowned ones.
- Serve: set `cortex.mcp.virtual.enabled` to `true` and `cortex.mcp.virtual.middleware` to an authenticating list (`['api', 'auth:api']`); with empty middleware the route is not registered. Clients connect to `mcp/virtual/{server}`, where `{server}` is the server's ULID (the resource's `id`). Every request checks `connect` (`connectOwned` for an owned server); unknown, refused and orphaned servers all answer 404. A server with no published version answers "This server has no published version.".
- Agents are served as tools taking one `prompt` (at most `AgentAsMcpTool::MAX_PROMPT_LENGTH` characters); `tools/list` hides agents the caller may not `run` and a call re-checks `run`. They spend model tokens with no rate limit or cost cap: grant `cortex.virtual-servers.connect` and `run` accordingly.
- Owner deleted: `php artisan cortex:virtual-agents:orphans --servers` (add `--agents` for both).

## Rules, References, and Templates

Read before executing:

- `config/cortex.php` — routes, MCP transports, authorization switch, audit, cache, providers, tools, concrete agents, policies, tables (`cortex.tables`: rename before migrating; read through `RefactorCircus\Cortex\Support\Tables::name()`, never literal `cortex_*` names)
- `docs/policies.md` — which ability each endpoint and MCP tool checks
- `docs/events.md` — every action with its start and finish events
- `README.md` — full route table and payload examples
- `openapi.json` — the machine-readable API description the TypeScript client is generated from

## Examples

- Wire a support agent: register a `search` tool, `POST /cortex/virtual-agents` with `{"name": "Support", "slug": "support-agent", "instructions": "...", "tools": ["search"]}`, then `Cortex::runVirtualAgent('support-agent', $question)`.
- Safe prompt iteration: `POST /cortex/virtual-agents/support-agent/versions` with new content (unpublished), verify, then publish it.
- Tune a code agent without a deploy: register it under `cortex.agents`, then publish a prompt override version or `PUT .../tools` for it; `DELETE .../override` returns it to its code declarations.

## Anti-patterns

- do not document package internals here; keep the skill focused on adoption in Laravel apps
- do not edit prompt version content — versions are immutable; create a new version and publish it (concrete agent, tool description and server instruction override versions work the same way)
- do not run the routes or the MCP web transport (both on by default) without auth middleware, and never treat a virtual MCP server's ULID as a secret: `cortex.mcp.virtual.middleware` must authenticate
- do not address a virtual MCP server by id in the management API or MCP tools: they take the slug and the owner pair; only the serve URL uses the ULID
- do not look for Cortex views, screens or UI config: Cortex v2's PHP has none; its screens are the Atrium module in `atrium/` (built to `dist/atrium/`), loaded by Atrium v2
- do not attach tool class names to agents — attach the registered tool *names* from the registry
- do not open `updateTools` (`cortex.servers.manage-tools`) to guests or untrusted roles, and do not register Cortex's own management tools in the tool registry unless every client of the servers you override may manage Cortex
