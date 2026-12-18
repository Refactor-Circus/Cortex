# Upgrade Guide

## Upgrading to Keystone 4 and Keen 4

This Cortex release requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`. Keystone 4 removes cross-package tool hooks and Keen 4 makes history opt-in per package; Cortex follows both. Nothing is deprecated first.

1. **Upgrade the suite together.** Require Keystone `^4.0` and Keen `^4.0` with this release, and read their own upgrade guides: every suite package you use needs a release on them.
2. **Cortex's history is opt-in, and on by default.** `GET /cortex/history` and `list-cortex-history-tool` keep their path, name and middleware, now behind two new flags, `cortex.keen.history.routes` (`CORTEX_KEEN_HISTORY_ROUTES`) and `cortex.keen.history.mcp` (`CORTEX_KEEN_HISTORY_MCP`), both `true` by default and read strictly. A published `config/cortex.php` without the `keen` section gets the defaults; to change them, add it:

   ```php
   'keen' => [
       'history' => [
           'routes' => filter_var(env('CORTEX_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
           'mcp' => filter_var(env('CORTEX_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
       ],
   ],
   ```

   Remove `routes`, `mcp` and `except` from `keen.history` in a published `config/keen.php`: Keen 4 ignores them. Re-run `php artisan route:cache` after upgrading and after changing the routes flag.
3. **Agents see a package's history tool only where the package opts in.** Cortex now reads a package's tools from the context its MCP server builds (`createContext()`), not from Keystone's removed `McpHooks::tools()`. A package that spreads `Keen::historyTools('{key}')` there, with `{key}.keen.history.mcp` on, still offers `{key}__list-{key}-history-tool` to agents. A package that has not adopted Keen 4 offers none, so virtual agents and concrete agent tool lists naming such a tool lose it until the package does.
4. **Tools hooked onto a package's server are gone.** Keystone 4 removed `McpHooks::tools()` and `McpHooks::toolsFor()`, and Cortex's `PackageIntegration` no longer reads them. A tool another package hooked on must now be declared by the package that owns the server, in its `TOOLS` or its `createContext()`.
5. **History needs a signed-in user.** Keen 4 refuses a guest every history read, and reading a record's history needs Cortex's rule (unchanged: `view` on the record, `cortex.audit.view` for the whole history) even while `cortex.authorization.enabled` is off.

## Upgrading to 3.2 from 3.1

Cortex 3.2 adds virtual MCP servers: MCP servers defined in the database, owned or not, that expose a chosen set of registered tools, virtual agents and concrete agents to MCP clients. Serving them is off by default, so an install that does not turn it on behaves as in 3.1 once the migration has run.

1. `composer require refactor-circus/cortex:^3.2`. Keystone, Keen and Atrium constraints are unchanged.
2. **Run the migration.** Publish it (`php artisan vendor:publish --tag="cortex-migrations"`; if you published Cortex's migrations before, copy just `2026_12_11_000002_create_cortex_virtual_server_tables.php` from `vendor/refactor-circus/cortex/database/migrations` instead, as publishing again re-stamps every migration) and run `php artisan migrate`. It creates the `virtual_servers`, `virtual_server_versions` and `virtual_server_agents` tables under the names in `cortex.tables`, and is safe to run again. The (`owner_key`, `slug`) unique index has the same MySQL row format requirement as the virtual agents' one in 3.1.
3. **New abilities, denied by default.** Cortex declares `cortex.virtual-servers.view`, `cortex.virtual-servers.create`, `cortex.virtual-servers.update`, `cortex.virtual-servers.delete` and `cortex.virtual-servers.connect`. A role store such as Guardian gives them to the default `admin` role for roles it creates from now on (`php artisan guardian:sync-permissions`, then grant them to your existing roles). Without a role store, your Gate refuses them until it grants them. `connect` lets an MCP client list and call what a server exposes, and so spend model tokens, so grant it as you grant `cortex.virtual-agents.run`.
4. **Host policies.** The Gate asks `VirtualServerModel`'s policy for `viewAny`, `create`, `view`, `update`, `delete` and `connect` on unowned servers. For owned servers it asks the owner-aware `viewAnyOwned`, `createOwned`, `viewOwned`, `updateOwned`, `deleteOwned` and `connectOwned`. A policy of your own in `cortex.policies` for `VirtualServerModel` that lacks one of them refuses it: owned servers fail closed, as owned agents do. Extend the bundled `VirtualServerPolicy` to inherit them. `VirtualServerVersionPolicy` defers to the server's policy.
5. **Nine new MCP tools.** `CortexServer::TOOLS` goes from 33 to 42 with `list-virtual-servers-tool`, `create-virtual-server-tool`, `show-virtual-server-tool`, `update-virtual-server-tool`, `delete-virtual-server-tool`, `list-virtual-server-versions-tool`, `create-virtual-server-version-tool`, `show-virtual-server-version-tool` and `publish-virtual-server-version-tool`. Tests or clients that pin the tool count, or list `CortexServer::TOOLS`, need updating.
6. **New config keys.** A published `config/cortex.php` needs nothing to keep working: `policies` and `tables` fall back to the bundled entry for each key they leave out, and a missing `mcp.virtual` section means serving is off. To serve virtual servers, add the section and set it:

   ```php
   'mcp' => [
       // ...
       'virtual' => [
           'enabled' => filter_var(env('CORTEX_MCP_VIRTUAL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
           'route' => 'mcp/virtual',
           'middleware' => ['api', 'auth:api'], // must authenticate
       ],
   ],
   ```

   The route is registered only while `enabled` is strictly `true` and `middleware` is not empty. The list must authenticate, because the URL holds the server's ULID, which is not a secret. If you name your own policies or tables, add `VirtualServerModel` / `VirtualServerVersionModel` to `policies` and `virtual_servers` / `virtual_server_versions` / `virtual_server_agents` to `tables` when you want to replace them.
7. **Owner deletion.** As with agents, deleting an owner leaves its servers in place, served to nobody. Run `php artisan cortex:virtual-agents:orphans --agents --servers` when an owner is deleted.

## Upgrading to 3.1 from 3.0

Cortex 3.1 adds owned virtual agents: a virtual agent may belong to an owner, any model of yours, and is kept apart from other owners' agents and from the unowned ones. Calls that name no owner behave as in 3.0. The release adds a migration and changes the publication cache keys, so follow these steps in order.

1. `composer require refactor-circus/cortex:^3.1`. Keystone, Keen and Atrium constraints are unchanged.
2. **Run the migration, then deploy.** Publish it (`php artisan vendor:publish --tag="cortex-migrations"`; if you published Cortex's migrations before, copy just `2026_12_11_000001_add_owner_to_cortex_virtual_agents.php` from `vendor/refactor-circus/cortex/database/migrations` instead, as publishing again re-stamps every migration) and run `php artisan migrate` before the new code serves requests. Existing agents get an empty `owner_key` and stay unowned. The migration finds the old unique index on `slug` by its columns, whatever its name, so it works with renamed `cortex.tables` and is safe to run again.
3. **MySQL index requirement.** The new (`owner_key`, `slug`) unique index takes up to 2,040 bytes in utf8mb4. On MySQL the table needs the `DYNAMIC` row format (the default since MySQL 5.7.9) or `COMPRESSED`, whose index limit is 3,072 bytes; the old `COMPACT` and `REDUNDANT` formats stop at 767 bytes and the migration fails there. SQLite and PostgreSQL need nothing.
4. **Expect a cold publication cache once.** Virtual agent cache keys now include the owner, so every agent's published prompt is read from the database once after the deploy.
5. **Stop old processes before owned agents exist.** Code before 3.1 resolves slugs without the owner and reads other cache keys, so once owned agents exist it can run, change or cache the wrong agent. Restart queue workers, Octane and Horizon with the deploy, and create the first owned agent only when no old process is left. Do not roll this release out node by node while owned agents exist.
6. **Host policies.** The bundled `VirtualAgentPolicy` decides owned agents through new owner-aware abilities: `viewAnyOwned` and `createOwned` (they take the owner), `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned`. A policy of your own for `VirtualAgentModel` in `cortex.policies` that does not extend the bundled one refuses every owned agent until it implements them (the Gate refuses a missing ability), and keeps deciding unowned agents as before. One that extends the bundled policy inherits them; its overrides of `view`, `update` and the rest still apply to unowned agents only.
7. **The `{agent}` route parameter is a string.** Virtual agent routes no longer bind `{agent:slug}` to a `VirtualAgentModel`: the request resolves the slug within the owner. Middleware that reads `$request->route('agent')` as a model must resolve it itself. Route names and URIs are unchanged.
8. **Redirect domains.** A half-named owner now answers 422 instead of 404, a missing owner 403, and `owner_type` / `owner_id` may be at most 64 / 128 characters (they were 255). Clients that relied on the 404 need updating.
9. **Owner deletion.** Deleting an owner never deletes its agents. Run `php artisan cortex:virtual-agents:orphans` when an owner is deleted (`--delete`, or `--reassign-type=` with `--reassign-id=`), and never reuse a deleted owner's id: a new owner with that id inherits its agents. See [docs/policies.md](docs/policies.md).
10. **Rolling back loses every owner.** The migration's `down()` drops the owner columns, so owned agents become unowned, and refuses with a `DuplicateVirtualAgentSlugException` ("duplicate slug") while two agents share a slug.

## Upgrading to 3.0 from 2.x

Cortex 3.0 builds on Keystone 3.0 and Keen 3.0. It offers every suite package's MCP server and tools to its agents on its own, so no package calls Cortex any more. It requires Keen, records its agent runs and agent tool calls there beside its changes, and lets Keen serve its history.

### Applications

1. `composer require refactor-circus/cortex:^3.0`. It brings `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0`; Keen is no longer optional.
2. **Run Keen's migrations** (`php artisan migrate`) before the first agent run or agent tool call. Cortex now writes audit entries by default. If Keen cannot write one (its tables are missing, its database is down), the failure is reported through Laravel's `report()` and the run or tool call completes; the entry is lost.
3. Every suite package with an MCP server is now offered to agents unless its `{key}.cortex.enabled` is false (`{KEY}_CORTEX_ENABLED=false`), including packages that never called `registerCortex()`, such as Troupe. Review which packages you run, and switch off the ones agents should not reach. A server or tool name you registered yourself (`cortex.mcp.servers`, `cortex.tools`, `register()`) keeps its registration; the package's is skipped and logged.
4. **Package tools have new agent-facing names.** Every tool Cortex pulls from a suite package is registered as `{key}__{tool}` (billing's `list-invoices-tool` is now `billing__list-invoices-tool`), so packages offering a tool of the same name no longer collide and none is dropped. Rename the package tools stored by name in Cortex: each virtual agent's `tools`, each concrete agent's and concrete server's tool list. Tools you register yourself (`cortex.tools`, `register()`) and Cortex's own keep their names, and each package's own MCP server keeps serving the bare names. `{key}.cortex.tools` and published description overrides keep using the bare tool names: existing overrides keep applying, and `/cortex/tools/{tool}/description` accepts either name and stores the bare one. Packages offering a tool of the same name share the override published under it. A `{key}__{tool}` must be at most 64 characters, only letters, digits, `_` and `-`: a package tool whose name breaks that makes Cortex throw an `InvalidPackageToolNameException` (a `CortexException`) naming the package, the tool and the rule when it pulls the tool, until the package renames it or `{key}.cortex.tools` leaves it out.
5. Cortex now writes `agent_tool_call.recorded` entries (one per agent call to a tool registered with Cortex), `virtual_agent.ran` and `concrete_agent.ran` entries. They hold no input, response or argument value. To drop the tool-call entries only, list `RefactorCircus\Cortex\Domains\Tool\Events\AgentToolCallRecordedActionEvent` in `keen.ignore`; to record nothing of Cortex's, set `cortex.audit.enabled` to false.
6. MCP clients that called `list-cortex-history-tool` on Cortex's server now call Keen's history tool for `cortex`, which Keen adds to the same server (see Keen's README). `GET /cortex/history` is unchanged in path, name (`cortex.history.index`) and middleware; Keen serves it. Cortex's history rule is unchanged: guests are refused, the whole history needs `cortex.audit.view`, one record's history needs `view` on it.
7. Existing history is kept: Cortex 2.x already wrote its entries into Keen's tables, so there is no data migration.

### Suite packages

When a suite package moves to Keystone 3.0:

| 2.x | 3.0 |
| --- | --- |
| `$this->registerCortex()` in the provider | Delete. Cortex pulls every package from `PackageRegistry`. |
| `refactor-circus/cortex` in `require` / `suggest` only to reach agents | Remove; keep it in `require-dev` only for `tests/Cortex/CortexTest.php`. |
| `{key}.cortex.{enabled,server,tools,tags}` | Keep as they are; Cortex reads them. Absent section = on. `{key}.cortex.tools` keeps the bare tool names. |
| CortexTest asserting `ToolRegistry::has('{tool}')` for the package's tools | Assert `ToolRegistry::has('{key}__{tool}')`: agents see each package tool as `{key}__{tool}`. |
| Tool names of any length or characters | Keep each `{key}__{tool}` within 64 characters of letters, digits, `_` and `-`; Cortex throws an `InvalidPackageToolNameException` for one that is not. |
| `CortexIntegration::for($package)` | `Cortex::packages()->for($package)` (same `active()`, `serverName()`, `tags()`, `tools()`, `instructions()`, `description()`). |
| `Server::withoutHistory(XServer::TOOLS)` in CortexTest | `XServer::TOOLS` (the history tool is not declared any more; Keen adds it and Cortex offers it while the package audits). |
| Asserting `ToolRegistry::has('list-{key}-history-tool')` is false | Assert Keen's history tool name for the package instead, per Keen's UPGRADE. |
| "agent call records `cortex`" test dispatching `InvokingTool`/`ToolInvoked` | Unchanged; it now passes through Cortex's listener and Keystone's `entered() ?? 'mcp'`. |
| `WithoutCortexTest` asserting `CortexIntegration::active()` is false | Delete the `active()` line; keep the declared instructions/description assertions (true whenever Cortex is not installed). |
| `ConfigShape` checking the `cortex` section | Nothing; Keystone 3.0 no longer checks it. |
