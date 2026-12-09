# Cortex v3: pull suite packages, audit through Keen

Ticket: [Refactor-Circus/Cortex#23](https://github.com/Refactor-Circus/Cortex/issues/23) · Release: **v3.0.0** (major, breaking) · Blocked by: Keystone v3 (`2026-12-09-1718-keystone-v3-keep-only-generic-helpers`), Keen v3

## Goal

Cortex offers every suite package's MCP server and tools to its agents on its own, through Keystone v3's generic hooks, so no package requires Cortex or calls `registerCortex()`. Cortex requires Keen, audits its agent runs and agent tool calls through Keen's audit API, and lets Keen serve its history.

## Acceptance criteria

### Dependencies

1. `composer.json` `require` has `refactor-circus/keystone` `^3.0`, `refactor-circus/keen` `^3.0` and `laravel/ai`; `require-dev` has no `refactor-circus/keen`; `extra.branch-alias.dev-main` is `3.0.x-dev`. `tests/Feature/ComposerTest.php` asserts the suite packages in `require` are exactly `refactor-circus/keen` and `refactor-circus/keystone`. Keen is booted in `tests/TestCase.php` with its migrations.
2. No file under `src/`, `config/` or `tests/` references `RefactorCircus\Keystone\Audit\`, `RefactorCircus\Keystone\Cortex\`, `Keystone\Contracts\UnauditedActionEvent`, `Keystone\Mcp\Tools\ListHistoryTool`, `withoutHistory(`, `registerCortex(`, `loadHistoryRoutes(` or `->authorizeHistory(` on a `Package`; an arch test asserts `RefactorCircus\Cortex` does not use `RefactorCircus\Keystone\Audit` or `RefactorCircus\Keystone\Cortex`.
3. `tests/Feature/Compat/KeenInCiTest.php` is deleted, and no test is skipped on `class_exists()` of a Keen class (the Keen cases in `Compat/MorphAliasesTest.php` and `DeleteMcpInstructionActionTest.php` run unconditionally).

### Pulling suite packages

Tested with a fixture suite package `acme` (registered by a test service provider with `Package::make('acme', ...)->server(AcmeServer::class)`, a server whose `TOOLS` hold at least two tools, one a probe tool answering `Surface::current()` through Keystone's MCP request base), which makes no Cortex call of its own.

4. With `acme.cortex` unset, `McpServerRegistry::get('acme')` is `AcmeServer::class`, and `ToolRegistry::has()` is true for every tool name in `AcmeServer::TOOLS`, each tagged `['acme']`.
5. `acme.cortex.server` renames the registered server (tags default to that name); `acme.cortex.tags` replaces the tags; `acme.cortex.tools` set to a list of tool names registers only those, `null` registers all. Config is read when the registry is first resolved (a test that changes it and calls `forgetInstance()` sees the change).
6. With `acme.cortex.enabled` `false` (also the env-style string `"false"`), the server and its tools are not registered, no published instructions or descriptions are served for it (criteria 11–12), and an agent call to one of its tools neither enters `cortex` nor is audited (criteria 13, 15). A package with no server is ignored.
7. A package registered in `PackageRegistry` after Cortex has booted and after both registries were resolved is registered too (through `PackageRegistry::each()`).
8. A server or tool name already taken through `cortex.mcp.servers`, `cortex.tools` or a runtime `register()` keeps its registration; a package never overwrites it.
9. Cortex's own package: `McpServerRegistry::get('cortex')` stays `CortexServer::class`, and none of `CortexServer::TOOLS` is in `ToolRegistry`. `Cortex::packages()->for('cortex')->tools()` is `[]`.
10. Tools another package adds to `acme`'s server through `McpHooks::tools()` (class strings or instances) are registered for agents like its own, subject to `acme.cortex.tools`; `ToolRegistry::register()` accepts a `Laravel\Mcp\Server\Tool` or `Laravel\Ai\Contracts\Tool` instance as well as a class string, and `get()` returns it (an MCP tool wrapped for agents as class strings are).

### Overrides through Keystone's hooks

11. **Instructions.** After `CreateMcpInstructionVersionAction` publishes content for server `acme`, `(new AcmeServer(new FakeTransporter))->createContext()->instructions` is that content; a drafted (unpublished) version leaves the declared instructions; the same holds for `CortexServer` and server name `cortex`. With `acme.cortex.enabled` off, the declared instructions are served.
12. **Descriptions.** After `CreateToolDescriptionVersionAction` publishes a description for an `acme` tool, the tool's `description()` and `toArray()['description']` and `ToolRegistry::get($name)->description()` all return it; Cortex's own tools are overridden the same way (existing `ToolBaseTest` passes). With `acme.cortex.enabled` off, the declared description is returned. No description callback calls `Tool::description()`.

### Agent tool calls

13. **Surface.** Between `InvokingTool` and `ToolInvoked` (or `ToolFailed`) for a tool registered in `ToolRegistry`, `Surface::entered()` is `cortex`; calling the `acme` probe tool through its MCP request in that window answers `cortex`, and outside it `mcp` (Keystone's `entered() ?? 'mcp'`). After the closing event the surface is what it was before. Nested calls (a sub-agent's tool inside a parent's tool) restore correctly.
14. A laravel/ai tool call for a tool not in `ToolRegistry` neither changes the surface nor records anything. Over three agent tool calls, each registered tool class is resolved at most once to learn its name.

### Auditing through Keen

15. **Tool calls.** For each agent call to a registered tool, `RecordAgentToolCallAction` runs on `ToolInvoked` / `ToolFailed` (while the surface is still `cortex`) and Keen writes one entry with source `cortex`, action `agent_tool_call.recorded`, surface `cortex`, and context `tool` (registered name), `package` (owning package key or null), `invocation_id`, `tool_invocation_id`, `agent` (agent class), `failed` (bool), `error` (exception class, failures only), `duration_ms` and `argument_keys` (sorted list). No argument value appears anywhere in the entry.
16. **Runs.** `VirtualAgentRanActionEvent` and `ConcreteAgentRanActionEvent` implement `RefactorCircus\Keen\Audit\Contracts\Auditable`. Running a virtual agent writes one `virtual_agent.ran` entry whose subject is the agent and whose context has `invocation_id`, `provider`, `model` and token usage when the response carries it; running a concrete agent writes one `concrete_agent.ran` entry with context `agent` (registered name), `invocation_id` and usage. Neither entry contains the input or the response text.
17. **Labels.** Cortex registers `AuditHooks::label()` so entries name `ToolDescriptionModel` by `tool`, `McpInstructionModel` by `server`, `ConcreteAgentOverrideModel` by `agent`, `RedirectDomainModel` by `domain`, and each version model as `"{parent label} v{version}"`.
18. **Off switch.** With `cortex.audit.enabled` false, running agents and agent tool calls work and Keen records no entry with source `cortex`. Listing `AgentToolCallRecordedActionEvent` in `keen.ignore` drops only the tool-call entries.

### History, served by Keen

19. `src/Mcp/Tools/ListCortexHistoryTool.php` is gone and `CortexServer::TOOLS` has 33 entries; `CortexServiceProvider` calls neither `loadHistoryRoutes()` nor `authorizeHistory()`.
20. Route `cortex.history.index` resolves to `/cortex/history` with Cortex's route middleware, and a signed-in caller allowed by the rule below gets Cortex's entries (source `cortex`) from it; Keen's history tool for `cortex` is found by tool search on `CortexServer` and answers the same entries. With `cortex.audit.enabled` off, neither is offered (Keen's behaviour).
21. Cortex registers its history rule with `Keen::authorizeHistory('cortex', ...)` from `boot()`, unchanged in meaning: guests refused; with `cortex.authorization.enabled` off every signed-in user allowed; the whole history needs `cortex.audit.view`; one record's history needs `view` on it, or `viewAny` on its class once it is gone. `CortexAbilitiesTest` and `SuiteConfigTest` assert this through Keen's history check instead of Keystone's `History`.

### Public API, config and docs

22. `Cortex::packages()` returns the `PackageIntegrations` singleton; `PackageIntegrations::for(Package|string $package): PackageIntegration` (unknown key throws a `CortexException`) and `all(): list<PackageIntegration>` (the active ones, in registration order). `PackageIntegration` is `final readonly` with `active(): bool`, `serverName(): string`, `tags(): list<string>`, `tools(): list<class-string<Tool>|Tool>`, `instructions(): ?string` and `description(string $tool): ?string`, matching criteria 4–12.
23. `config/cortex.php` keeps its keys (no new ones); its `audit` banner says Keen is always installed, what is recorded (changes, agent runs, agent tool calls), what is never recorded (inputs, responses, argument values), and that off means no entries and no history. `ConfigShape::assertFollowsSuitePattern('cortex', ...)` passes against Keystone v3.
24. `README.md` gains a "Suite packages" section (the pull, the per-package `{key}.cortex.{enabled,server,tags,tools}` keys and defaults, the `cortex` surface, `Cortex::packages()`), says Cortex requires Keen, documents the audit entries of criteria 15–16 and that `/cortex/history` and the history tool come from Keen; it no longer says history needs Keen installed or names `list-cortex-history-tool`, `registerCortex()` or `loadHistoryRoutes()`. The Boost skill (`resources/boost/skills/cortex-development/SKILL.md`), `AGENTS.md` (Keystone section, `CortexServer` bullet) and `docs/agent/standards/cortex/domains.md` (new `Integration` domain, no `ListCortexHistoryTool`, no `loadHistoryRoutes()`) say the same. `tests/Feature/DocsTest.php` asserts the README and Boost skill points.
25. `openapi.json` and `client/src/schema.d.ts` are regenerated (`composer client:generate`) and `OpenApiTest` passes; `info.version` is `3.0.0`.
26. A new `UPGRADE.md` has "Upgrading to 3.0 from 2.x" for applications and for suite packages, carrying the tables under "Upgrade" below.
27. `CHANGELOG.md` `[Unreleased]` states the release is v3.0.0, with `### Breaking` (Keystone/Keen `^3.0` requirements, pull by default including packages that never called `registerCortex()`, `ListCortexHistoryTool` removed, history served by Keen, new audit entries), `### Added` (`Cortex::packages()`, instance support in `ToolRegistry::register()`, tool-call and run auditing, model labels), and a pointer to `UPGRADE.md`.
28. `composer test` passes: PHPStan, Pint, type coverage at 100% and `vendor/bin/pest` (arch tests included), built against Keystone 3.0 and Keen 3.0.

## Design

### Layout

New domain `src/Domains/Integration/` (registered in `Domains\DomainServiceProvider::$providers`):

- `IntegrationServiceProvider` — `register()`: `singleton(PackageIntegrations::class)`. `boot()`: `PackageRegistry::each(fn (Package $p) => $integrations->add($p))`, then the two `McpHooks` callbacks.
- `Support\PackageIntegration` — the old `CortexIntegration` reads, per `Package`, without `class_exists()`:
  - `active()`: `$package->server !== null && $package->flag('cortex.enabled', true)`.
  - `serverName()`: `{key}.cortex.server` string, else the key. `tags()`: `{key}.cortex.tags` list, else `[serverName()]`.
  - `tools()`: `[]` for key `cortex`; else `Package::tools()` plus `McpHooks::toolsFor($package)`, filtered by `{key}.cortex.tools` (tool names; `null` = all).
  - `instructions()`: when active, `McpInstructionOverrides::for(McpServerRegistry::nameFor($server))`, else null. `description($name)`: when active, `ToolDescriptionOverrides::for($name)`, else null.
- `Services\PackageIntegrations` — singleton list filled by `each()`; `for()`, `all()`; on `add()` it registers into the registries if they are already resolved, and both registries pull from it in their lazy loaders otherwise (after config entries, so config and runtime names win: criterion 8). `Cortex::packages()` returns it.

```php
// IntegrationServiceProvider::boot()
$integrations = $this->app->make(PackageIntegrations::class);
$this->app->make(PackageRegistry::class)->each(fn (Package $package) => $integrations->add($package));

$hooks = $this->app->make(McpHooks::class);
$hooks->instructions(fn (Package $package): ?string => $integrations->for($package)->instructions());
$hooks->description(fn (Tool $tool, Package $package): ?string => $integrations->for($package)->description($tool->name()));
```

`Tool` domain additions:

- `Services\AgentToolCalls` — one listener set for `InvokingTool`, `ToolInvoked`, `ToolFailed`. A call counts when `ToolNameResolver::resolve($event->tool)` is a `ToolRegistry` name (names memoized per registry instance). `InvokingTool` → `Surface::enter('cortex')`; `ToolInvoked`/`ToolFailed` → `RecordAgentToolCallAction` then `Surface::leave()` (in a `finally`). Calls for a disabled package's tool are not counted (the tool is not registered).
- `Actions\RecordAgentToolCallAction` (`handle(RecordAgentToolCallData): void`, no writes, so no transaction; dispatches `AgentToolCallRecordingActionEvent` and `AgentToolCallRecordedActionEvent`). `Data\RecordAgentToolCallData` (`tool`, `package`, `invocationId`, `toolInvocationId`, `agent`, `failed`, `error`, `durationMs`, `argumentKeys`), built with `new` (vouched values).
- `AgentToolCallRecordedActionEvent implements ActionFinishedEvent, Auditable` — `auditSubject()` null, `auditContext()` the Data fields in snake_case. The starting event is a plain `ActionStartingEvent` (no model, so Keen snapshots nothing).
- `ToolRegistry::register(string $name, string|Tool|McpTool $tool, array $tags = [])` — instances stored as given; `get()` wraps an `McpTool` instance in `McpServerTool`; `summaries()`/`all()` report `class` as the instance's class.

Run events: `VirtualAgentRanActionEvent::auditSubject()` → `$this->agent`; `ConcreteAgentRanActionEvent::auditSubject()` → null. `auditContext()` reads `invocationId`, provider/model and usage from `AgentResponse` when present. Context keys are fixed lists, so Keen's property-guessing never picks up `data`/`response`.

`CortexServiceProvider`:

- `definition()`: `Package::make('cortex', __NAMESPACE__)->label('Cortex')->server(CortexServer::class)` (no `authorizeHistory()`).
- `boot()`: drops `loadHistoryRoutes()`; adds `Keen::authorizeHistory('cortex', <the current closure>)` and the `AuditHooks` labels (`$this->app->make(AuditHooks::class)->label(...)`).

`CortexServer::TOOLS` loses `ListCortexHistoryTool`; Keen's history tool arrives inside the `ToolSearch` group through `McpHooks::tools()` (Keystone criterion 10).

### Public API

| Change | |
| --- | --- |
| Added | `Cortex::packages(): PackageIntegrations`; `Domains\Integration\Services\PackageIntegrations::{for,all}`; `Domains\Integration\Support\PackageIntegration::{active,serverName,tags,tools,instructions,description}` |
| Added | `ToolRegistry::register()` accepts a tool instance |
| Added | `Domains\Tool\Actions\RecordAgentToolCallAction`, `Data\RecordAgentToolCallData`, `Events\AgentToolCall{Recording,Recorded}ActionEvent` |
| Changed | `VirtualAgentRanActionEvent`, `ConcreteAgentRanActionEvent` implement Keen's `Auditable` |
| Removed | `Mcp\Tools\ListCortexHistoryTool` (Keen's history tool replaces it; MCP tool name decided by Keen v3) |
| Config read | each package's `{key}.cortex.{enabled,server,tags,tools}` (unchanged keys, now read by Cortex) |

### Building before the tags

Until Keystone 3.0.0 and Keen 3.0.0 are tagged, the job worktree uses a hand-written, gitignored `composer.local.json`: path repositories to `../Keystone--2026-12-09-1718-keystone-v3-keep-only-generic-helpers` and the Keen v3 job worktree, each with `"options": {"versions": {"refactor-circus/<pkg>": "3.0.x-dev"}}`, installed with `COMPOSER=composer.local.json composer update`. Do not run `composer local:install`, which regenerates the file against the sibling main checkouts. The committed `composer.json` carries `^3.0` (CI is red until both are tagged; noted in the PR).

### Upgrade

`UPGRADE.md` → "Upgrading to 3.0 from 2.x".

Applications:

1. `composer require refactor-circus/cortex:^3.0` (brings Keystone 3.0 and Keen 3.0); run Keen's migrations if Keen was not installed.
2. Every suite package with an MCP server is now offered to agents unless its `{key}.cortex.enabled` is false (`{KEY}_CORTEX_ENABLED=false`), including packages that never called `registerCortex()` (e.g. Troupe).
3. Cortex now writes `agent_tool_call.recorded`, `virtual_agent.ran` and `concrete_agent.ran` entries; drop them with `keen.ignore` or `cortex.audit.enabled`.
4. MCP clients that called `list-cortex-history-tool` call Keen's history tool for `cortex`; `GET /cortex/history` is unchanged in path, name and middleware.

Suite packages (when they move to Keystone 3.0):

| 2.x | 3.0 |
| --- | --- |
| `$this->registerCortex()` in the provider | Delete. Cortex pulls every package from `PackageRegistry`. |
| `refactor-circus/cortex` in `require` / `suggest` only to reach agents | Remove; keep it in `require-dev` only for `tests/Cortex/CortexTest.php`. |
| `{key}.cortex.{enabled,server,tools,tags}` | Keep as they are; Cortex reads them. Absent section = on. |
| `CortexIntegration::for($package)` | `Cortex::packages()->for($package)` (same `active()`, `serverName()`, `tags()`, `tools()`, `instructions()`, `description()`). |
| `Server::withoutHistory(XServer::TOOLS)` in CortexTest | `XServer::TOOLS` (the history tool is not declared any more; Keen adds it and Cortex offers it while the package audits). |
| Asserting `ToolRegistry::has('list-{key}-history-tool')` is false | Assert Keen's history tool name for the package instead, per Keen's UPGRADE. |
| "agent call records `cortex`" test dispatching `InvokingTool`/`ToolInvoked` | Unchanged; it now passes through Cortex's listener and Keystone's `entered() ?? 'mcp'`. |
| `WithoutCortexTest` asserting `CortexIntegration::active()` is false | Delete the `active()` line; keep the declared instructions/description assertions (true whenever Cortex is not installed). |
| `ConfigShape` checking the `cortex` section | Nothing; Keystone 3.0 no longer checks it. |

### Standards

- `architecture/dependencies`: Keen in `require` and no `class_exists()` checks depart from the current text ("an optional integration is never in `require`"; "guard with `class_exists()`/`active()`"), following the rewrite (shaping D6). Record a row in `docs/agent/standards-feedback.md`.
- `architecture/domain-modules` / local `cortex/domains`: new `Integration` domain; update the local standard.
- `actions/actions-events`: `RecordAgentToolCallAction` writes nothing, so it has no transaction; check the arch rule "actions write inside a transaction" accepts that (List/Show actions already do) or record the departure.

## Out of scope

- Keystone v3 and Keen v3 (their own specs), including Keen's history route, tool, tool name and `authorizeHistory()` API.
- Migrating Foundry, Guardian, Impex, Keen, PennantPlus, Polycart, RingMaster, Roster, Showroom, Troupe, Atrium, Spotlight or their tests.
- Tool overrides (`McpToolOverrides`) for package servers that do not extend Cortex's `Support\Server` (unchanged: none today).
- Removing the `ConcreteServer/shims.php` pre-rename aliases ("until the next major"); a separate change.
- Auditing failed agent runs (no `*Ran` event fires); see open questions.
- Tagging or publishing v3.0.0.

## Risks and open questions

- **Packages offered by default.** Packages that never called `registerCortex()` (Troupe today) become available to agents on upgrade. Mitigated by the per-package switch and the CHANGELOG/UPGRADE note.
- **Unbalanced surface.** If laravel/ai throws without firing `ToolFailed`, `cortex` stays entered for the rest of the request (same risk as today). `Surface` is scoped, so it ends with the request/job.
- **Audit volume.** One entry per agent tool call; long agent loops write many rows. Mitigated by `keen.ignore`/`cortex.audit.enabled`.
- **Keen v3 not final.** Criteria 18–21 depend on Keen's route name `cortex.history.index`, its per-package tool and `Keen::authorizeHistory()`; adjust names when Keen's spec is approved.
- **CI is red** until Keystone 3.0.0 and Keen 3.0.0 are tagged.
- **Open design questions** (for `/ring-master-spec-review`):
  1. Where the per-package switch lives: each package's `{key}.cortex.*` (chosen, S1; no consumer config change), a `cortex.packages.{key}.*` map in Cortex's config (one place for the host, but every package's section becomes dead), or both with Cortex's map winning.
  2. Default for a package with no `cortex` section: on (chosen; matches `flag('cortex.enabled', true)` today) or off (opt-in, safer: only packages that ship a `cortex` section are pulled).
  3. Which agent tool calls enter `cortex` and are audited: tools in `ToolRegistry` (chosen, S3), every laravel/ai tool call in the app, or only calls made during a Cortex run action.
  4. Offer hook-added tools (e.g. Keen's history tool) to agents: yes, via instance support in `ToolRegistry` (chosen, S4), or only declared `TOOLS` (no `ToolRegistry` change; agents lose package history, which they have today).
  5. Tool-call audit volume control: `keen.ignore` only (chosen, S7) or a new `cortex.audit.tool_calls` switch.
  6. Audit failed runs: no (chosen; out of scope) or add `VirtualAgentRunFailedActionEvent`/`ConcreteAgentRunFailedActionEvent` recorded from the run actions.
  7. Where the pull lives: a new `Integration` domain (chosen, S2) or the `ConcreteServer`/`Tool` domains plus top-level `Support\`.
  8. `/cortex/history` in `openapi.json`: keep it documented from Keen's controller (route is still `cortex.*`; chosen by default since the export filters on the name) or exclude it from Cortex's export as Keen's surface.
