# Release Notes

## [Unreleased](https://github.com/Refactor-Circus/Cortex/compare/v4.0.1...HEAD)

### Added

- Keen's audit of Cortex is behind the `cortex.keen` feature, on by default: with Pennant the flag decides, without it `cortex.audit.enabled` (`CORTEX_AUDIT_ENABLED`) does, as before.
- Every feature can be turned on and off with a [Laravel Pennant](https://laravel.com/docs/pennant) flag, `cortex.{feature}`, starting at its config switch. Without Pennant the config switches decide, as before. See "Features" in the README.
- A suite package may declare a `cortex` feature, and its own `{key}.cortex` flag then decides whether its server and tools are offered to agents. Without Pennant, or for a package that declares none, `{key}.cortex.enabled` decides. Either may now change while the process runs.
- Every action fires a failed event, `...FailedActionEvent`, when it throws. The exception still reaches the caller.
- With Spotlight installed, the events in `cortex.spotlight.events` are tracked for signed-in users, behind the `cortex.spotlight` feature (`CORTEX_SPOTLIGHT_ENABLED`, on by default).

### Changed

- Requires `refactor-circus/keystone` and `refactor-circus/keen` `^4.1`.
- With Pennant installed, routes are always registered and answer 404 while their flag is off. Rebuild the route cache when upgrading. Without Pennant nothing changes.

## [v4.0.1](https://github.com/Refactor-Circus/Cortex/compare/v4.0.0...v4.0.1) - 2026-12-30

Released as v4.0.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v4.0.0](https://github.com/Refactor-Circus/Cortex/compare/v3.2.0...v4.0.0) - 2026-12-21

Released as v4.0.0, a major release. Cortex builds on Keystone 4 and Keen 4. It reads the tools a package's MCP server really serves, and opts its own history in to Keen 4. Read [UPGRADE.md](UPGRADE.md), "Upgrading to Keystone 4 and Keen 4", before deploying.

### Breaking

- Requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`. `dev-main` is now aliased to `4.0.x-dev`.
- `PackageIntegration` no longer reads tools hooked onto a package's server through `McpHooks::toolsFor()`, which Keystone 4 removed.
- Agents see a package's Keen history tool only where the package adds `Keen::historyTools()` to its server.

### Added

- `cortex.keen.history.routes` and `cortex.keen.history.mcp` (`CORTEX_KEEN_HISTORY_ROUTES`, `CORTEX_KEEN_HISTORY_MCP`), strict booleans, on by default: Cortex registers `GET /cortex/history` with `Keen::historyRoutes('cortex')` and adds `list-cortex-history-tool` in `CortexServer::createContext()` with `Keen::historyTools('cortex')`.
- `PackageIntegrations::serverTools()` (internal): a package's tools are read from the context its server builds, once per tool registry, so tools added in `createContext()` reach agents. A context that throws is reported and the declared `TOOLS` are offered.

### Changed

- The test suite calls `Http::preventStrayRequests()`, so no test reaches a real LLM provider.

## [v3.2.0](https://github.com/Refactor-Circus/Cortex/compare/v3.1.0...v3.2.0) - 2026-12-11

Hosts and Atrium users can now define MCP servers in the database. A virtual MCP server exposes a chosen set of registered tools, virtual agents and concrete agents to MCP clients, with versioned, published instructions, and may belong to an owner like a virtual agent. Serving is off by default and needs an authenticating middleware list. Nothing changes for an install that does not turn it on, but the release adds a migration, nine MCP tools on `CortexServer` and five abilities. Read [UPGRADE.md](UPGRADE.md), "Upgrading to 3.2 from 3.1", before deploying.

### Added

- **Virtual MCP servers.** A new migration, `2026_12_11_000002_create_cortex_virtual_server_tables.php`, adds three tables: `virtual_servers`, `virtual_server_versions` and the `virtual_server_agents` pivot. A server has a `name`, a `slug` unique within its owner, an optional `description`, and three lists: `tools` (registered tool names), `virtual_agents` (slugs, resolved within the server's owner first, then among unowned agents) and `concrete_agents` (registered names). Only its instructions are versioned. Each entry's MCP name must match `^[a-zA-Z0-9_-]{1,64}$`, and the same name in two lists answers 422 on the later field. `tools` takes only the tools offered to agents: Cortex's own management tools and the history tool answer 422. Attaching an agent also needs `view` (`viewOwned` for an owned one) on it.
- **The management API and tools.** `GET|POST /cortex/virtual-servers`, `GET|PATCH|DELETE /cortex/virtual-servers/{server}`, `GET|POST /cortex/virtual-servers/{server}/versions`, `GET /cortex/virtual-servers/{server}/versions/{version}` and `POST /cortex/virtual-servers/{server}/versions/{version}/publish` (routes `cortex.virtual-servers.*`). The matching MCP tools are `list-virtual-servers-tool`, `create-virtual-server-tool`, `show-virtual-server-tool`, `update-virtual-server-tool`, `delete-virtual-server-tool`, `list-virtual-server-versions-tool`, `create-virtual-server-version-tool`, `show-virtual-server-version-tool` and `publish-virtual-server-version-tool`, so `CortexServer` serves 42 tools. Every slug-taking route and tool takes the owner pair with the same rules as owned virtual agents (422, 403, then 404), and the list takes `all_owners`. Publishing accepts any version of the server, so an older one can be published again. `VirtualServerResource` answers the three lists and `missing: {tools, virtual_agents, concrete_agents}`, which names the entries that no longer resolve.
- **Serving, under the new `cortex.mcp.virtual` config section.** With `cortex.mcp.virtual.enabled` strictly `true` (`CORTEX_MCP_VIRTUAL_ENABLED`) and a non-empty `cortex.mcp.virtual.middleware`, Cortex registers one Streamable HTTP route, `mcp/virtual/{server}`, where `{server}` is the server's ULID. `cortex.mcp.virtual.route` changes the prefix. While either condition fails, the route is not registered and a warning says why. Every `initialize`, `tools/list` and `tools/call` checks the new `connect` ability (`connectOwned` for an owned server). An unknown id, a malformed id, a refused caller and a server whose owner is gone all answer the same 404. Registered tools run as the connecting caller with their own authorization. Each exposed agent takes one required `prompt`, at most `AgentAsMcpTool::MAX_PROMPT_LENGTH` characters, and runs with its own timeout. `tools/list` leaves out the agents the caller may not `run` (`runOwned`), and a call re-checks `run`. A server with no published version answers `VirtualServerNotPublishedException`'s message, "This server has no published version.". The instructions are cached through the publication cache under the server id and forgotten on publish, update and delete. When a tool and an agent share a name, the tool is served. Stale entries are skipped. Both cases log a warning through the MCP warning limiter.
- **Abilities.** `cortex.virtual-servers.view`, `cortex.virtual-servers.create`, `cortex.virtual-servers.update`, `cortex.virtual-servers.delete` and `cortex.virtual-servers.connect`, granted to the default `admin` role. The bundled `VirtualServerPolicy` asks them globally for unowned servers. For owned servers it applies the hybrid rule through `viewAnyOwned`, `createOwned`, `viewOwned`, `updateOwned`, `deleteOwned` and `connectOwned`. `VirtualServerVersionPolicy` defers to the server.
- **Auditing.** Server create, update and delete, version create and publish write Keen entries with `owner_type` and `owner_id` in context. Keen labels a server `{slug}` or `{slug} ({owner_type}:{owner_id})`, and a version `{server label} v{n}`. Agent runs through a virtual server are the usual `virtual_agent.ran` and `concrete_agent.ran` entries, plus `virtual_server_id`. One server's history follows its `view` rule.
- **Orphans.** `cortex:virtual-agents:orphans --servers` lists, deletes or reassigns owned servers whose owner is gone, through the new `ReassignVirtualServersAction`. `--agents --servers` handles both as separate sections. Without either option the command handles agents only, as before.
- Atrium: virtual server screens (index with an owner column and filter, create, show and edit with the `missing` markers, versions with publish, history). `dist/atrium/` is rebuilt.

### Changed

- `CortexServer::TOOLS` goes from 33 to 42.
- `cortex.policies` and `cortex.tables` fall back to the bundled entry per key, so a published config that leaves out the new `VirtualServerModel`, `VirtualServerVersionModel` and `virtual_server*` keys keeps working.
- `openapi.json` and `@refactor-circus/cortex-client` are at version `3.2.0`.

### Upgrade notes

1. **Run the migration.** Publish it (or copy `2026_12_11_000002_create_cortex_virtual_server_tables.php` alone if you published Cortex's migrations before) and run `php artisan migrate`.
2. **Host policies deny the new abilities.** A policy of your own in `cortex.policies` for `VirtualServerModel` needs the abilities and their `*Owned` counterparts. Without a role store, the five `cortex.virtual-servers.*` abilities are refused until your Gate grants them.
3. **Serving stays off** until you set `cortex.mcp.virtual.enabled` and an authenticating `cortex.mcp.virtual.middleware`. Read the README's "Virtual MCP servers" before turning it on: exposed agents spend model tokens with no rate limit, cost cap or concurrency limit.

## [v3.1.0](https://github.com/Refactor-Circus/Cortex/compare/v3.0.2...v3.1.0) - 2026-12-11

A virtual agent can now belong to an owner, any model of the host (a workspace, an organization, a user). Each owner's agents are kept apart from every other owner's and from the unowned ones in listing, lookup, slug uniqueness and authorization. Calls that name no owner behave as in v3.0.2. Read the upgrade notes below before deploying: the release adds a migration and changes the publication cache keys, so old and new code must not run side by side once owned agents exist. The same notes are in [UPGRADE.md](UPGRADE.md), "Upgrading to 3.1 from 3.0".

### Added

- **Owned virtual agents.** A new migration adds `owner_type` and `owner_id` to the virtual agents table, with an `owner_key` (`''` unowned, `{owner_type}:{owner_id}` owned) that replaces the unique index on `slug` with one on (`owner_key`, `slug`), so two owners may each have a `reviewer`. `owner_type` is the owner's morph alias, or its model class name when it has none. `POST /cortex/virtual-agents` and `create-virtual-agent-tool` take an optional `owner_type` and `owner_id`. Every route and MCP tool that takes a slug (show, update, delete, run, versions list, create, show and publish) takes the pair as a lookup key: in the query for `GET` and `DELETE`, in the body or the query for `POST` and `PATCH`. Without it the slug resolves among unowned agents. An owner's agent cannot change owner. `VirtualAgentResource` gives `owner_type` and `owner_id` (null when unowned), and search and runnable-agent items give them for owned agents. `VirtualAgentModel` has an `owner()` morph relation and a `scopeOwnedBy(?Model $owner)` scope, and recomputes `owner_key` whenever it saves the pair.
- **Owner input, the same everywhere.** A half-named pair, an `owner_type` that is neither a morph alias nor an Eloquent model class name, an `owner_type` containing `:`, or one over 64 characters (an `owner_id` over 128) answers 422. An owner the caller may not reach answers 403 (MCP `Unauthorized.`), and so does an owner that does not exist, with the same body, so owner ids cannot be probed. 404 is only for an owner the caller may reach that has no agent with that slug.
- **Listing across owners.** `GET /cortex/virtual-agents`, `GET /cortex/search`, `GET /cortex/runnable-agents` and their MCP tools take the owner pair (that owner's agents only) or a boolean `all_owners` (every owner's agents and the unowned ones), for callers holding the global `cortex.virtual-agents.view` ability. `all_owners=true` with `owner_type` alone filters by owner type; with `owner_id` it answers 422. `GET /cortex/settings-summary` and `show-settings-summary-tool` answer a required `can_list_all_owners`, true exactly when the caller may use `all_owners`.
- **Owned sub-agents.** An owned agent's sub-agents may be the same owner's agents, unowned agents and concrete agents; they resolve within the owner first, then among unowned agents. Naming another owner's agent, an unowned agent naming an owned one, and an owner's agent that would shadow an unowned sub-agent its owner's agents already use each answer 422.
- **Owner-aware auditing.** `virtual_agent.ran` entries and the virtual agent's model-change entries carry `owner_type` and `owner_id` as top-level context keys, and Keen labels an owned agent `{slug} ({owner_type}:{owner_id})`, for example `reviewer (workspace:12)`. One owned agent's history needs `view` on that agent; the whole history keeps `cortex.audit.view`, which is also what the history of a virtual agent that is gone, or whose owner is gone, now needs.
- **The facade takes `owner:`.** `Cortex::virtualAgent($slug, owner: $workspace)` and `Cortex::runVirtualAgent($slug, $input, owner: $workspace)` resolve within the owner; without it, among unowned agents. Positional calls are unchanged.
- **`cortex:virtual-agents:orphans`.** Lists owned agents whose owner row is gone, and agents whose `owner_type` no longer resolves to a model (unmapped) apart. `--delete` deletes the orphans through the delete action; `--reassign-type=` with `--reassign-id=` moves them to an existing owner through the new `ReassignVirtualAgentsAction` (events `VirtualAgentsReassigningActionEvent` / `VirtualAgentsReassignedActionEvent`), refusing a slug clash, a broken sub-agent reference or a shadowed slug without changing anything. Unmapped agents are acted on only with `--include-unmapped`. Both ask for confirmation unless `--force`. Owner deletion never cascades to agents.
- The shared owner layer, which owned MCP servers will reuse: `Support\Owners`, the `ResolvesOwner` concern on both request bases (`ownerRules()`, `owner()`) and the `AllowsForOwner` policy helper on Cortex's policy base.
- Atrium: the virtual-agent index has an owner column and an owner filter ("Unowned", "Any owner" for callers with `can_list_all_owners`, or a specific owner), the detail page shows the owner and sends its pair on every call, and global search and the run picker list owned agents with their owner. Creating from Atrium stays unowned.

### Changed

- **The Atrium SDK is pinned to v3.1.1** (`@refactor-circus/atrium`, by its full commit hash), and `dist/atrium/` is rebuilt (`shared_api` `2.0`). The Composer constraints on Keystone, Keen and Atrium are unchanged.
- **Redirect domains use the shared owner layer.** A half-named owner (`owner_type` without `owner_id`, or the reverse) now answers 422 instead of 404, and an owner that does not exist 403, like one the caller may not reach. Their `owner_type` and `owner_id` maximums drop from 255 to 64 and 128 characters (D-023); stored rows are not changed, but a request naming a longer owner answers 422. Valid input behaves as before.
- **Owned agents are checked through new owner-aware policy abilities** (D-014, D-020): `viewAnyOwned` and `createOwned`, which take the owner (`$user, Model $owner`), to list and create within an owner, and `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned` on an owned agent. The bundled `VirtualAgentPolicy` implements them with the hybrid rule (the `cortex.virtual-agents.*` ability in the owner's scope, or `view` / `update` on the owner; a global grant counts for every owner). Unowned agents keep their v3.0.2 abilities, and `viewAny` and `create` keep their signatures. The host policies you register in `cortex.policies` must implement the `*Owned` abilities to allow owned agents: the Gate refuses an ability a policy lacks, so an owner-unaware host policy refuses every owned agent and still decides unowned ones. The version policy asks `viewOwned`, `updateOwned` and `publishOwned` for an owned agent's versions.
- **The `{agent}` route parameter is now a string**, resolved by the request within the owner, instead of a `VirtualAgentModel` bound by slug (`{agent:slug}`). Route names and URIs are unchanged, and `route('cortex.virtual-agents.show', $agent)` still produces the slug. Middleware that reads `$request->route('agent')` as a model must resolve it itself.
- Every list of virtual agents orders by `slug`, then `owner_key` (the plain list ordered by name before); search and runnable agents by name, then `slug`, then `owner_key`.
- Publication cache keys of virtual agents include the owner (`{cortex.published}.virtual-agent.{hash of owner_key}.{id}`), built in one place, `PublicationCache::virtualAgentKey()`.
- `openapi.json` and `@refactor-circus/cortex-client` are at version `3.1.0`.

### Upgrade notes

1. **Run the migration, then deploy.** Publish it (`php artisan vendor:publish --tag="cortex-migrations"`, or copy `2026_12_11_000001_add_owner_to_cortex_virtual_agents.php` alone if you published Cortex's migrations before) and run `php artisan migrate` before the new code serves requests. Existing agents get `owner_key` `''` and stay unowned. The migration drops the old unique index on `slug` by its columns, whatever its name, and is safe to run again, also with renamed `cortex.tables`.
2. **Expect a cold publication cache once.** Virtual agent keys now include the owner, so each agent's published prompt is read from the database on its first run after the deploy.
3. **Old code must not run once owned agents exist.** Code before 3.1.0 resolves slugs without the owner and reads other cache keys, so it can run or change the wrong agent. Restart all old processes (queue workers, Octane, Horizon) with the deploy, and create no owned agent until none is left: no rolling deploy across this release.
4. **MySQL index requirement.** The (`owner_key`, `slug`) unique index is up to 2,040 bytes in utf8mb4, over the 767-byte limit of InnoDB's old `COMPACT` and `REDUNDANT` row formats. The table needs the `DYNAMIC` (MySQL's default since 5.7.9) or `COMPRESSED` row format, whose limit is 3,072 bytes.
5. **Rolling back loses every owner.** `down()` restores the unique index on `slug` and drops the owner columns, so every owned agent becomes unowned. It refuses with a `DuplicateVirtualAgentSlugException` ("duplicate slug") while two agents share a slug; rename or delete one of them first.
6. **Host policies.** A policy of your own for `VirtualAgentModel` in `cortex.policies` refuses every owned agent until it implements `viewAnyOwned`, `createOwned`, `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned`. One that extends the bundled policy inherits them.
7. **Owner deletion.** Deleting an owner leaves its agents in place. Run `php artisan cortex:virtual-agents:orphans` when an owner is deleted, and never reuse a deleted owner's id: a new owner with that id inherits its agents (see [docs/policies.md](docs/policies.md)).

## [v3.0.2](https://github.com/Refactor-Circus/Cortex/compare/v3.0.1...v3.0.2) - 2026-12-10

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.1](https://github.com/Refactor-Circus/Cortex/compare/v3.0.0...v3.0.1) - 2026-12-10

### Changed

- Require Laravel `^13.46` (`laravel/framework`), up from `^13.35`.

### Fixed

- Composer could not install any Laravel 13 release: Packagist lists two advisories, `PKSA-4hy6-m98j-dz9f` and `PKSA-8qx3-n5y5-vvnd`, with version ranges that match every later release. `composer.json` now ignores those two IDs; the issues they describe were fixed in Laravel 13.27.0 and 12.1.1.

## [v3.0.0](https://github.com/Refactor-Circus/Cortex/compare/v2.1.0...v3.0.0) - 2026-12-09

Released as v3.0.0, a major release on Keystone 3.0 and Keen 3.0. Cortex now offers every suite package's MCP server and tools to its agents on its own, through Keystone's generic hooks, so no package calls Cortex any more. It requires Keen, records its agent runs and agent tool calls there beside its changes, and lets Keen serve its history. Follow [UPGRADE.md](UPGRADE.md), "Upgrading to 3.0 from 2.x".

### Breaking

- **Run Keen's migrations before the first agent run.** Cortex writes audit entries by default now. A write Keen cannot make (missing tables, database down) is reported through `report()` and the run or tool call completes without its entry.
- **Requires `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0`.** Keen moved from `require-dev` to `require`; it is always installed, and nothing in Cortex checks for it any more. The branch alias is `3.0.x-dev`.
- **Suite packages are offered to agents by default.** Cortex registers the MCP server and tools of every package in Keystone's `PackageRegistry`, including packages that never called `registerCortex()`. A package's own `{key}.cortex.enabled` set to false (`{KEY}_CORTEX_ENABLED=false`) keeps it out; `{key}.cortex.server`, `.tags` and `.tools` keep their meaning. Names you registered through `cortex.mcp.servers`, `cortex.tools` or `register()` keep their registration; a package's clashing one is skipped and logged.
- **Package tools reach agents as `{key}__{tool}`** (D-014): billing's `list-invoices-tool` is registered in `ToolRegistry` as `billing__list-invoices-tool`, so two packages offering a tool of the same name are both registered and neither is skipped. Rename the package tools stored in virtual agents', concrete agents' and concrete servers' tool lists. Tools registered directly (`cortex.tools`, `register()`) and Cortex's own keep their names; the packages' own MCP servers keep the bare names, and so do `{key}.cortex.tools`, published description overrides and `Cortex::packages()`. A `{key}__{tool}` over 64 characters or with characters other than letters, digits, `_` and `-` throws an `InvalidPackageToolNameException` (a `CortexException` naming the package, the tool and the rule) when Cortex pulls the tool (D-015); nothing is renamed or skipped for you.
- **`Mcp\Tools\ListCortexHistoryTool` is removed** and `CortexServer` serves 33 tools. Keen's history tool for `cortex`, which Keen adds to `CortexServer`, replaces it.
- **History is served by Keen.** `GET /cortex/history` keeps its path, name (`cortex.history.index`) and Cortex's middleware, and Cortex's history rule is unchanged (now registered with `Keen::authorizeHistory('cortex', ...)`). Its 404 while no audit log is available now reads Keen's message.
- **New audit entries.** Every agent call to a tool registered with Cortex writes an `agent_tool_call.recorded` entry, and every run a `virtual_agent.ran` or `concrete_agent.ran` entry. Drop the tool-call entries with `keen.ignore`, or every Cortex entry with `cortex.audit.enabled`.
- While an agent calls a tool registered with Cortex, suite packages record the call's surface as `cortex` instead of `mcp`.

### Added

- **`Cortex::packages()`** returns the `PackageIntegrations` singleton of the new `Integration` domain: `for(Package|string)` (an unknown key throws a `CortexException`), `all()` (the active packages, in registration order) and `skipped()` (the server and tool registrations a taken name kept out). Each `PackageIntegration` answers `active()`, `serverName()`, `tags()`, `tools()`, `instructions()` and `description($tool)`.
- **Tools hooked onto a package's server** through Keystone's `McpHooks::tools()` (Keen's history tool, for one) are offered to agents like the server's own, even when the hook is added late.
- **`ToolRegistry::register()` accepts a tool instance** (`Laravel\Mcp\Server\Tool` or `Laravel\Ai\Contracts\Tool`) as well as a class string; `get()` returns an AI tool as given and wraps an MCP tool for agent use.
- **Tool-call auditing.** `agent_tool_call.recorded` entries with surface `cortex` and the tool, its package, the run's and call's ids, the agent, `failed`, `error`, `duration_ms` and the sorted `argument_keys`, never argument values. `RecordAgentToolCallAction` (Data `RecordAgentToolCallData`, events `AgentToolCallRecordingActionEvent` / `AgentToolCallRecordedActionEvent`) and the `AgentToolCalls` listener, which enters the `cortex` surface for the call.
- **Run auditing.** `VirtualAgentRanActionEvent` and `ConcreteAgentRanActionEvent` implement Keen's `Auditable`: `virtual_agent.ran` and `concrete_agent.ran` entries carry the run's `invocation_id`, provider and model (virtual) or agent (concrete), and flat `prompt_tokens`, `completion_tokens`, plus `cache_read_tokens` and `reasoning_tokens` when reported. Never the input or the response text.
- **Model labels in audit entries** through Keen's `AuditHooks::label()`: tool descriptions by tool, MCP instructions by server, concrete agent overrides by agent, redirect domains by domain, and versions as `"{parent label} v{version}"`.
- Published instruction and description overrides reach every pulled package's server and tools through Keystone's `McpHooks`.
- `UPGRADE.md`, with the steps for applications and for suite packages.

### Changed

- `openapi.json` is at version `3.0.0`; `/history` is documented from Keen's controller.

## [v2.1.0](https://github.com/Refactor-Circus/Cortex/compare/v2.0.0...v2.1.0) - 2026-12-09

Cortex moves to Atrium 2.1, whose front end is now Nuxt 4 with shared API `2.0` and whose JSON API signs its users in with Laravel Passport. Cortex's Atrium module is rebuilt against the 2.1 SDK, and Cortex's own JSON API and MCP web transport now authenticate with Passport's `auth:api` guard by default, so Atrium 2.1's page reaches them with the same cookie it uses for its own API.

### Breaking

- **The Atrium module needs Atrium 2.1.** `dist/atrium/` is built against the Atrium 2.1 SDK (`dist/atrium/build.json` says `shared_api` `2.0`). Atrium 2.0 refuses it as built for another shared API; keep Cortex 2.0 until you upgrade Atrium.
- **The JSON API routes need Passport.** `cortex.routes.middleware` defaults to `['api', 'auth:api']` (was `['api']`), and the audit history route at `{prefix}/history` shares it. A request without a Passport token or Passport's `laravel_token` cookie now gets 401 before any policy is asked, so a guest no longer reaches the bundled allow-all policies over HTTP.
- **The MCP web transport needs Passport and is on by default.** `cortex.mcp.web.middleware` defaults to `['api', 'auth:api']` (was `[]`), and `cortex.mcp.web.enabled` now defaults to `true` (`CORTEX_MCP_WEB_ENABLED`; was `false`), so `/mcp/cortex` is served unless you turn it off. The local transport (`php artisan mcp:start cortex`) is on only while `APP_ENV` is `local` (`CORTEX_MCP_LOCAL_ENABLED`; was always off). A published config that leaves `mcp.web.enabled` out now gets the transport.
- **The config follows the suite's shared pattern.** `config/cortex.php` puts its shared sections last, in the suite's order: `routes`, `mcp`, `authorization`, `policies`, `audit`, and every switch reads an env var: `CORTEX_ROUTES_ENABLED`, `CORTEX_MCP_WEB_ENABLED`, `CORTEX_MCP_LOCAL_ENABLED`, `CORTEX_AUTHORIZATION_ENABLED`, `CORTEX_AUDIT_ENABLED`. No key is renamed. The JSON API stays on by default (`routes.enabled` `true`); Keystone now defaults it on when a published config leaves it out, so Cortex's own fallback is gone.
- **New `cortex.authorization.enabled` switch, on by default.** It means the same as in every suite package: on, the JSON API, MCP tools and history check the policies and `cortex.*` abilities as before; off, every signed-in caller passes every Cortex check (the bundled policies' `before()`, the request bases and the history rule), while the route and MCP middleware still authenticate and guests are still refused. A plain `'authorization' => false` from an older published config is read as off.
- **Requires `laravel/passport` `^13.12`.**
- **The bundled policies check named permissions and refuse guests.** Cortex declares 21 abilities in Keystone's ability registry (`RefactorCircus\Cortex\Support\Authorization\CortexAbilities`, listed in the README's "Permissions" table): `cortex.virtual-agents.{view,create,update,delete,run}`, `cortex.concrete-agents.{view,update,delete,run}`, `cortex.tools.{view,update,delete}`, `cortex.servers.{view,update,delete,manage-tools}`, `cortex.redirect-domains.{view,create,delete}`, `cortex.settings.view` and `cortex.audit.view`. Every bundled policy method that returned `true` now asks the matching ability through Keystone's `Permissions` (the role store, or else your Gate), so a signed-in user without it gets 403 and an MCP call `Unauthorized.`. Version policies still defer to their parent.
- **`updateTools` asks `cortex.servers.manage-tools`**, which no default role is given, instead of allowing everyone. The guest boot warning now fires only for a policy of your own that lets guests in.
- **Redirect domains:** one without an owner needs `cortex.redirect-domains.view`, `.create` or `.delete` globally (it was open to everyone); one with an owner is allowed to whoever holds the ability in the owner's scope or may `update` the owner, and listing an owner's domains now needs one of the two as well.
- **The tools, servers, providers and settings reads are gated.** `GET /cortex/tools` and `list-tools-tool` check `viewAny` on tool descriptions, `GET /cortex/servers` and `list-servers-tool` `viewAny` on server instructions, `GET /cortex/providers` `viewAny` on virtual agents, and `GET /cortex/settings-summary` and `show-settings-summary-tool` the `cortex.settings.view` ability. `openapi.json` documents their 403.
- **The audit history is gated.** One record's history needs `view` on it; the whole history needs `cortex.audit.view` (it was open while no `viewAuditLog` gate was defined).

### Upgrade notes

1. `composer require refactor-circus/cortex:^2.1` (it brings `laravel/passport`), then `php artisan passport:install` if the application does not run Passport yet.
2. In `config/auth.php`, put the `api` guard on the `passport` driver: `'api' => ['driver' => 'passport', 'provider' => 'users']`.
3. Add `Laravel\Passport\HasApiTokens` (and the `Laravel\Passport\Contracts\OAuthenticatable` interface) to your user model.
4. Upgrade Atrium to 2.1: its page runs `CreateFreshApiToken`, so the module's calls to Cortex carry Passport's cookie.
5. To keep another guard, set `cortex.routes.middleware` (and `cortex.mcp.web.middleware`) in your published `config/cortex.php`, e.g. `['api', 'auth:sanctum']`. A published config that still says `['api']` lets guests reach the routes, but the bundled policies now refuse them.
6. Grant the new permissions. With Guardian, run `php artisan guardian:sync-permissions`, then grant the `cortex.*` abilities to your existing roles; built-in roles created from now on get the defaults (`admin`: everything but `cortex.servers.manage-tools` and `cortex.redirect-domains.create`/`.delete`; `member`: `cortex.virtual-agents.view` and `cortex.concrete-agents.view`). Grant `cortex.servers.manage-tools` and the redirect-domain abilities only to users you trust with them. Without a role store, define them on your Gate, e.g. `Gate::before(fn (User $user, string $ability) => str_starts_with($ability, 'cortex.') && $user->is_staff ? true : null)`; anything you never define is refused.
7. A policy of your own in `cortex.policies` that extends a bundled one and calls `parent::` now gets the ability check; one that does not extend it is unchanged.
8. Republish the config (`php artisan vendor:publish --tag="cortex-config" --force`) or add the new sections to your published `config/cortex.php` by hand: `authorization.enabled`, the env-driven switches, and `mcp.local.enabled` reading `APP_ENV`. Set `CORTEX_MCP_WEB_ENABLED=false` if you do not want `/mcp/cortex` served, and keep an authentication middleware on the routes and the web transport.

### Changed

- The workbench grants its signed-in user every `cortex.*` ability on the Gate.
- `openapi.json` and `@refactor-circus/cortex-client` are at version `2.1.0`; every operation documents the 401 `auth:api` answers.
- Requires `refactor-circus/keystone` `^2.1` (and `refactor-circus/keen` `^2.1` in development); the branch alias is `2.1.x-dev`.

## [v2.0.0](https://github.com/Refactor-Circus/Cortex/compare/v0.1.0...v2.0.0) - 2026-11-28

Cortex's PHP is now a JSON API and an MCP server only. Its Blade-rendered Atrium screens leave the PHP: the package ships them as an Atrium v2 front-end module instead (`atrium/`, built to `dist/atrium/`), built on the JSON API through the committed `openapi.json` and the generated TypeScript client in `client/`.

### Upgrade notes

- **The Atrium UI is removed.** Cortex no longer registers an Atrium plugin, screens, navigation, search source or settings panel, and its `atrium.cortex.*` routes (the pages and the forms they posted to, `atrium.cortex.redirect-domains.store` and `atrium.cortex.redirect-domains.destroy` included) are gone. To keep a UI for Cortex, install Atrium v2 and switch its Cortex integration on under `atrium.integrations.cortex.*` (see Atrium's README); it calls the JSON API, so keep `cortex.routes.enabled` on and give Atrium's user a way through `cortex.routes.middleware`. Without Atrium v2, Cortex has no UI, and the JSON API and MCP server work as before.
- **Removed config keys `cortex.ui.*` and `cortex.atrium.*`.** `cortex.ui.enabled`, `cortex.atrium.features` and `cortex.atrium.redirect_domains.screens` are no longer read. A published `config/cortex.php` that still has the `ui` and `atrium` sections keeps working, since they are ignored; delete them with the `use RefactorCircus\Cortex\Atrium\Features\CortexSupportFeature;` line at its top, which names a class that no longer exists.
- **`CortexSupportFeature` is removed**, with the rest of `RefactorCircus\Cortex\Atrium\` (`CortexPlugin`, `ScreenAccess`, `RunnableAgents`, `Badges`, `Screens`, `ScreenRegistrations` and the `*UiController`s). Its stored Pennant values (`RefactorCircus\Cortex\Features\CortexSupportFeature`) are no longer read; purge them with `php artisan pennant:purge` if Pennant stays installed. refactor-circus/pennantplus is no longer suggested.
- **The `cortex::ui.*` views and the `cortex-views` publish tag are removed**, with the `@cortexCan` Blade conditional. Delete `resources/views/vendor/cortex` if you published the views; nothing renders them any more.
- **Owned redirect domains on other screens.** The redirect-domain tab and section that Cortex put on Roster's organization and user screens now come from Cortex's Atrium module, declared in its integration manifest (placed by `atrium.integrations.cortex.redirect_domains.screens`, replacing `cortex.atrium.redirect_domains.screens`); it lists an owner's domains with `GET /cortex/redirect-domains?owner_type=&owner_id=` and adds and removes them through `POST /cortex/redirect-domains` and `DELETE /cortex/redirect-domains/{id}`, under the same `RedirectDomainPolicy`.
- **Translations.** `lang/en/cortex.php` keeps only the redirect-domain validation message (`cortex::cortex.redirect_domain_invalid`); the UI labels went with the screens. A published `cortex-lang` copy keeps working; its extra keys are unused.
- **Composer.** refactor-circus/atrium is no longer in `suggest` or `conflict`; refactor-circus/keystone is the only suite package Cortex requires. There is no `composer test:without-atrium` any more.

### Added

- **Ships its Atrium module.** Cortex's Atrium v2 screens (virtual and concrete agents, runs, tools, MCP servers, owners' redirect domains, settings panel, search and live counts) are a front-end module in the package: JavaScript and CSS built from `atrium/` to `dist/atrium/` and declared in `composer.json` under `extra.atrium`, which Atrium's page loads. Its pages compose Nuxt UI (tables, forms, selects, checkboxes, empty states) like Atrium's own components, with no raw HTML controls, and a guard test keeps it so. It declares its Atrium integration (feature, navigation, settings panel, search source, screens and the redirect-domains hook) in a static JSON manifest, `dist/atrium/integration.json` (`extra.atrium.integration`), built from `atrium/src/integration.json`. No PHP of Atrium's and no Composer dependency on it; hosts run no Node.
- **Agent search.** `GET /cortex/search?q=` (route `cortex.search.index`) and the `search-agents-tool` MCP tool answer up to 5 virtual agents whose name or slug contains `q`, then up to 5 registered concrete agents whose name contains it, each as `{type, key, name}` (`type` is `virtual_agent` or `concrete_agent`). The caller needs `viewAny` on either agent model; each half is searched only under its own `viewAny`, and each result is kept only when the caller may `view` it.
- **Runnable agents.** `GET /cortex/runnable-agents` (route `cortex.runnable-agents.index`) and the `list-runnable-agents-tool` MCP tool list every virtual agent, then every registered concrete agent, that the caller may `run`, in the same `{type, key, name}` shape and unpaginated. The caller needs `viewAny` on either agent model.
- **Settings summary.** `GET /cortex/settings-summary` (route `cortex.settings-summary.show`) and the `show-settings-summary-tool` MCP tool answer the curated providers (`cortex.providers`) with their models, the numbers of registered tools, concrete agents and MCP servers, and whether the publication cache is on. Like `GET /cortex/providers`, it asks no policy.
- Actions `SearchAgentsAction` (Data `SearchAgentsData`), `ListRunnableAgentsAction` and `ShowSettingsSummaryAction` in the `VirtualAgent` domain, with their event pairs `AgentsSearching/AgentsSearchedActionEvent`, `RunnableAgentsListing/RunnableAgentsListedActionEvent` and `SettingsSummaryShowing/SettingsSummaryShownActionEvent`. `CortexServer` now serves 34 tools.
- **`openapi.json`.** The package root carries an OpenAPI document of every `cortex.*` route, exported from the workbench with Scramble (`composer openapi:export`). `dedoc/scramble` is a dev dependency only; hosts do not install it.
- **TypeScript client.** `client/` is the `@refactor-circus/cortex-client` package (TypeScript source, not published to npm): `createCortexClient({ baseUrl, headers, fetch, credentials })` returns a typed openapi-fetch client generated from `openapi.json`. `composer client:generate` re-exports `openapi.json`, regenerates `client/src/schema.d.ts` and type-checks the client; a test fails when either file is stale.

## [v0.1.0](https://github.com/Refactor-Circus/Cortex/commits/v0.1.0) - 2026-10-30

### Upgrade notes (security-relevant)

- **New routes and MCP tools that change an MCP server's tool list are live as soon as you upgrade.** `PUT /cortex/servers/{server}/tools`, `DELETE /cortex/servers/{server}/tools`, the `update-server-tools-tool` and `clear-server-tools-tool` MCP tools and the dashboard's tool editor check the new `updateTools` ability, and the bundled `McpInstructionPolicy` allows it **for guests too**, like every other bundled ability. The routes share the existing server routes' group and middleware, with no switch of their own. Whoever passes `updateTools` can put any registered Cortex tool (`Laravel\Ai` tools included) on a registered server, in front of every MCP client of that server; no per-tool ability is checked. Before deploying, point `McpInstructionModel` in `cortex.policies` at a policy whose `updateTools` denies by default (snippet in the README, "Who may change a server's tools") or make sure your route middleware keeps guests out. Outside the `local` environment Cortex logs a warning at boot, once per worker process, naming the servers whose tools guests may change.
- A host policy for `McpInstructionModel` that has no `updateTools` method denies it (the Gate's default): the tool routes answer 403 to a signed-in user and 401 to a guest, the MCP tools refuse and the dashboard shows the tools read-only. Add the method to use the feature.
- **Run the new migration.** Tool overrides live in a new nullable `tools` column on `cortex_mcp_instructions` (`2026_10_23_000002_add_tools_to_cortex_mcp_instructions`). Publish the migrations with `php artisan vendor:publish --tag="cortex-migrations"` and run `php artisan migrate`. If you already published Cortex's migrations, copy just that file from `vendor/refactor-circus/cortex/database/migrations` instead of publishing the tag again, which re-stamps every migration and makes `migrate` fail on existing tables; the migration skips a column that already exists. Until it runs, servers serve their code tools and Cortex logs a rate-limited warning naming the migration. The column check is remembered per process, so restart Octane and queue workers after migrating. Rolling the migration back drops the column and every stored tool override.
- **Run `composer dump-autoload -o`** after updating (and regenerate any pre-built or classmap-authoritative `vendor/`): the deprecated aliases of the renamed classes load through a new `autoload.files` entry, and without it the old class names are not found.
- **Drain your queues and re-register listeners** before upgrading: events, actions, Data objects, requests and exceptions of the old `Domains\McpServer` namespace moved without aliases (see Breaking).

### Upgrade notes (Atrium screens and owned redirect domains)

- **Grouped merge.** This change ships together with refactor-circus/atrium (the screen-extensions registry, which also removes Atrium's audit-trail components), refactor-circus/keen and refactor-circus/roster. Merge and upgrade all four at once: with only some of them upgraded, Roster's MCP tab disappears.
- **Atrium is suggested, not required.** `refactor-circus/atrium` moved from `require` to `require-dev`, and is listed under `suggest`. Apps that use the Cortex dashboard or its redirect-domain screens must run `composer require refactor-circus/atrium` themselves. Without Atrium the dashboard and those screens are absent, with no error and no log entry, and the JSON API and MCP keep working. A new Composer `conflict` refuses Atrium versions older than the screen registry (`<0.1.0`), so a mismatched install fails at `composer update`.
- **New config key `cortex.atrium.redirect_domains.screens`.** It puts the redirect-domain tab (`cortex.mcp`) or section (`cortex.redirect-domains`) on other packages' screens. It defaults to `['roster.organization' => 'tab', 'roster.user' => 'aside']`. A config published before this release has no `redirect_domains` key under `atrium` and gets that default; set it to `[]` to show the domains on no screen. A malformed entry throws `InvalidArgumentException` at boot in `local` and `testing`, and is reported and skipped in every other environment.
- **Owner fields on the dashboard's redirect-domain routes.** `atrium.cortex.redirect-domains.store` and `atrium.cortex.redirect-domains.destroy` accept optional `owner_type` (a morph alias or model class that `RedirectDomains::owner()` resolves) and `owner_id`. Send both or neither; one alone is a validation error. With an owner, the routes redirect to the previous page when it is on the same scheme, host and port, and to the redirect-domains screen otherwise. Without an owner nothing changes.
- **Owned redirect domains ask the owner (behaviour change).** For a domain with an owner, the bundled `RedirectDomainPolicy` now allows `create` and `delete` only to a signed-in user who may `update` the owner (`$user->can('update', $owner)`). This applies on the dashboard, over the JSON API and over MCP:
  - Guests and users without `update` on the owner are refused: 401 for a guest and 403 for a signed-in user over the JSON API, and refused over MCP. Nothing is written or removed.
  - A domain whose owner row no longer exists cannot be deleted through the bundled policy.
  - An owner model with no policy and no `update` ability denies it. Apps that used owned domains without an owner policy must add one, or point `RedirectDomainModel` at their own class in `cortex.policies`; an app that already does is unaffected.
  - Domains without an owner are unchanged, and `viewAny` still allows everyone.
  
- **History UI removed.** Cortex's pages no longer render Atrium's audit-trail component, and the **Audit log** link in Cortex's sidebar group is gone. History is now provided by refactor-circus/keen, which adds it to Cortex's declared Atrium screens (`cortex.*` keys). `GET /cortex/history` and `list-cortex-history-tool` are unchanged.
- **Roster's MCP tab is now Cortex's.** The tab on Roster's organization page changes from `?tab=mcp` to `?tab=cortex.mcp`. Old `?tab=mcp` links open the page's default tab. Roster's own redirect-domain route names are gone; the forms post to Cortex's `atrium.cortex.redirect-domains.*` routes.

### Breaking

- **The `McpServer` domain is now `ConcreteServer`.** Every class moved from `RefactorCircus\Cortex\Domains\McpServer\...` to `RefactorCircus\Cortex\Domains\ConcreteServer\...` with its name unchanged, and `McpServerServiceProvider` is now `ConcreteServerServiceProvider`. Table names, route URIs and names, MCP tool names, config keys and registered server names are unchanged. Polymorphic columns and audit entries keep storing the old model class names, which a morph map resolves to the new models; a host that calls `Relation::enforceMorphMap()` or `Relation::morphMap([...], false)` must keep the two `Domains\McpServer\Models\...` keys, and must not map the two models under another alias. Cortex logs a warning after boot when either key is lost or re-mapped.
  
- **Events, actions, Data objects, requests and exceptions moved without aliases.** Only the classes listed under Deprecated keep their old names. A listener registered by an old event class name (`Event::listen`, a subscriber, a `$listen` map) stops hearing the event without an error, a `catch` of an old exception stops matching, a type-hint or binding of an old action breaks, and queued jobs or listeners serialized with an old class name fail to unserialize. Re-register listeners by the new class names and drain queues before upgrading. Asking for one of these old names logs a warning naming its new class, then fails as class not found.
  
- **`DELETE /cortex/servers/{server}/instructions` and `delete-server-instructions-tool` keep a tool override.** They delete the instruction versions and the published pointer, and remove the override row only when it holds no tool override. When there is none the answer is as before: 204 and a text answer over MCP. When the server has a tool override the row stays and the tools are still served, and the route now answers **200 with the server's instructions resource** (`tools_overridden: true`), the MCP tool that resource as structured content. Clear the tools with the new `DELETE /cortex/servers/{server}/tools`. The versions are deleted one model at a time, so each fires its own `McpInstructionVersionDeleting/DeletedEvent` (at least once: they fire inside the transaction, so a rolled-back delete has already fired them) and a long history means as many deletes in one transaction. With refactor-circus/keen installed the delete writes one `mcp_instruction.deleted` audit entry; the per-version deletes show only as model events.
  
- Moved to the Refactor Circus organisation: the package is now `refactor-circus/cortex` with the PHP namespace `RefactorCircus\Cortex` (it was `jayi/cortex` and `JayI\Cortex`). Update `composer.json` requirements and `use` statements. Old class names are not kept as aliases, so stored values written under them - polymorphic `*_type` columns, audit subjects, Pennant feature names - need updating to the new names.
  
- **Actions take their input as Data objects instead of arrays.** Every Action that took an input array, a toolset list, a run input, a tag or a page now takes a typed, immutable `{Action}Data` from its domain's `Data` namespace, built on refactor-circus/keystone's `Data`: `CreateVirtualAgentData`, `UpdateVirtualAgentData`, `CreateVirtualAgentVersionData`, `ListVirtualAgentsData`, `ListVirtualAgentVersionsData`, `RunVirtualAgentData`, `CreateConcreteAgentVersionData`, `UpdateConcreteAgentToolsData`, `RunConcreteAgentData`, `CreateToolDescriptionVersionData`, `ListToolsData`, `CreateMcpInstructionVersionData` and `CreateRedirectDomainData`. Build one from untrusted input with `XData::from($input)`, which validates it (throwing `ValidationException`) and casts each snake_case key to its typed field; from input already validated against `XData::rules()` with `XData::fromValidated($validated)`; from your own values with `new XData(...)`, e.g. `app(CreateRedirectDomainAction::class)->execute(new CreateRedirectDomainData('claude.ai'), $owner)`. `Action::rules()` moved to `XData::rules()` (`UpdateConcreteAgentToolsData::rules($agent)` keeps its agent argument), and Actions without input lost their empty `rules()`. `UpdateVirtualAgentData` leaves fields out as `Keystone\Data\Missing`, so a field set to null stays apart from one not sent. Action events that carried the input (`VirtualAgentCreatingActionEvent::$data`, `ConcreteAgentToolsUpdatingActionEvent::$tools`, `VirtualAgentsListingActionEvent::$page`, `ToolsListingActionEvent::$tag`, the running and ran events' `$input`, ...) carry the Data object as `$data` or `$filters`.
  
- **Structured MCP answers carry the resource under `data`.** Tools that answer with one record (show, create, update, publish, run) now answer `{"data": {...}}`, as the JSON API does, instead of the bare record; lists keep their `data` envelope, and the paginated virtual agent and version lists add a `meta` with the page.
  

### Deprecated

- The old names of `Support\Server`, `Concerns\HasVersionedInstructions`, `Models\McpInstructionModel`, `Models\McpInstructionVersionModel`, `Policies\McpInstructionPolicy` and `Policies\McpInstructionVersionPolicy` under `RefactorCircus\Cortex\Domains\McpServer\` still load, as aliases of the `ConcreteServer` classes registered lazily (only when an old name is asked for) through `src/Domains/ConcreteServer/shims.php` in `autoload.files`. They are removed in the next major release; move your references to `RefactorCircus\Cortex\Domains\ConcreteServer\...`.
- `cortex.policies` keys naming an old model class are moved to the new class, keeping your policy, with a deprecation warning per key; when both keys are listed the new one wins. Key the entries by the new model classes.

### Changed

- **MCP output schemas.** Every tool that answers with structured content declares an `outputSchema()`, built from its resource's new `schema()` (fields, types and nullability), so agents know the shape before calling. Every resource extends refactor-circus/keystone's `JsonResource` and answers MCP calls with `toStructuredResponse()`.
- Every write action (deleting and publishing overrides, prompts, tool descriptions and server instructions, the concrete agent toolset, adding and removing redirect domains) runs inside a database transaction, and the publication cache is cleared only once the write commits: a rolled-back write keeps the cache and fires no finished event, and a reader can no longer re-cache the old content between the clear and the commit.
- The virtual agent and version lists take `per_page` (1-100, default 15) beside `page`, over the JSON API, the MCP tools and the dashboard, from one `pagination()` definition (refactor-circus/keystone's `Pagination`).
- Guests refused by a policy get **401** from the JSON API instead of 403, as across the suite (refactor-circus/keystone's request base); signed-in users still get 403.
- Missing records on Cortex's routes answer a plain `{"message": "Not found."}` 404, as its MCP tools do, instead of Laravel's message naming the model.
- New `cortex.audit.enabled` config key (default true): set it to false to keep Cortex out of the audit log while refactor-circus/keen is installed. The history MCP tool is offered only while Cortex audits; otherwise it is not in the tool catalog at all (it answered with an error).

### Added

- **Concrete server tool overrides.** A registered MCP server's tool list can be replaced without a deploy, picked from its code-declared tools and the registered Cortex tools: `PUT /cortex/servers/{server}/tools` (`cortex.servers.tools.update`) and the `update-server-tools-tool` MCP tool set it, `DELETE /cortex/servers/{server}/tools` (`cortex.servers.tools.destroy`) and `clear-server-tools-tool` clear it, and the server screen has a checklist editor with a "restore code tools" button. Actions `UpdateConcreteServerToolsAction` and `ClearConcreteServerToolsAction` (Data `UpdateConcreteServerToolsData`, `ClearConcreteServerToolsData`; events `ConcreteServerTools{Updating,Updated,Clearing,Cleared}ActionEvent`). Clients are served exactly the stored list, in the stored order; `[]` serves no tools. Servers need `Support\Server` or the `HasCortexOverrides` trait (`HasVersionedInstructions` is the same trait under its old name). The `cortex` server cannot be overridden. Stale, failing and ambiguous entries are skipped or resolved to the code tool, logged, and reported in the new `missing_tools` / `ambiguous_tools` fields beside `tools` and `tools_overridden` on the server list and the instructions show. See the README, "Overriding a Concrete Server's Tools".
- New `cortex.mcp.warning_ttl` config key (default 3600 seconds): how long Cortex stays quiet about a server override it cannot serve as saved once it has logged it, per server and entry, across requests.
- `McpServerRegistry::defaultTools()` and `supportsToolOverrides()`.
- **Configurable table names**: every table, the `virtual_agent_sub_agents` pivot included, is named under the new `cortex.tables` config key and read by the migrations, models, validation rules and queries through `Support\Tables`. Keys a published config leaves out keep their default. Every model already has a bundled policy in `cortex.policies`; an arch test now keeps it that way.
- **OAuth redirect domains** managed at runtime instead of only through `mcp.redirect_domains` (`MCP_REDIRECT_DOMAINS`). Cortex keeps a `cortex_redirect_domains` table (new migration) and replaces laravel/mcp's dynamic client registration controller with one that also accepts every stored origin. Domains may belong to any model (an organization, a user) or to no one, and are managed from the new **Redirect domains** dashboard screen (the compiled list of config, global, organization and user domains, filterable by source, where global domains are added), the `/cortex/redirect-domains` API and the `list-redirect-domains-tool`, `create-redirect-domain-tool` and `delete-redirect-domain-tool` MCP tools. Hosts and redirect URLs are stored as their origin; only config can allow `*`. Switch it off with `cortex.redirect_domains.enabled`. `RedirectDomainModel` gets a policy in `cortex.policies` that allows everything, like the other bundled policies.
- The package's section in Atrium's sidebar rail has its own icon (`cpu-chip`) and a fixed place in the rail.
- An **Audit log** link in the package's sidebar group, opening its own audit log in Atrium (`/atrium/history/cortex`), shown while an audit log (refactor-circus/keen) is installed and to those who may read the package's history.

### Breaking

- Cortex stands on [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), the shared runtime of the Refactor Circus suite, which it now requires. The package-local copies are gone; update imports:
  
  - `RefactorCircus\Cortex\Contracts\{ActionStartingEvent,ActionFinishedEvent,ModelLifecycleEvent}` → `RefactorCircus\Keystone\Contracts\...`, so one listener hears every package of the suite
  - `RefactorCircus\Cortex\Support\Models\Concerns\DispatchesModelEvents` → `RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents`
  - `RefactorCircus\Cortex\Support\ServiceProvider` → `RefactorCircus\Keystone\Support\ServiceProvider`; `CortexServiceProvider` extends `RefactorCircus\Keystone\Support\PackageServiceProvider` and registers Cortex with the `PackageRegistry` as `cortex`
  - `RefactorCircus\Cortex\Http\Request`, `RefactorCircus\Cortex\Mcp\Request` and `RefactorCircus\Cortex\Support\Policies\Policy` stay, extending Keystone's bases. They keep asking the Gate as the signed-in user or as a guest, so authorization is unchanged. MCP calls are now marked with the `mcp` surface.
  - `CortexServer` extends `RefactorCircus\Keystone\Mcp\Server`, lists its tools in a public `TOOLS` constant, and Cortex's own MCP tools extend `RefactorCircus\Keystone\Mcp\Tool`. Both still serve published instruction and description overrides. `Domains\McpServer\Support\Server`, `Domains\Tool\Support\Tool` and their `HasVersionedInstructions` / `HasVersionedDescription` traits remain the bases for an application's own servers and tools.
  
- The JSON API loads only while the new `cortex.routes.enabled` key is true. It defaults to true, also for a published config file that predates the key.
  
- The package is reorganised into domain modules (`src/Domains/VirtualAgent`, `ConcreteAgent`, `Tool`, `McpServer`), mirroring the mono application's layout. Classes move namespaces and the models gain a `Model` suffix; there are no aliases for the old class names, so update imports and `cortex.policies` keys. Config keys, route names and paths, MCP tool names, publish tags, views, translations, tables and model event class names are unchanged. Each model keeps its old class name as its morph alias, so values stored under it still resolve, and `CortexSupportFeature` keeps its Pennant stored name (`RefactorCircus\Cortex\Features\CortexSupportFeature`). The JSON API routes now load from each domain (`routes/cortex.php` is gone). Old → new:
  
  - `RefactorCircus\Cortex\Actions\Concerns\ResolvesVirtualAgentReferences` → `RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\ResolvesVirtualAgentReferences`
  - `RefactorCircus\Cortex\Actions\CreateConcreteAgentVersionAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\CreateConcreteAgentVersionAction`
  - `RefactorCircus\Cortex\Actions\CreateMcpInstructionVersionAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\CreateMcpInstructionVersionAction`
  - `RefactorCircus\Cortex\Actions\CreateToolDescriptionVersionAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction`
  - `RefactorCircus\Cortex\Actions\CreateVirtualAgentAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentAction`
  - `RefactorCircus\Cortex\Actions\CreateVirtualAgentVersionAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentVersionAction`
  - `RefactorCircus\Cortex\Actions\DeleteConcreteAgentOverrideAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\DeleteConcreteAgentOverrideAction`
  - `RefactorCircus\Cortex\Actions\DeleteMcpInstructionAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\DeleteMcpInstructionAction`
  - `RefactorCircus\Cortex\Actions\DeleteToolDescriptionAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\DeleteToolDescriptionAction`
  - `RefactorCircus\Cortex\Actions\DeleteVirtualAgentAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\DeleteVirtualAgentAction`
  - `RefactorCircus\Cortex\Actions\ListConcreteAgentVersionsAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\ListConcreteAgentVersionsAction`
  - `RefactorCircus\Cortex\Actions\ListConcreteAgentsAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\ListConcreteAgentsAction`
  - `RefactorCircus\Cortex\Actions\ListMcpInstructionVersionsAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\ListMcpInstructionVersionsAction`
  - `RefactorCircus\Cortex\Actions\ListMcpServersAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\ListMcpServersAction`
  - `RefactorCircus\Cortex\Actions\ListProvidersAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListProvidersAction`
  - `RefactorCircus\Cortex\Actions\ListToolDescriptionVersionsAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\ListToolDescriptionVersionsAction`
  - `RefactorCircus\Cortex\Actions\ListToolsAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\ListToolsAction`
  - `RefactorCircus\Cortex\Actions\ListVirtualAgentVersionsAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListVirtualAgentVersionsAction`
  - `RefactorCircus\Cortex\Actions\ListVirtualAgentsAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ListVirtualAgentsAction`
  - `RefactorCircus\Cortex\Actions\PublishConcreteAgentVersionAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\PublishConcreteAgentVersionAction`
  - `RefactorCircus\Cortex\Actions\PublishMcpInstructionVersionAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\PublishMcpInstructionVersionAction`
  - `RefactorCircus\Cortex\Actions\PublishToolDescriptionVersionAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\PublishToolDescriptionVersionAction`
  - `RefactorCircus\Cortex\Actions\PublishVirtualAgentVersionAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\PublishVirtualAgentVersionAction`
  - `RefactorCircus\Cortex\Actions\RunConcreteAgentAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\RunConcreteAgentAction`
  - `RefactorCircus\Cortex\Actions\RunVirtualAgentAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction`
  - `RefactorCircus\Cortex\Actions\ShowConcreteAgentAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\ShowConcreteAgentAction`
  - `RefactorCircus\Cortex\Actions\ShowMcpInstructionAction` → `RefactorCircus\Cortex\Domains\McpServer\Actions\ShowMcpInstructionAction`
  - `RefactorCircus\Cortex\Actions\ShowToolDescriptionAction` → `RefactorCircus\Cortex\Domains\Tool\Actions\ShowToolDescriptionAction`
  - `RefactorCircus\Cortex\Actions\ShowVirtualAgentAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ShowVirtualAgentAction`
  - `RefactorCircus\Cortex\Actions\ShowVirtualAgentVersionAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ShowVirtualAgentVersionAction`
  - `RefactorCircus\Cortex\Actions\UpdateConcreteAgentToolsAction` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\UpdateConcreteAgentToolsAction`
  - `RefactorCircus\Cortex\Actions\UpdateVirtualAgentAction` → `RefactorCircus\Cortex\Domains\VirtualAgent\Actions\UpdateVirtualAgentAction`
  - `RefactorCircus\Cortex\Agents\Agent` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Support\Agent`
  - `RefactorCircus\Cortex\Agents\AgentRegistry` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry`
  - `RefactorCircus\Cortex\Agents\Attributes\LockedTools` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Support\LockedTools`
  - `RefactorCircus\Cortex\Agents\Concerns\HasCortexOverrides` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Concerns\HasCortexOverrides`
  - `RefactorCircus\Cortex\Agents\ConcreteAgentOverrides` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Services\ConcreteAgentOverrides`
  - `RefactorCircus\Cortex\Exceptions\AgentNotFoundException` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Exceptions\AgentNotFoundException`
  - `RefactorCircus\Cortex\Exceptions\CircularAgentReferenceException` → `RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\CircularAgentReferenceException`
  - `RefactorCircus\Cortex\Exceptions\McpServerNotFoundException` → `RefactorCircus\Cortex\Domains\McpServer\Exceptions\McpServerNotFoundException`
  - `RefactorCircus\Cortex\Exceptions\ToolNotFoundException` → `RefactorCircus\Cortex\Domains\Tool\Exceptions\ToolNotFoundException`
  - `RefactorCircus\Cortex\Exceptions\VirtualAgentNotPublishedException` → `RefactorCircus\Cortex\Domains\VirtualAgent\Exceptions\VirtualAgentNotPublishedException`
  - `RefactorCircus\Cortex\Features\CortexSupportFeature` → `RefactorCircus\Cortex\Atrium\Features\CortexSupportFeature`
  - `RefactorCircus\Cortex\Http\Controllers\ConcreteAgentController` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Controllers\ConcreteAgentController`
  - `RefactorCircus\Cortex\Http\Controllers\ConcreteAgentVersionController` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Controllers\ConcreteAgentVersionController`
  - `RefactorCircus\Cortex\Http\Controllers\McpInstructionController` → `RefactorCircus\Cortex\Domains\McpServer\Http\Controllers\McpInstructionController`
  - `RefactorCircus\Cortex\Http\Controllers\McpServerController` → `RefactorCircus\Cortex\Domains\McpServer\Http\Controllers\McpServerController`
  - `RefactorCircus\Cortex\Http\Controllers\ProviderController` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\ProviderController`
  - `RefactorCircus\Cortex\Http\Controllers\ToolController` → `RefactorCircus\Cortex\Domains\Tool\Http\Controllers\ToolController`
  - `RefactorCircus\Cortex\Http\Controllers\ToolDescriptionController` → `RefactorCircus\Cortex\Domains\Tool\Http\Controllers\ToolDescriptionController`
  - `RefactorCircus\Cortex\Http\Controllers\VirtualAgentController` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentController`
  - `RefactorCircus\Cortex\Http\Controllers\VirtualAgentRunController` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentRunController`
  - `RefactorCircus\Cortex\Http\Controllers\VirtualAgentVersionController` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentVersionController`
  - `RefactorCircus\Cortex\Http\Requests\ConcreteAgentRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\ConcreteAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\DeleteConcreteAgentOverrideRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\DeleteConcreteAgentOverrideRequest`
  - `RefactorCircus\Cortex\Http\Requests\DeleteMcpInstructionRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\DeleteMcpInstructionRequest`
  - `RefactorCircus\Cortex\Http\Requests\DeleteToolDescriptionRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\DeleteToolDescriptionRequest`
  - `RefactorCircus\Cortex\Http\Requests\DeleteVirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\DeleteVirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexConcreteAgentVersionsRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\IndexConcreteAgentVersionsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexConcreteAgentsRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\IndexConcreteAgentsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexMcpInstructionVersionsRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\IndexMcpInstructionVersionsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexMcpServersRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\IndexMcpServersRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexProvidersRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\IndexProvidersRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexToolDescriptionVersionsRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\IndexToolDescriptionVersionsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexToolsRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\IndexToolsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexVirtualAgentVersionsRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\IndexVirtualAgentVersionsRequest`
  - `RefactorCircus\Cortex\Http\Requests\IndexVirtualAgentsRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\IndexVirtualAgentsRequest`
  - `RefactorCircus\Cortex\Http\Requests\McpInstructionRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\McpInstructionRequest`
  - `RefactorCircus\Cortex\Http\Requests\PublishConcreteAgentVersionRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\PublishConcreteAgentVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\PublishMcpInstructionVersionRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\PublishMcpInstructionVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\PublishToolDescriptionVersionRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\PublishToolDescriptionVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\PublishVirtualAgentVersionRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\PublishVirtualAgentVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\RunConcreteAgentRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\RunConcreteAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\RunVirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\RunVirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\ShowConcreteAgentRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\ShowConcreteAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\ShowMcpInstructionRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\ShowMcpInstructionRequest`
  - `RefactorCircus\Cortex\Http\Requests\ShowToolDescriptionRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\ShowToolDescriptionRequest`
  - `RefactorCircus\Cortex\Http\Requests\ShowVirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\ShowVirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\ShowVirtualAgentVersionRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\ShowVirtualAgentVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\StoreConcreteAgentVersionRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\StoreConcreteAgentVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\StoreMcpInstructionVersionRequest` → `RefactorCircus\Cortex\Domains\McpServer\Http\Requests\StoreMcpInstructionVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\StoreToolDescriptionVersionRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\StoreToolDescriptionVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\StoreVirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\StoreVirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\StoreVirtualAgentVersionRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\StoreVirtualAgentVersionRequest`
  - `RefactorCircus\Cortex\Http\Requests\ToolDescriptionRequest` → `RefactorCircus\Cortex\Domains\Tool\Http\Requests\ToolDescriptionRequest`
  - `RefactorCircus\Cortex\Http\Requests\UpdateConcreteAgentToolsRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Requests\UpdateConcreteAgentToolsRequest`
  - `RefactorCircus\Cortex\Http\Requests\UpdateVirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\UpdateVirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Requests\VirtualAgentRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\VirtualAgentRequest`
  - `RefactorCircus\Cortex\Http\Resources\ConcreteAgentOverrideResource` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Resources\ConcreteAgentOverrideResource`
  - `RefactorCircus\Cortex\Http\Resources\ConcreteAgentOverrideVersionResource` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Resources\ConcreteAgentOverrideVersionResource`
  - `RefactorCircus\Cortex\Http\Resources\ConcreteAgentResource` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Http\Resources\ConcreteAgentResource`
  - `RefactorCircus\Cortex\Http\Resources\McpInstructionResource` → `RefactorCircus\Cortex\Domains\McpServer\Resources\McpInstructionResource`
  - `RefactorCircus\Cortex\Http\Resources\McpInstructionVersionResource` → `RefactorCircus\Cortex\Domains\McpServer\Resources\McpInstructionVersionResource`
  - `RefactorCircus\Cortex\Http\Resources\McpServerResource` → `RefactorCircus\Cortex\Domains\McpServer\Http\Resources\McpServerResource`
  - `RefactorCircus\Cortex\Http\Resources\ToolDescriptionResource` → `RefactorCircus\Cortex\Domains\Tool\Resources\ToolDescriptionResource`
  - `RefactorCircus\Cortex\Http\Resources\ToolDescriptionVersionResource` → `RefactorCircus\Cortex\Domains\Tool\Resources\ToolDescriptionVersionResource`
  - `RefactorCircus\Cortex\Http\Resources\ToolResource` → `RefactorCircus\Cortex\Domains\Tool\Http\Resources\ToolResource`
  - `RefactorCircus\Cortex\Http\Resources\VirtualAgentResource` → `RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentResource`
  - `RefactorCircus\Cortex\Http\Resources\VirtualAgentVersionResource` → `RefactorCircus\Cortex\Domains\VirtualAgent\Resources\VirtualAgentVersionResource`
  - `RefactorCircus\Cortex\Http\Ui\Concerns\AuthorizesScreens` → `RefactorCircus\Cortex\Atrium\Http\Controllers\Concerns\AuthorizesScreens`
  - `RefactorCircus\Cortex\Http\Ui\ConcreteAgentUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\ConcreteAgentUiController`
  - `RefactorCircus\Cortex\Http\Ui\McpInstructionUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\McpInstructionUiController`
  - `RefactorCircus\Cortex\Http\Ui\RunAgentUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\RunAgentUiController`
  - `RefactorCircus\Cortex\Http\Ui\RunnableAgents` → `RefactorCircus\Cortex\Atrium\RunnableAgents`
  - `RefactorCircus\Cortex\Http\Ui\ScreenAccess` → `RefactorCircus\Cortex\Atrium\ScreenAccess`
  - `RefactorCircus\Cortex\Http\Ui\ServerUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\ServerUiController`
  - `RefactorCircus\Cortex\Http\Ui\ToolDescriptionUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\ToolDescriptionUiController`
  - `RefactorCircus\Cortex\Http\Ui\ToolUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\ToolUiController`
  - `RefactorCircus\Cortex\Http\Ui\VirtualAgentUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\VirtualAgentUiController`
  - `RefactorCircus\Cortex\Http\Ui\VirtualAgentVersionUiController` → `RefactorCircus\Cortex\Atrium\Http\Controllers\VirtualAgentVersionUiController`
  - `RefactorCircus\Cortex\Mcp\Concerns\HasVersionedInstructions` → `RefactorCircus\Cortex\Domains\McpServer\Concerns\HasVersionedInstructions`
  - `RefactorCircus\Cortex\Mcp\McpInstructionOverrides` → `RefactorCircus\Cortex\Domains\McpServer\Services\McpInstructionOverrides`
  - `RefactorCircus\Cortex\Mcp\McpServerRegistry` → `RefactorCircus\Cortex\Domains\McpServer\Services\McpServerRegistry`
  - `RefactorCircus\Cortex\Mcp\Requests\ConcreteAgentMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\ConcreteAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\CreateConcreteAgentVersionMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\CreateConcreteAgentVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\CreateServerInstructionVersionMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\CreateServerInstructionVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\CreateVirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\CreateVirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\CreateVirtualAgentVersionMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\CreateVirtualAgentVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\DeleteConcreteAgentOverrideMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\DeleteConcreteAgentOverrideMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\DeleteServerInstructionsMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\DeleteServerInstructionsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\DeleteVirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\DeleteVirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListConcreteAgentVersionsMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\ListConcreteAgentVersionsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListConcreteAgentsMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\ListConcreteAgentsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListServerInstructionVersionsMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\ListServerInstructionVersionsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListServersMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\ListServersMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListToolsMcpRequest` → `RefactorCircus\Cortex\Domains\Tool\Mcp\Requests\ListToolsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListVirtualAgentVersionsMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ListVirtualAgentVersionsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ListVirtualAgentsMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ListVirtualAgentsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\PublishConcreteAgentVersionMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\PublishConcreteAgentVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\PublishServerInstructionVersionMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\PublishServerInstructionVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\PublishVirtualAgentVersionMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\PublishVirtualAgentVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\RunConcreteAgentMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\RunConcreteAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\RunVirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\RunVirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ServerMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\ServerMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ShowConcreteAgentMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\ShowConcreteAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ShowServerInstructionsMcpRequest` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Requests\ShowServerInstructionsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ShowVirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ShowVirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\ShowVirtualAgentVersionMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\ShowVirtualAgentVersionMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\UpdateConcreteAgentToolsMcpRequest` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Requests\UpdateConcreteAgentToolsMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\UpdateVirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\UpdateVirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Requests\VirtualAgentMcpRequest` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Requests\VirtualAgentMcpRequest`
  - `RefactorCircus\Cortex\Mcp\Server` → `RefactorCircus\Cortex\Domains\McpServer\Support\Server`
  - `RefactorCircus\Cortex\Mcp\Tools\Concerns\DescribesVirtualAgentPayload` → `RefactorCircus\Cortex\Domains\VirtualAgent\Concerns\DescribesVirtualAgentPayload`
  - `RefactorCircus\Cortex\Mcp\Tools\CreateConcreteAgentVersionTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\CreateConcreteAgentVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\CreateServerInstructionVersionTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\CreateServerInstructionVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\CreateVirtualAgentTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\CreateVirtualAgentVersionTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\DeleteConcreteAgentOverrideTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\DeleteConcreteAgentOverrideTool`
  - `RefactorCircus\Cortex\Mcp\Tools\DeleteServerInstructionsTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\DeleteServerInstructionsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\DeleteVirtualAgentTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\DeleteVirtualAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListConcreteAgentVersionsTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ListConcreteAgentVersionsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListConcreteAgentsTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ListConcreteAgentsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListServerInstructionVersionsTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\ListServerInstructionVersionsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListServersTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\ListServersTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListToolsTool` → `RefactorCircus\Cortex\Domains\Tool\Mcp\Tools\ListToolsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListVirtualAgentVersionsTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentVersionsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ListVirtualAgentsTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\PublishConcreteAgentVersionTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\PublishConcreteAgentVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\PublishServerInstructionVersionTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\PublishServerInstructionVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\PublishVirtualAgentVersionTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\PublishVirtualAgentVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\RunConcreteAgentTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\RunConcreteAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\RunVirtualAgentTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\RunVirtualAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ShowConcreteAgentTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\ShowConcreteAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ShowServerInstructionsTool` → `RefactorCircus\Cortex\Domains\McpServer\Mcp\Tools\ShowServerInstructionsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ShowVirtualAgentTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentTool`
  - `RefactorCircus\Cortex\Mcp\Tools\ShowVirtualAgentVersionTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentVersionTool`
  - `RefactorCircus\Cortex\Mcp\Tools\UpdateConcreteAgentToolsTool` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Mcp\Tools\UpdateConcreteAgentToolsTool`
  - `RefactorCircus\Cortex\Mcp\Tools\UpdateVirtualAgentTool` → `RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool`
  - `RefactorCircus\Cortex\Models\Concerns\DispatchesModelEvents` → `RefactorCircus\Cortex\Support\Models\Concerns\DispatchesModelEvents`
  - `RefactorCircus\Cortex\Models\ConcreteAgentOverride` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel`
  - `RefactorCircus\Cortex\Models\ConcreteAgentOverrideVersion` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel`
  - `RefactorCircus\Cortex\Models\McpInstruction` → `RefactorCircus\Cortex\Domains\McpServer\Models\McpInstructionModel`
  - `RefactorCircus\Cortex\Models\McpInstructionVersion` → `RefactorCircus\Cortex\Domains\McpServer\Models\McpInstructionVersionModel`
  - `RefactorCircus\Cortex\Models\ToolDescription` → `RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel`
  - `RefactorCircus\Cortex\Models\ToolDescriptionVersion` → `RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel`
  - `RefactorCircus\Cortex\Models\VirtualAgent` → `RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel`
  - `RefactorCircus\Cortex\Models\VirtualAgentVersion` → `RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel`
  - `RefactorCircus\Cortex\Policies\ConcreteAgentOverridePolicy` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverridePolicy`
  - `RefactorCircus\Cortex\Policies\ConcreteAgentOverrideVersionPolicy` → `RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverrideVersionPolicy`
  - `RefactorCircus\Cortex\Policies\McpInstructionPolicy` → `RefactorCircus\Cortex\Domains\McpServer\Policies\McpInstructionPolicy`
  - `RefactorCircus\Cortex\Policies\McpInstructionVersionPolicy` → `RefactorCircus\Cortex\Domains\McpServer\Policies\McpInstructionVersionPolicy`
  - `RefactorCircus\Cortex\Policies\Policy` → `RefactorCircus\Cortex\Support\Policies\Policy`
  - `RefactorCircus\Cortex\Policies\ToolDescriptionPolicy` → `RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionPolicy`
  - `RefactorCircus\Cortex\Policies\ToolDescriptionVersionPolicy` → `RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionVersionPolicy`
  - `RefactorCircus\Cortex\Policies\VirtualAgentPolicy` → `RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy`
  - `RefactorCircus\Cortex\Policies\VirtualAgentVersionPolicy` → `RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentVersionPolicy`
  - `RefactorCircus\Cortex\Runtime\AgentFactory` → `RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory`
  - `RefactorCircus\Cortex\Runtime\DbAgent` → `RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent`
  - `RefactorCircus\Cortex\Tools\Concerns\HasVersionedDescription` → `RefactorCircus\Cortex\Domains\Tool\Concerns\HasVersionedDescription`
  - `RefactorCircus\Cortex\Tools\DescribedTool` → `RefactorCircus\Cortex\Domains\Tool\Support\DescribedTool`
  - `RefactorCircus\Cortex\Tools\Tool` → `RefactorCircus\Cortex\Domains\Tool\Support\Tool`
  - `RefactorCircus\Cortex\Tools\ToolDescriptionOverrides` → `RefactorCircus\Cortex\Domains\Tool\Services\ToolDescriptionOverrides`
  - `RefactorCircus\Cortex\Tools\ToolName` → `RefactorCircus\Cortex\Domains\Tool\Support\ToolName`
  - `RefactorCircus\Cortex\Tools\ToolRegistry` → `RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry`
  - Events: `RefactorCircus\Cortex\Events\Action\{Name}` and `RefactorCircus\Cortex\Events\Model\{Name}` → `RefactorCircus\Cortex\Domains\{Domain}\Events\{Name}`, names unchanged (the domain is the entity's: `VirtualAgent*` and `Providers*` → `VirtualAgent`, `ConcreteAgent*` → `ConcreteAgent`, `ToolDescription*` and `Tools*` → `Tool`, `McpInstruction*` and `McpServers*` → `McpServer`).
  
- Requires the domain-module releases of `refactor-circus/atrium` and `refactor-circus/pennantplus` (`RefactorCircus\Atrium\Domains\...`, `RefactorCircus\PennantPlus\Domains\...`).
  

### Added

- Audit history: `GET /cortex/history` (route `cortex.history.index`, inside the JSON API group) and the `list-cortex-history-tool` MCP tool list Cortex's audit entries, newest first, through refactor-circus/keystone. Both answer "not installed" (404 over HTTP) until an audit log such as refactor-circus/keen is installed.
  
- Virtual agents: DB-backed agents (`cortex_virtual_agents`) that own their prompt, versioned in place with immutable versions and a published-version pointer (`cortex_virtual_agent_versions`), plus registered tools, provider/model settings, virtual sub-agents (`cortex_virtual_agent_sub_agents`, with cycle protection) and concrete sub-agents. Updating the instructions saves a new published version. All Cortex tables use ULID primary keys.
  
- Concrete agents: `AgentRegistry` registers class-based `Laravel\Ai\Contracts\Agent` implementations by name via config (`cortex.agents`) or `Cortex::agents()->register()`. Registered agents are listed, runnable and attachable as sub-agents of virtual agents.
  
- `RefactorCircus\Cortex\Agents\Agent` base class and `HasCortexOverrides` trait: agents declare `defaultInstructions()` and `defaultTools()`, and run with the published Cortex overrides (`cortex_concrete_agent_overrides`, `cortex_concrete_agent_override_versions`) when they exist — a versioned prompt override and a toolset override picked from the class's own tools and registered Cortex tools. `#[LockedTools]` opts an agent out of toolset overrides.
  
- `DbAgent` implements `CanActAsTool`, so a virtual sub-agent is offered to its parent under its slug and description instead of `DbAgent`.
  
- `ToolRegistry` for registering `Laravel\Ai\Contracts\Tool` classes by name via config (`cortex.tools`) or `Cortex::tools()->register()`.
  
- Tool tags: tools are tagged at registration (`Cortex::tools()->register($name, $class, $tags)` or a `['class' => ..., 'tags' => [...]]` config entry) and from namespace patterns (`cortex.tool_tags.namespaces`). The dashboard tool list filters by tag, the virtual and concrete agent tool pickers filter by tag, name and selection, and `GET /cortex/tools` and `list-tools-tool` take a `tag` filter and return each tool's `tags`.
  
- Agent execution on the Laravel AI SDK: `Cortex::runVirtualAgent()`, `Cortex::runConcreteAgent()`, `Cortex::virtualAgent()`, `Cortex::concreteAgent()`, `POST /cortex/virtual-agents/{slug}/run`, `POST /cortex/concrete-agents/{agent}/run`, and the matching MCP tools.
  
- REST API under the configurable `cortex` prefix covering virtual agents and their prompt versions, concrete agents and their overrides, tools, and run.
  
- `CortexServer` MCP server with tools at parity with the API, config-gated web (`Mcp::web`) and local (`Mcp::local`) transports, disabled by default.
  
- `laravel/ai` (^0.11) and `laravel/mcp` (^1.0) dependencies.
  
- MCP server instruction management with immutable versioning and a published-version pointer (`cortex_mcp_instructions`, `cortex_mcp_instruction_versions`): published overrides replace a server's code-declared `#[Instructions]` at runtime.
  
- `McpServerRegistry` for registering MCP server classes by name via config (`cortex.mcp.servers`) or `Cortex::servers()->register()`; Cortex's own server is always registered as `cortex`.
  
- `RefactorCircus\Cortex\Mcp\Server` base class and `HasVersionedInstructions` trait so any Laravel MCP server can serve its published instruction override.
  
- REST endpoints under `/cortex/servers` for listing servers and managing instruction overrides, six matching MCP tools on `CortexServer` (25 tools in all), and a Servers section in the dashboard with a versioned instructions editor.
  
- Model events: every Eloquent hook of every Cortex model dispatches its own class in `RefactorCircus\Cortex\Events\Model` (`{Model}{Hook}Event`, e.g. `VirtualAgentVersionCreatedEvent`) through the `DispatchesModelEvents` trait. All implement `RefactorCircus\Cortex\Contracts\ModelLifecycleEvent`.
  
- Action events: every action dispatches a start event before its work and a finish event with its result (`RefactorCircus\Cortex\Events\Action`, e.g. `VirtualAgentRunningActionEvent` / `VirtualAgentRanActionEvent`). Start events implement `ActionStartingEvent`. Finish events implement `ActionFinishedEvent`, dispatch after commit and are skipped when the action throws. See `docs/events.md`.
  
- Policies for every model (`RefactorCircus\Cortex\Policies`), registered with the Gate from the new `cortex.policies` config. Every API endpoint and MCP tool that touches a model now authorizes through them, as the signed-in user or as a guest. The bundled policies allow everything, since Cortex records have no owner, so existing behaviour is unchanged. Version policies defer to their virtual agent or override through the Gate. See `docs/policies.md`.
  
- Dashboard permission gates: every Atrium page, action and control is checked against the `cortex.policies` policies exactly as the JSON API and MCP tools check them, through `RefactorCircus\Cortex\Http\Ui\ScreenAccess` and the new `@cortexCan` Blade conditional. Navigation items, buttons, forms and cards are shown only when their action would be allowed, the run page offers only the agents the user may `run`, and search returns only what the searcher may view.
  
- `RefactorCircus\Cortex\Features\CortexSupportFeature` (needs `refactor-circus/pennantplus`, suggested) and the `cortex.atrium.features` config: switch Cortex in Atrium on and off as a whole. Feature classes that cannot be loaded are skipped.
  
- `RefactorCircus\Cortex\Atrium\Badges` maps each dashboard state to its Atrium colour.
  
- Per-record history on the dashboard: `<x-atrium::audit-trail>` shows Cortex's audit entries on the virtual agents list, and each virtual agent's, tool description's, MCP server instruction's and concrete agent override's own entries on its screen. Nothing renders until an audit log such as refactor-circus/keen is installed.
  

### Changed

- Requires PHP 8.5 (it was 8.4). Dependency constraints are raised to their latest releases, including Laravel 13.35, Testbench 11.3 and Pest 5.3; CI tests PHP 8.5 only.
  
- The Atrium screens use Atrium's components only: searches are `x-atrium::search-input`, tag filters are `x-atrium::chip`s (linked on the tool list, Alpine-driven in the tool pickers), the picker's "selected only" box is a bare `x-atrium::form.checkbox`, and the status and first prompt or agent error come from `<x-atrium::flash :keys="['prompt', 'agent']" />`.
  
- `CortexPlugin::features()` uses Atrium's `featuresFromConfig()`, and the plugin's `key()` / `label()` come from Atrium's base derivation (still `cortex` / `Cortex`).
  
- The Run agent navigation item and page follow `viewAny` on either kind of agent, so building the dashboard navigation no longer queries every agent; the page lists the agents the user may run, or says there are none.
  
- The Atrium screens follow Atrium's screen conventions: actions, tabs and back links are icon buttons (the label is the tooltip and accessible name), states are status dots carrying `data-status`, and every navigation item has a Heroicons icon. Tool tag filters are linked chips. Requires `refactor-circus/atrium` at f5eb488 or later.
  
- The dashboard pages now authorize: before, they ran actions without asking the policies the API asks.
  
- The dashboard is server-rendered Blade built on `refactor-circus/atrium`, which Cortex now requires, replacing the Vue 3 SPA. Cortex registers an Atrium plugin with navigation, routes under `/atrium/cortex/...`, search over virtual and concrete agents, and a settings panel. Atrium owns the path, middleware and `viewAtrium` gate, so the `ui.auth` config, the `UiTokenResolver` contract and the `/cortex/ui` route are gone; `ui.enabled` remains as the switch.
  
- Requires `laravel/framework` instead of `illuminate/support`, since the package uses form requests, events and queues from the framework.
  

### Removed

- `resources/css/atrium.css` and its registration through Atrium's style hook: Cortex ships no styles, and every class its views use comes from Atrium's stylesheet.
- The `cortex::ui.partials.status` view, replaced by Atrium's `flash` component.
- The TypeScript SDK (`@refactor-circus/cortex-sdk`, `sdk/`), its npm workspace and `sdk:generate`/`sdk:build` scripts, and the `dedoc/scramble` dev dependency that exported its OpenAPI spec.
- The `cortex-assets` publish tag and the empty `public/` directory it published. The dashboard is Blade rendered through Atrium and ships no assets of its own.
- The skeleton `cortex:placeholder` Artisan command and the `cortex::messages.placeholder` translation.

### Fixed

- Creating a version of a virtual agent prompt, concrete agent override, tool description or MCP server instruction no longer fails on PostgreSQL. The next version number was read with `SELECT MAX(version) ... FOR UPDATE`, which PostgreSQL rejects for aggregates; the actions now lock the parent row and read the maximum plainly.
- Agents calling an MCP tool whose `handle()` type-hints its own `Laravel\Mcp\Request` subclass now pass their arguments to it. Previously laravel/ai's `McpServerTool` bound the arguments only as the base request, so such tools, including Cortex's own MCP tools, received an empty request and failed validation.

### Performance

- Building a virtual agent loads its sub-agent graph a level at a time (one pivot query per level) and the published prompts of the whole graph in one query, and builds each virtual agent once: a sub-agent shared by several parents is reused instead of being rebuilt for every path to it.
- Listing and showing concrete agents builds each agent once (new `AgentRegistry::describe($name)`), and whether an agent class reads overrides or locks its tools is remembered per class.
- New `ToolRegistry::summaries(?string $tag)` lists tools by name, class and tags without building any tool; the Tools screen and the virtual agent form use it. A tool's tags are worked out once until the next `register()` or a change to `cortex.tool_tags.namespaces`.
- The Redirect domains screen shows the configured domains in their own block and pages the stored ones (25 a page, the source filter applied in the query, owners loaded for the page only). `ListRedirectDomainsAction::execute()` takes an optional `ListRedirectDomainsData` (`source`, `paged`, `perPage`, `page`; set by code, never read from input) and answers a page when `paged` is set; `RedirectDomainsListingActionEvent` carries it as `$filters`. The JSON API and MCP list are unchanged.
- The virtual agent dashboard list no longer loads prompt content or sub-agents: `ListVirtualAgentsData` has a `summary` flag (never read from input) that loads only each agent's published version number. The JSON API and MCP list are unchanged.
- Sub-agent validation looks every selected slug up in one query, and the cycle check walks the sub-agent graph one pivot query per level. The virtual agent form loads only the id, name and slug of the agents it offers.
- New migration `2026_10_12_000001_add_cortex_performance_indexes` indexes the sub-agent pivot's `sub_agent_id`. Run `php artisan migrate` after updating (publish it first with `cortex-migrations` if you published the migrations).
- The global search checks concrete agent results against their overrides in one query, and the settings panel counts MCP servers without resolving them.
- On Redis, a publish can take up to `cortex.cache.fresh` seconds to reach every worker; the config file and README now say so.
