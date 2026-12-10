# Upgrade Guide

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
