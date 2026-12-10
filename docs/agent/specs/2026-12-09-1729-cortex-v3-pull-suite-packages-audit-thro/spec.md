# Cortex v3: pull suite packages, audit through Keen

Ticket: [Refactor-Circus/Cortex#23](https://github.com/Refactor-Circus/Cortex/issues/23) · Release: **v3.0.0** (major, breaking) · Blocked by: Keystone v3 (`2026-12-09-1718-keystone-v3-keep-only-generic-helpers`), Keen v3

## Goal

Cortex offers every suite package's MCP server and tools to its agents on its own, through Keystone v3's generic hooks, so no package requires Cortex or calls `registerCortex()`. Cortex requires Keen, audits its agent runs and agent tool calls through Keen's audit API, and lets Keen serve its history.

## Acceptance criteria

### Dependencies

1. `composer.json` `require` has `refactor-circus/keystone` `^3.0`, `refactor-circus/keen` `^3.0` and `laravel/ai`; `require-dev` has no `refactor-circus/keen`; `extra.branch-alias.dev-main` is `3.0.x-dev`. `tests/Feature/ComposerTest.php` asserts the suite packages in `require` are exactly `refactor-circus/keen` and `refactor-circus/keystone`. Keen is booted in `tests/TestCase.php` with its migrations.
2. No file under `src/`, `config/` or `tests/` references `RefactorCircus\Keystone\Audit\`, `RefactorCircus\Keystone\Cortex\`, `Keystone\Contracts\UnauditedActionEvent`, `Keystone\Mcp\Tools\ListHistoryTool`, `withoutHistory(`, `registerCortex(`, `loadHistoryRoutes(` or `->authorizeHistory(` on a `Package`; an arch test asserts `RefactorCircus\Cortex` does not use `RefactorCircus\Keystone\Audit` or `RefactorCircus\Keystone\Cortex`.
3. `tests/Feature/Compat/KeenInCiTest.php` is deleted, and no test is skipped on `class_exists()` of a Keen class (the Keen cases in `Compat/MorphAliasesTest.php` and `DeleteMcpInstructionActionTest.php` run unconditionally). `tests/Arch/NoLegacyReferencesTest.php` scans `src/`, `config/` and `tests/` for the forbidden strings of criterion 2 and for `class_exists(` guarding a skip, and fails on any hit.

### Pulling suite packages

Tested with a fixture suite package `acme` (registered by a test service provider with `Package::make('acme', ...)->server(AcmeServer::class)`, a server whose `TOOLS` hold at least two tools, one a probe tool answering `Surface::current()` through Keystone's MCP request base), which makes no Cortex call of its own.

4. With `acme.cortex` unset, `McpServerRegistry::get('acme')` is `AcmeServer::class`, and `ToolRegistry::has()` is true for every tool name in `AcmeServer::TOOLS`, each tagged `['acme']`.
5. `acme.cortex.server` renames the registered server (tags default to that name); `acme.cortex.tags` replaces the tags; `acme.cortex.tools` set to a list of tool names registers only those, `null` registers all; an unknown tool name in the list is ignored, `[]` registers no tool (the server is still registered), and a value that is not a list of strings is treated as `null`. Config is read when the registry is first resolved (a test that changes it and calls `forgetInstance()` sees the change).
6. With `acme.cortex.enabled` `false` (also the env-style string `"false"`), the server and its tools are not registered, no published instructions or descriptions are served for it (criteria 11–12), and an agent call to one of its tools neither enters `cortex` nor is audited (criteria 13, 15). A package with no server is ignored.
7. A package registered in `PackageRegistry` after Cortex has booted and after both registries were resolved is registered too (through `PackageRegistry::each()`). `add()` is idempotent per package key: adding the same key twice registers each server and tool once.
8. A server or tool name already taken through `cortex.mcp.servers`, `cortex.tools` or a runtime `register()` keeps its registration; a package never overwrites it. The skipped registration is reported by `Cortex::packages()->skipped()` (a list of `kind` `server`|`tool`, `name`, `package`) and as a `Log::warning`. Description overrides stay keyed by tool name: with two packages exposing the same tool name, only the registration that won is served, so one package's published description never reaches the other package's tool (tested with a collision between two fixture packages).
9. Cortex's own package: `McpServerRegistry::get('cortex')` stays `CortexServer::class`, and none of `CortexServer::TOOLS` is in `ToolRegistry`. `Cortex::packages()->for('cortex')->tools()` is `[]`.
10. Tools another package adds to `acme`'s server through `McpHooks::tools()` (class strings or instances) are registered for agents like its own, subject to `acme.cortex.tools`, including tools a hook adds after both registries were resolved (the registries re-read `McpHooks::toolsFor()` for each pulled package on access, so provider boot order does not matter; tested with a hook registered after resolution). `ToolRegistry::register()` accepts a `Laravel\Mcp\Server\Tool` or `Laravel\Ai\Contracts\Tool` instance as well as a class string; `get()` returns a `Laravel\Ai\Contracts\Tool`: the stored instance as given, or for an MCP tool instance a `McpServerTool` wrapping it (as for class strings).

### Overrides through Keystone's hooks

11. **Instructions.** After `CreateMcpInstructionVersionAction` publishes content for server `acme`, `(new AcmeServer(new FakeTransporter))->createContext()->instructions` is that content; a drafted (unpublished) version leaves the declared instructions; the same holds for `CortexServer` and server name `cortex`. With `acme.cortex.enabled` off, the declared instructions are served. The hook callbacks never throw: for a package never `add()`ed (or never in `PackageRegistry`) they return `null`, so the declared instructions and description are served (tested by invoking both hooks with such a package).
12. **Descriptions.** After `CreateToolDescriptionVersionAction` publishes a description for an `acme` tool, the tool's `description()` and `toArray()['description']` and `ToolRegistry::get($name)->description()` all return it; Cortex's own tools are overridden the same way (existing `ToolBaseTest` passes). With `acme.cortex.enabled` off, the declared description is returned. No description callback calls `Tool::description()`: a test resolves a tool's description with a published override and finishes without recursion, and the description equals the override.

### Agent tool calls

13. **Surface.** Between `InvokingTool` and `ToolInvoked` (or `ToolFailed`) for a tool registered in `ToolRegistry`, `Surface::entered()` is `cortex`; calling the `acme` probe tool through its MCP request in that window answers `cortex`, and outside it `mcp` (Keystone's `entered() ?? 'mcp'`). After the closing event the surface is what it was before. The listener keeps the frames it pushed, keyed by `tool_invocation_id`, and calls `Surface::leave()` only for a frame it entered. Tests: (a) nested sequence: parent `InvokingTool` (surface `cortex`), child `InvokingTool`, child `ToolInvoked` (surface still `cortex`), parent `ToolInvoked` (surface as before the parent); (b) a closing event with no matching `InvokingTool` seen by the listener, or for a tool name not in `ToolRegistry`, leaves the surface untouched; (c) the surface is restored when `RecordAgentToolCallAction` or Keen throws on the closing event (the exception propagates). What happens when `InvokingTool` has no closing event at all is an open question (see Risks).
14. A laravel/ai tool call for a tool not in `ToolRegistry` neither changes the surface nor records anything. A pulled `acme` tool with a policy or ability check that denies a guest or an unauthorised user is denied the same way when invoked through an agent call (fixture test with a guest and a user without the ability) as over MCP; the UPGRADE risk list says so. The name memoization (Design) is checked with a counting tool class (its constructor increments a counter): over three agent tool calls it is resolved once; after `ToolRegistry::forgetInstance()` it is resolved again.

### Auditing through Keen

15. **Tool calls.** For each agent call to a registered tool, `RecordAgentToolCallAction` runs on `ToolInvoked` / `ToolFailed` (while the surface is still `cortex`) and Keen writes one entry with source `cortex`, action `agent_tool_call.recorded`, surface `cortex`, and context `tool` (registered name), `package` (owning package key or null), `invocation_id`, `tool_invocation_id`, `agent` (agent class), `failed` (bool), `error` (exception class, failures only), `duration_ms` and `argument_keys` (sorted list). No argument value appears anywhere in the entry. Tests assert `duration_ms` is an int >= 0, `invocation_id` and `tool_invocation_id` equal the event's ids, and that a sentinel string passed as an argument value appears nowhere in the serialized entry.
16. **Runs.** `VirtualAgentRanActionEvent` and `ConcreteAgentRanActionEvent` implement `RefactorCircus\Keen\Audit\Contracts\Auditable`. Running a virtual agent writes one `virtual_agent.ran` entry whose subject is the agent and whose context has `invocation_id`, `provider`, `model` (each `null` when the response lacks it) and token usage (exact keys and types are an open question, and so is the shape when the response carries no usage); running a concrete agent writes one `concrete_agent.ran` entry with context `agent` (registered name), `invocation_id` and usage. Neither entry contains the input or the response text.
17. **Labels.** Cortex registers `AuditHooks::label()` so entries name `ToolDescriptionModel` by `tool`, `McpInstructionModel` by `server`, `ConcreteAgentOverrideModel` by `agent`, `RedirectDomainModel` by `domain`, and each version model as `"{parent label} v{version}"`; for example a `ToolDescriptionModel` named `list-x-tool` is labelled `list-x-tool`, and its version 3 `list-x-tool v3`. One test per model, exercising the action that writes it.
18. **Off switch.** With `cortex.audit.enabled` false, running agents and agent tool calls work and Keen records no entry with source `cortex`. Listing `AgentToolCallRecordedActionEvent` in `keen.ignore` drops only the tool-call entries.

### History, served by Keen

Criteria 19-21 are pending Keen's approved spec. They assert only through Keen's public surface and rely on these Keen v3 names, listed here once: route `cortex.history.index`, Keen's per-package history tool, `Keen::authorizeHistory()` (the only name fixed in shape.md) and `keen.ignore`. Re-check and reword them to Keen's final names before implementation. Until then the checks Cortex owns are the `Keen::authorizeHistory('cortex', ...)` registration and its closure outcomes, source `cortex` on entries, and `cortex.audit.enabled` off producing no entries; route and tool-name checks belong to Keen's tests.

19. `src/Mcp/Tools/ListCortexHistoryTool.php` is gone and `CortexServer::TOOLS` has 33 entries; `CortexServiceProvider` calls neither `loadHistoryRoutes()` nor `authorizeHistory()`.
20. Route `cortex.history.index` resolves to `/cortex/history` with Cortex's route middleware, and a signed-in caller allowed by the rule below gets Cortex's entries (source `cortex`) from it; Keen's history tool for `cortex` is found by tool search on `CortexServer` and answers the same entries. With `cortex.audit.enabled` off, neither is offered (Keen's behaviour).
21. Cortex registers its history rule with `Keen::authorizeHistory('cortex', ...)` from `boot()`, unchanged in meaning: guests refused; with `cortex.authorization.enabled` off every signed-in user allowed; the whole history needs `cortex.audit.view`; one record's history needs `view` on it, or `viewAny` on its class once it is gone. `CortexAbilitiesTest` and `SuiteConfigTest` assert this through Keen's history check instead of Keystone's `History`.

### Public API, config and docs

22. `Cortex::packages()` returns the `PackageIntegrations` singleton; `PackageIntegrations::for(Package|string $package): PackageIntegration` (unknown key throws a `CortexException`) and `all(): list<PackageIntegration>` (the active ones, in registration order). `PackageIntegration` is `final readonly` with `active(): bool`, `serverName(): string`, `tags(): list<string>`, `tools(): list<class-string<Tool>|Tool>`, `instructions(): ?string` and `description(string $tool): ?string`, with these returns (`for()` on an unknown key throws a `CortexException`):

    | State | `active()` | `serverName()` | `tags()` | `tools()` | `instructions()` | `description($tool)` |
    | --- | --- | --- | --- | --- | --- | --- |
    | no server | false | key | `[key]` | `[]` | null | null |
    | `cortex.enabled` false (or `"false"`) | false | key | `[key]` | `[]` | null | null |
    | defaults | true | key | `[key]` | all tools | published override or null | published override or null for an owned tool |
    | `cortex.server` `x` | true | `x` | `['x']` | all | as above | as above |
    | `cortex.tags` `['t']` | true | key | `['t']` | all | as above | as above |
    | `cortex.tools` `['a']` | true | key | `[key]` | only `a` | as above | as above |
    | key `cortex` | true | `cortex` | `['cortex']` | `[]` | published override or null | override for Cortex's own tool |

    `description($tool)` is null for a tool name the package does not own, and null when no override is published.
23. `config/cortex.php` keeps its keys (no new ones); its `audit` banner says Keen is always installed, what is recorded (changes, agent runs, agent tool calls), what is never recorded (inputs, responses, argument values), and that off means no entries and no history. `ConfigShape::assertFollowsSuitePattern('cortex', ...)` passes against Keystone v3.
24. `README.md` gains a "Suite packages" section (the pull, the per-package `{key}.cortex.{enabled,server,tags,tools}` keys and defaults, the `cortex` surface, `Cortex::packages()`), says Cortex requires Keen, documents the audit entries of criteria 15–16 and that `/cortex/history` and the history tool come from Keen; it no longer says history needs Keen installed or names `list-cortex-history-tool`, `registerCortex()` or `loadHistoryRoutes()`. The Boost skill (`resources/boost/skills/cortex-development/SKILL.md`), `AGENTS.md` (Keystone section, `CortexServer` bullet) and `docs/agent/standards/cortex/domains.md` (new `Integration` domain, no `ListCortexHistoryTool`, no `loadHistoryRoutes()`) say the same. `tests/Feature/DocsTest.php` asserts required phrases in the README, Boost skill, `AGENTS.md`, `domains.md` (the `Integration` domain), the `config/cortex.php` `audit` banner, `UPGRADE.md` (its headings and tables) and `CHANGELOG.md` (`[Unreleased]` has `### Breaking` and `### Added`), and that `registerCortex()`, `list-cortex-history-tool` and `loadHistoryRoutes()` are absent from the README.
25. `openapi.json` and `client/src/schema.d.ts` are regenerated (`composer client:generate`) and `OpenApiTest` passes; `info.version` is `3.0.0`.
26. A new `UPGRADE.md` has "Upgrading to 3.0 from 2.x" for applications and for suite packages, carrying the tables under "Upgrade" below.
27. `CHANGELOG.md` `[Unreleased]` states the release is v3.0.0, with `### Breaking` (run Keen's migrations before the first agent run, Keystone/Keen `^3.0` requirements, pull by default including packages that never called `registerCortex()`, `ListCortexHistoryTool` removed, history served by Keen, new audit entries), `### Added` (`Cortex::packages()`, instance support in `ToolRegistry::register()`, tool-call and run auditing, model labels), and a pointer to `UPGRADE.md`.
28. `composer test` passes: PHPStan, Pint, type coverage at 100% and `vendor/bin/pest` (arch tests included), built against Keystone 3.0 and Keen 3.0.

## Design

### Layout

New domain `src/Domains/Integration/` (registered in `Domains\DomainServiceProvider::$providers`):

- `IntegrationServiceProvider` — `register()`: `singleton(PackageIntegrations::class)`. `boot()`: `PackageRegistry::each(fn (Package $p) => $integrations->add($p))`, then the two `McpHooks` callbacks, which use the non-throwing internal `PackageIntegrations::find(Package|string): ?PackageIntegration`; the public `for()` keeps throwing.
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
$hooks->instructions(fn (Package $package): ?string => $integrations->find($package)?->instructions());
$hooks->description(fn (Tool $tool, Package $package): ?string => $integrations->find($package)?->description($tool->name()));
```

`Tool` domain additions:

- `Services\AgentToolCalls` — one listener set for `InvokingTool`, `ToolInvoked`, `ToolFailed`. A call counts when `ToolNameResolver::resolve($event->tool)` is a `ToolRegistry` name (names memoized per registry instance, so each registered tool class is resolved once). `InvokingTool` → `Surface::enter('cortex')`; `ToolInvoked`/`ToolFailed` → `RecordAgentToolCallAction` then `Surface::leave()` (in a `finally`). Calls for a disabled package's tool are not counted (the tool is not registered).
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
| Added | `Cortex::packages(): PackageIntegrations`; `Domains\Integration\Services\PackageIntegrations::{for,all,skipped}`; `Domains\Integration\Support\PackageIntegration::{active,serverName,tags,tools,instructions,description}` |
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

1. `composer require refactor-circus/cortex:^3.0` (brings Keystone 3.0 and Keen 3.0).
2. **Run Keen's migrations** before the first agent run or agent tool call: Cortex now writes audit entries by default, and without Keen's tables those writes fail (the chosen behaviour on failure is an open question).
3. Every suite package with an MCP server is now offered to agents unless its `{key}.cortex.enabled` is false (`{KEY}_CORTEX_ENABLED=false`), including packages that never called `registerCortex()` (e.g. Troupe).
4. Cortex now writes `agent_tool_call.recorded`, `virtual_agent.ran` and `concrete_agent.ran` entries; drop them with `keen.ignore` or `cortex.audit.enabled`.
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
- Auditing failed agent runs (decided, D-006).
- Tagging or publishing v3.0.0.

## Risks and open questions

- **Packages offered by default.** Packages that never called `registerCortex()` (Troupe today) become available to agents on upgrade. Mitigated by the per-package switch and the CHANGELOG/UPGRADE note.
- **Unbalanced surface.** If laravel/ai throws without firing `ToolFailed`, `cortex` stays entered for the rest of the request (same risk as today). `Surface` is scoped, so it ends with the request/job.
- **Audit volume.** One entry per agent tool call; long agent loops write many rows. Mitigated by `keen.ignore`/`cortex.audit.enabled`.
- **Keen v3 not final.** Criteria 18–21 depend on Keen's route name `cortex.history.index`, its per-package tool and `Keen::authorizeHistory()`; adjust names when Keen's spec is approved.
- **CI is red** until Keystone 3.0.0 and Keen 3.0.0 are tagged.
- **Settled design questions.** The former design questions are decided in `decisions.md` D-001 to D-008 (default D-001, switch location D-002, audited calls D-003, hook-added tools D-004, volume control D-005, failed runs D-006, `Integration` domain D-007, openapi D-008); they are not open.
- **Still open (spec-review):** behaviour when Keen fails to write a Cortex audit entry (missing table, outage); what happens to pre-3.0 audit/history rows; exact token-usage context keys in the run entries; how the surface is restored when `InvokingTool` has no closing event.


## Addendum 2026-12-09: spec review decisions (D-009, D-010, D-011, D-012)

- Audit write failures (tool calls and runs) are `report()`ed and swallowed; the run or tool call result is unaffected. Tested with a throwing `AuditTrail`.
- Surface frames are tracked by `tool_invocation_id`; `leave()` only for frames Cortex entered, in a `finally`; a close event with no matching open frame is ignored; a stale frame is dropped on the next `InvokingTool`. Tested for unbalanced, unmatched and throwing cases.
- Run entries carry flat `prompt_tokens`, `completion_tokens`, and `cache_read_tokens` / `reasoning_tokens` when the response reports them.
- The McpHooks callbacks never throw for an unknown package: they use a non-throwing lookup and fall back to the declared instructions and description.
- UPGRADE.md: existing history is kept (v2 entries are already in Keen's tables); no data migration.

## Addendum 2026-12-09: namespaced package tools (D-014)

34. Every tool Cortex pulls from a suite package is registered in the ToolRegistry as `{key}__{tool}` (at most 64 characters, only letters, digits, `_` and `-`); two packages offering the same tool name are both registered and neither is skipped. Directly registered and Cortex's own tools keep their names. `{key}.cortex.tools`, published overrides and `Cortex::packages()` accept the package's bare tool names. README and UPGRADE.md document the agent-facing names. Tested with two fixture packages sharing a tool name.
