# Build: Cortex v3: pull suite packages, audit through Keen

## Group 1

Build on Keystone v3 and Keen v3, drop the legacy integration (criteria 1, 2, 3, 19, 20, 21).

### Files

- `composer.json`: `require` gets `refactor-circus/keen` `^3.0` and `refactor-circus/keystone` `^3.0`; Keen leaves `require-dev`; `branch-alias.dev-main` is `3.0.x-dev`.
- `composer.local.json` (gitignored, not committed): a copy of `composer.json` with `minimum-stability: dev` and path repositories, listed first, to the Keystone and Keen v3 job worktrees (`3.0.x-dev`). Installed with `COMPOSER=composer.local.json composer update`; `vendor/refactor-circus/{keystone,keen}` are symlinks to those worktrees.
- `phpunit.xml.dist`: `tests/Arch` joins the `Arch` testsuite.
- `src/CortexServiceProvider.php`: `definition()` no longer calls `authorizeHistory()`; `boot()` no longer calls `loadHistoryRoutes()` and registers the same history rule through `Keen::authorizeHistory('cortex', ...)` (private `registerHistoryRule()`); docblock no longer mentions `registerCortex()`.
- `src/Mcp/CortexServer.php`: `ListCortexHistoryTool` removed from `TOOLS` (33 left).
- `src/Mcp/Tools/ListCortexHistoryTool.php`: deleted.
- `tests/TestCase.php`: boots `KeenServiceProvider` and loads Keen's migrations (path from the installed provider class).
- `tests/ArchTest.php`: `RefactorCircus\Cortex` uses neither `RefactorCircus\Keystone\Audit` nor `RefactorCircus\Keystone\Cortex`.
- `tests/Arch/NoLegacyReferencesTest.php` (new): scans `src/`, `config/`, `tests/` (not itself) for the criterion 2 strings and for a test skipped on `class_exists()`, and checks the detector on sample sources.
- `tests/Feature/ComposerTest.php`: Keen and Keystone `^3.0` plus `laravel/ai` in `require`, exactly those two suite packages, no Keen in `require-dev`, branch alias `3.0.x-dev`.
- `tests/Feature/HistoryTest.php`: rewritten for Keen's history (criteria 19-21).
- `tests/Feature/CortexAbilitiesTest.php`, `tests/Feature/SuiteConfigTest.php`: Keen's `Audit\History` replaces Keystone's; new cases for a gone record (`viewAny`) and for `Keen::decidesHistory()` / `Keen::allowsHistory()`.
- `tests/Feature/Compat/KeenInCiTest.php`: deleted.
- `tests/Feature/Compat/MorphAliasesTest.php`, `tests/Feature/DeleteMcpInstructionActionTest.php`: Keen cases run unconditionally (no `class_exists()` skip, no per-test Keen boot).
- `tests/Feature/Mcp/OutputSchemaTest.php` (outside the group's list): structured-tool count 30 → 29, because the history tool is gone.
- `docs/agent/standards-feedback.md`: row for Keen in `require` and no `class_exists()` guards (`architecture/dependencies`, shaping D6).

### Tests

- The group's files (`tests/Arch`, `ArchTest`, `HistoryTest`, `CortexAbilitiesTest`, `SuiteConfigTest`, `ComposerTest`, `MorphAliasesTest`, `DeleteMcpInstructionActionTest`, `OutputSchemaTest`): 125 passed.
- `composer lint:check`: passed. `composer analyse`: passed (0 errors).
- `composer test:unit`: 787 of 790 passed. The 3 failures belong to later groups:
  - `ServerBaseTest` "serves the published override in the server context" and `ToolBaseTest` "applies overrides to the package management tools": Keystone v3 dropped the `CortexIntegration` lookup in `Mcp\Server`/`Mcp\Tool`, so Cortex's own instruction and description overrides come back with group 2's `McpHooks` callbacks (criteria 11, 12).
  - `OpenApiTest` "matches a fresh export of the workbench": `openapi.json` is regenerated in group 4 (criterion 25). The fresh export also degrades several collection responses to "Array of items" and drops the `AgentReferenceResource`, `McpServerResource` and `ToolResource` schemas; group 4 should check why before it commits the regenerated file.

### Deviations

- Touched `tests/Feature/Mcp/OutputSchemaTest.php`, which is not in the group's file list, to update a count that removing the history tool changed.
- `HistoryTest` checks the provider source with regexes (`/loadHistoryRoutes\s*\(/`, `/->\s*authorizeHistory\s*\(/`), so the test file does not itself contain the strings the legacy scan forbids.
- Task 1.7 is not ticked: the suite is not fully green until groups 2 and 4 land.

## Group 2

Pull suite packages and serve their overrides (criteria 4-12, 22).

### Files

- `src/Domains/Integration/IntegrationServiceProvider.php` (new): binds the `PackageIntegrations` singleton; `boot()` adds every package through `PackageRegistry::each()`, then registers the `McpHooks` instructions and description callbacks through the non-throwing `find()`.
- `src/Domains/Integration/Support/PackageIntegration.php` (new, `final readonly`): `active()`, `serverName()`, `tags()`, `tools()`, `instructions()`, `description()` from `{key}.cortex.*`, without `class_exists()`. A tool is "owned" when it is on the package's server (declared `TOOLS` plus `McpHooks::toolsFor()`, unfiltered); `description()` is null for an unowned tool and for one whose name another registration won in `ToolRegistry`. A hook or tool that throws while being named is reported and left out.
- `src/Domains/Integration/Services/PackageIntegrations.php` (new): `add()` (idempotent per key), `for()` (throws), `find()` (`@internal`), `all()` (active, in registration order), `skipped()`; `@internal` `registerServers()` / `registerTools()` (called by the registries' loaders), `lost()` and `toolName()` (memoized per class). A skip is recorded once per registry instance and logged once with `Log::warning` (context `kind`, `name`, `package`). Cortex's own key is never pulled: its server is built in and `tools()` is `[]`.
- `src/Domains/Integration/Exceptions/PackageNotFoundException.php` (new, 404): thrown by `for()` for an unknown key.
- `src/Domains/DomainServiceProvider.php`: registers `IntegrationServiceProvider`.
- `src/Domains/ConcreteServer/Services/McpServerRegistry.php`: every read (`has`, `get`, `nameFor`, `names`, `all`, ...) loads the built-in server and config once, then pulls packages not yet pulled into this instance; `register()` loads config only, so a runtime name registered before the first read wins and the package's is reported as skipped.
- `src/Domains/Tool/Services/ToolRegistry.php`: same loader shape; the pull runs on every read, so tools hooked on after resolution are registered (criterion 10). `register(string $name, string|Tool|McpTool $tool, array $tags = [])` keeps instances as given; `get()` returns an AI instance as given and wraps an MCP instance in `McpServerTool`; `summaries()`/`all()`/namespace tags use the instance's class.
- `src/Cortex.php`, `src/Facades/Cortex.php`: `packages(): PackageIntegrations` and its `@method` line.
- Fixtures: `tests/Fixtures/Acme/` (`AcmeServiceProvider`, `AcmeServer` with `ProbeAcmeTool`/`ProbeAcmeRequest`, `EchoAcmeTool`, `GatedAcmeTool` checking `acme.gated.use` through Keystone's `Authorizer`), `tests/Fixtures/Beta/` (`BetaServer` with its own `EchoAcmeTool`), `tests/Fixtures/Hooked/HookedAcmeTool.php` (name settable per instance).
- Tests: `tests/Feature/Integration/{PullPackagesTest,PackageIntegrationTest,IntegrationOverridesTest}.php` (new), `tests/Feature/ToolRegistryTest.php` (instance registration).
- `tests/TestCase.php` (outside the group's list): sets `keen.cortex.enabled` false, see Deviations.

### Tests

- `composer test:unit`: 849 of 850 passed. The one failure is `OpenApiTest` "matches a fresh export of the workbench", left for group 4 (D-013). `ServerBaseTest` and `ToolBaseTest` pass again.
- `composer analyse`: passed (0 errors). `composer lint:check`: passed. `composer test:types`: 100%.

### Deviations

- `tests/TestCase.php` is not in the group's list. Keen defines a server (`KeenServer`), so Cortex now pulls Keen's four audit tools into every test's `ToolRegistry` and Keen's server into `McpServerRegistry`, which broke existing exact-list assertions (`ToolRegistryTest`, `PerformanceTest` and others). The base test case turns Keen's pull off with `keen.cortex.enabled = false`; the integration tests use the `acme`/`beta` fixtures and also set `keen.history.mcp` false where they count Acme's own tools.
- Task 2.2 suggested "a `CortexException` factory for an unknown package". `CortexException` is abstract and cannot build itself, so `for()` throws a new `Domains\Integration\Exceptions\PackageNotFoundException` (a `CortexException`, same pattern as `ToolNotFoundException::forName()`). `src/Exceptions/CortexException.php` is unchanged.
- `add()` does not register directly: when a registry has already been pulled into, `add()` triggers a read on it, and the read does the registration. The result is the same as the Design text (a package added after resolution is registered), and the skip logic lives in one place.
- Known limitation, not covered by this group: `ServerToolResolver::registeredTool()` (ConcreteServer) rebuilds a registered tool from its class. A concrete server's tool override that names an instance-registered tool whose constructor needs arguments (Keen's `ListHistoryTool`) reports that entry as failed and skips it.

## Group 3 (salvaged)

Agent tool calls and auditing through Keen (criteria 13-18).

### What I found

No index lock and no merge or rebase in progress. The working tree was clean: the first build agent left no group 3 work behind, committed or uncommitted. I built the whole group from scratch.

### Files

- `src/Domains/Tool/Data/RecordAgentToolCallData.php` (new, `final readonly`, with `rules()`): `tool`, `package`, `invocationId`, `toolInvocationId`, `agent`, `failed`, `error`, `durationMs`, `argumentKeys`. Built with `new` from vouched values.
- `src/Domains/Tool/Actions/RecordAgentToolCallAction.php` (new): `handle(RecordAgentToolCallData): void` dispatches the event pair and nothing else. It writes nothing, so it has no transaction, and the arch rule "actions write inside a transaction" accepts it (no standards-feedback row needed).
- `src/Domains/Tool/Events/AgentToolCallRecordingActionEvent.php` (new): a plain `ActionStartingEvent`.
- `src/Domains/Tool/Events/AgentToolCallRecordedActionEvent.php` (new): `ActionFinishedEvent, Auditable`. `auditSubject()` is null. `auditContext()` holds the Data fields in snake_case, with `error` only on failures.
- `src/Domains/Tool/Services/AgentToolCalls.php` (new, singleton): listens for `InvokingTool`, `ToolInvoked` and `ToolFailed`.
  - A call counts when the agent-facing name (`ToolNameResolver`) stands for a `ToolRegistry` registration. Each registration is built once per registry instance to learn that name, and its owning package is found through `PackageIntegrations`.
  - Frames are keyed by `tool_invocation_id`. `leave()` runs only for frames it entered, in a `finally` around recording. A closing event with no frame is ignored.
  - A stale frame (same `invocationId` opened again) is dropped on the next `InvokingTool`, along with any frame entered after it. Frames entered after a closing frame are left first.
  - Frames are cleared when the scoped `Surface` instance changes.
  - A recording failure is `report()`ed and swallowed.
- `src/Domains/Tool/ToolServiceProvider.php`: binds `AgentToolCalls` as a singleton and registers the three listeners.
- `src/Domains/VirtualAgent/Events/VirtualAgentRanActionEvent.php`, `src/Domains/ConcreteAgent/Events/ConcreteAgentRanActionEvent.php`: implement Keen's `Auditable`.
  - Virtual: the subject is the agent; the context holds `invocation_id`, `provider` and `model`.
  - Concrete: no subject; the context holds `agent` and `invocation_id`.
  - Both add flat `prompt_tokens` and `completion_tokens`, plus `cache_read_tokens` and `reasoning_tokens` only when reported (D-011).
- `src/Domains/VirtualAgent/Actions/RunVirtualAgentAction.php`, `src/Domains/ConcreteAgent/Actions/RunConcreteAgentAction.php`: the `Ran` dispatch is wrapped. A failure is `report()`ed and the response is still returned (D-009).
- `src/CortexServiceProvider.php`: `registerAuditLabels()` registers `AuditHooks::label()` for:
  - `ToolDescriptionModel` by `tool`, `McpInstructionModel` by `server`, `ConcreteAgentOverrideModel` by `agent` and `RedirectDomainModel` by `domain`.
  - Each version model (`ToolDescriptionVersionModel`, `McpInstructionVersionModel`, `ConcreteAgentOverrideVersionModel`, `VirtualAgentVersionModel`) as `"{parent label} v{version}"`, or null (Keen's default naming) once the parent is gone.
- Fixtures: `tests/Fixtures/CountingAcmeTool.php` (counts constructions), `tests/Fixtures/ThrowingAuditTrail.php` (`available()` throws, so every Keen write fails).
- Tests: `tests/Feature/AgentToolCallsTest.php` (21 tests; criteria 13, 14, 15, 18 and D-009/D-010), `tests/Feature/AgentRunAuditTest.php` (10 tests; criteria 16, 18 and D-009/D-011), `tests/Feature/AuditLabelsTest.php` (8 tests; criterion 17).

### Tests

- The three new test files: 39 passed.
- `composer analyse`: passed (0 errors). `composer lint:check`: passed. `composer test:types`: 100%.
- `composer test:unit`: 887 of 889 passed. Two failures:
  - `OpenApiTest` "matches a fresh export of the workbench": left for group 4 (D-013).
  - `EventsTest` "gives every action exactly one start and one finish event": the test counts the action files, and `RecordAgentToolCallAction` makes 40. The fix is one line in `tests/Feature/EventsTest.php` (`toHaveCount(39)` → `toHaveCount(40)`). That file is outside this group's list, and the edit was refused in this session, so it is not made.

### Deviations and readings

- Criterion 13(c) says the exception "propagates" when `RecordAgentToolCallAction` or Keen throws on the closing event. D-009 (spec review, final) says audit write failures are reported and swallowed so the tool call completes. I followed D-009: the surface is restored, the exception is `report()`ed and does not propagate. The tests assert it is reported.
- D-009 for runs is tested with Keen's entries table dropped (the "missing table" case), not with `ThrowingAuditTrail`. Keen asks the trail's `available()` on the run's starting event too. A throwing trail would make the run fail before it starts, outside the wrapped `Ran` dispatch. `ThrowingAuditTrail` covers the tool-call case, where the whole recording is wrapped.
- The `VirtualAgentVersionModel` label goes beyond the four models criterion 17 names, following its "each version model" wording. Its entry's subject is the agent, so the test reads the version's label from the entry context.
- A recorded tool call inside an open database transaction is deferred to commit (`ShouldDispatchAfterCommit`, and Keen's own `afterCommit`). Its entry then carries the surface at commit time, and a write failure surfaces at commit, outside Cortex's `try`. Not covered here.

### Left

- Task 3.5: `EventsTest` needs the count change above. Then `composer test:unit` is green apart from `OpenApiTest` (group 4).

## Group 3

Retry that finishes task 3.5. The salvaged group 3 work above is kept unchanged.

### Files

- `tests/Feature/EventsTest.php` (outside the group's list): "gives every action exactly one start and one finish event" now expects 40 action files instead of 39, because `RecordAgentToolCallAction` was added.

### Tests

- `composer test:unit`: 888 of 889 passed. The one failure is `OpenApiTest` "matches a fresh export of the workbench" (`openapi.json is stale`), left for group 4's task 4.5 (D-013).
- `composer lint:check`: passed. `composer analyse`: passed (0 errors).

### Deviations

- Edited `tests/Feature/EventsTest.php`, which is not in the group's file list. The group adds a new action, so the action count has to change.
- Criterion 13(c) says the exception "propagates". The spec's 2026-12-09 review addendum (D-009) says audit write failures are `report()`ed and swallowed. The code and tests follow the addendum, as recorded in the salvaged section above.

## Group 4 (salvaged)

Config banner, docs, OpenAPI and release gate (criteria 23-28).

### What I found

No index lock and no merge or rebase in progress. The first build agent had finished every file of the group but committed nothing. The uncommitted work was:

- tests
- the config banner
- the docs and local standards
- a new `UPGRADE.md`
- the Scramble change
- the regenerated `openapi.json` and `client/src/schema.d.ts`

I reviewed it against tasks 4.1-4.4 and kept it as it was. Running `composer test:unit` gave 997 of 998 passing. The one failure was `AtriumModuleTest` "was built from the sources as they are now". The Atrium build hashes `../client/src`, so the regenerated `schema.d.ts` made `dist/atrium/build.json` stale.

### Files

- `tests/Feature/DocsTest.php`: new v3 cases. Required phrases in:
  - the README "Suite packages", "Installation" and "Auditing" sections
  - the Boost skill
  - the AGENTS.md "Keystone" section
  - `domains.md` (`Integration`), `mcp-tools.md` and `optional-surfaces.md`
  - the `config/cortex.php` `audit` banner
  - UPGRADE.md: the applications steps, including D-009 and D-012, and the suite-packages table
  - the CHANGELOG `[Unreleased]` section: v3.0.0, `### Breaking`, `### Added` and the UPGRADE.md pointer

  It also checks that removed names are absent. The legacy calls are built with `legacyCall()` so the file does not trip `NoLegacyReferencesTest`.
- `tests/Feature/SuiteConfigTest.php`: `config/cortex.php` keeps exactly its 2.x keys (criterion 23). `ConfigShape::assertFollowsSuitePattern()` still passes against Keystone v3.
- `tests/Feature/OpenApiTest.php`: `info.version` is `3.0.0`, and `/history` is still documented (D-008).
- `config/cortex.php`: rewrote the `audit` banner. It says Keen is always installed, what is recorded and never recorded, and that off means no entries and no history. No new keys.
- `README.md`: a "Suite packages" section, Keen in Installation, and a new "Auditing" section with its "History" subsection. The 33-tool count is updated, and the old history wording is removed.
- `AGENTS.md`: the Keystone section covers Keen, the `Integration` domain, `AgentToolCalls` and the audit labels, and the `CortexServer` bullet has 33 tools. The OpenAPI bullet says `3.0.0`.
- `resources/boost/skills/cortex-development/SKILL.md`: a new section 10, "Suite packages and auditing". The tool count is 33, and the history now comes from Keen.
- `docs/agent/standards/cortex/domains.md`: adds the `Integration` domain and updates the `Tool` domain. `ListCortexHistoryTool` and `loadHistoryRoutes()` are removed.
- `docs/agent/standards/cortex/mcp-tools.md` and `optional-surfaces.md`: the history tool and route now come from Keen.
- `UPGRADE.md` (new): "Upgrading to 3.0 from 2.x", with the steps for applications and the table for suite packages.
- `CHANGELOG.md`: the `[Unreleased]` v3.0.0 entry, with `### Breaking`, `### Added` and `### Changed`.
- `workbench/app/Providers/WorkbenchServiceProvider.php`:
  - The Scramble version is `3.0.0`.
  - Keystone and Keen classes are now read by reflection, so the export does not depend on whether they are symlinked path repositories. This fixes the degraded collection schemas that group 1 noted, and the `openapi.json` diff is now only the version and Keen's 404 message.
- `openapi.json` and `client/src/schema.d.ts`: regenerated.
- `dist/atrium/build.json` (outside the group's list): rebuilt with `pnpm -C atrium build`, using the pinned pnpm 10.18.0 through npx because pnpm is not on PATH. Only the source hash changed, and the built JS is identical. `pnpm typecheck` passed.

### Tests

- `composer test` passed, built against the Keystone and Keen v3 worktrees from `composer.local.json` (both symlinked):
  - PHPStan: 0 errors
  - Pint: passed
  - type coverage: 100%
  - Pest: 998 of 998
- `composer test:unit`: 998 of 998 passed.

### Deviations

- Committed `dist/atrium/build.json`, which is not in the group's list. Regenerating the client changes the Atrium module's input hash, and `AtriumModuleTest` fails until the module is rebuilt.

### Left

Nothing for this group.

## Rework round 1

### Fixes

- Blocker (gate): `composer exec ringside check` reported stale or missing generated files. Ran `composer exec ringside sync`, which rewrote `docs/agent/standards.index.yml` and `docs/agent/standards.summary.md` from the installed standards (40 standards from 1 package plus local). Both files are gitignored (`.gitignore` lines 16-17, unchanged since before this job), so the regenerated files stay local and the fix leaves nothing to commit. `ringside check` now passes.

### Tests

- `composer exec ringside check`: passed.
- `composer test:unit`: 998 of 998 passed, 3624 assertions.

## Group 5

Rework: namespace package tools per package (D-014, criterion 34). Stopped at a safe point on one open question (below); tasks 5.1 and 5.2 stay unticked until it is decided.

### Files

- `src/Domains/Integration/Services/PackageIntegrations.php`: package tools are registered as `{key}__{tool}`, with the key from the package and not from the server name. It keeps a map from registered name to package and bare tool name for each registry instance (`registered()`, internal). `skipped()` and the log now name the taken `{key}__{tool}`. `lost(package, bareTool)` is true when the namespaced name was skipped, or when a directly registered tool holds the bare name, because that tool owns the overrides published under it. `overrideName()` (internal) maps a route tool name to the key its override is stored under.
- `src/Domains/Integration/Support/PackageIntegration.php`: docblock only. `tools()`, `description()` and the `{key}.cortex.tools` filter keep using bare names.
- `src/Domains/Tool/Services/ToolRegistry.php`: `get()` wraps a package tool in `RenamedTool`, so agents see `{key}__{tool}`, and serves it the override through `PackageIntegration::description(bare)`. Direct registrations are unchanged.
- `src/Domains/Tool/Support/RenamedTool.php` (new): a decorator that presents a laravel/ai tool under another name.
- `src/Domains/Tool/Services/AgentToolCalls.php`: the owning package comes from `PackageIntegrations::registered()`. The audit `tool` is the registered `{key}__{tool}`.
- `src/Domains/Tool/Http/Requests/ToolDescriptionRequest.php`: `/cortex/tools/{tool}/description*` accepts a registered name, a package tool's bare name, or its `{key}__{tool}`, and stores a package tool's override under the bare name.
- `tests/Fixtures/Alpha/*` (new `alpha` package with `list-things-tool`), `tests/Fixtures/Beta/Mcp/Tools/ListThingsTool.php` (new), `tests/Fixtures/Beta/Mcp/BetaServer.php`, `tests/Fixtures/Beta/BetaServiceProvider.php`.
- `tests/Feature/Integration/NamespacedToolsTest.php` (new), `tests/Feature/Integration/PullPackagesTest.php`, `tests/Feature/Integration/IntegrationOverridesTest.php`, `tests/Feature/AgentToolCallsTest.php`, `tests/Feature/DocsTest.php`.
- `README.md` ("Suite packages": agent-facing names and override keying), `UPGRADE.md` (new application step 4 and a suite-packages row), `CHANGELOG.md` (Breaking entry), `resources/boost/skills/cortex-development/SKILL.md`.

### Tests

- Not run in full, as instructed; the gate runs the suite. Spot checks: `vendor/bin/pest tests/Feature/Integration` (71 passed), and `AgentToolCallsTest`, `DocsTest` and `Http/ToolDescriptionsTest` (233 passed). Pint (`--test`) passed on the changed paths, and PHPStan found 0 errors in `src/Domains/Integration`, `src/Domains/Tool` and the new fixtures.

### Deviations and readings

- Overrides stay keyed by the bare tool name (D-014), so two packages offering the same tool name share the override published under it. Criterion 8's sentence "one package's published description never reaches the other package's tool" now holds only against direct registrations, through `lost()`. The tests and README say so.
- Touched `ToolDescriptionRequest`, inside the group's `src/` scope. Without that change, a package tool's override could not be published over HTTP under its bare name, and one addressed by `{key}__{tool}` would be stored under a key that is never read.

### Left

- Handling a `{key}__{tool}` name longer than 64 characters or containing characters other than letters, digits, `_` and `-` (part of tasks 5.1 and 5.2) is returned as a decision. Such names are registered as they are for now.

## Group 5 (salvaged)

### Found

- No `index.lock`, no merge or rebase in progress, and a clean tree: nothing uncommitted under the group's paths.
- The build agent had already committed its work as `e0c82b4` (the files and notes in "Group 5" above). The commit is consistent: `PackageIntegrations` registers package tools as `{key}__{tool}`, keeps the bare-name map for `{key}.cortex.tools` and overrides, reports skips under the namespaced name, and `lost()` covers skips and direct registrations of the bare name. Tests for two packages sharing `list-things-tool`, bare-name config and overrides, and direct registrations are in `tests/Feature/Integration/NamespacedToolsTest.php`. README, UPGRADE.md and CHANGELOG are updated.
- The agent stopped on one open question and did not tick any task: what to do with a `{key}__{tool}` name over 64 characters or with characters other than letters, digits, `_` and `-`. Criterion 34 and D-014 require registered names to meet that rule but do not say what happens to one that does not.

### Committed

- Only this note. No code changed in the salvage.

### Left

- The open question is returned as a decision. Once it is settled, finish that part of 5.1 (a test) and 5.2 (code and docs), then 5.3 (full `vendor/bin/pest`). 5.1, 5.2 and 5.3 stay unticked.

## Group 5

Finishes group 5 with D-015: a pulled package tool whose `{key}__{tool}` breaks the model tool name rules throws. The D-014 namespacing from `e0c82b4` is kept unchanged.

### Files

- `src/Domains/Integration/Exceptions/InvalidPackageToolNameException.php` (new): a `CortexException` (status 500, a package's fault and not the caller's). `forTool($package, $tool, $name)` names the package, the bare tool, the `{key}__{tool}`, and the rule (at most 64 characters, only letters, digits, `_` and `-`). It also says how to fix it: rename the tool, or leave it out with `{key}.cortex.tools`.
- `src/Domains/Integration/Services/PackageIntegrations.php`: `registerTools()` checks each `{key}__{tool}` against `/\A[A-Za-z0-9_-]{1,64}\z/` and throws before the tool counts as offered. Every registry read throws again until the package fixes the name; nothing is sanitized, registered or skipped. Tools left out by `{key}.cortex.tools`, a disabled package's tools, and directly registered tools are never checked. Docblocks updated.
- `tests/Feature/Integration/NamespacedToolsTest.php`: new "a namespaced name outside the model tool name rules (D-015)" block, using a tool hooked onto `alpha`'s server through `McpHooks::tools()`:
  - a 64-character name is registered
  - a 65-character name throws an `InvalidPackageToolNameException` (a `CortexException`) whose message names `[alpha]`, the tool, the `{key}__{tool}` and the rule
  - a dot, space, slash or accented character throws
  - the exception repeats on every read and nothing is skipped
  - no throw when `alpha.cortex.tools` leaves the tool out or `alpha.cortex.enabled` is false
  - a directly registered `direct.echo` keeps its name
- `tests/Feature/DocsTest.php`: the README "Suite packages" section, UPGRADE.md "Upgrading to 3.0 from 2.x" and the CHANGELOG `### Breaking` section name `InvalidPackageToolNameException`.
- `README.md` ("Suite packages"), `UPGRADE.md` (applications step 4 and a new suite-packages row), `CHANGELOG.md` (the `{key}__{tool}` Breaking entry) and `resources/boost/skills/cortex-development/SKILL.md`: document the rule and the exception.

### Tests

- Did not run the full suite, as instructed; the gate runs it. Spot checks with the worktree's Pest and `phpunit.xml.dist`:
  - `tests/Feature/Integration/NamespacedToolsTest.php`: 23 passed.
  - `tests/Feature/DocsTest.php`, `tests/Feature/Integration` and `tests/ArchTest.php`: 303 passed.
- Pint (`--test`) passed on the changed PHP files. PHPStan found 0 errors in `src/Domains/Integration`.

### Deviations and readings

- The check runs when the tool registry pulls (on every read), as D-015 says ("when the tool is pulled"). `PackageIntegration::description()` asks `lost()`, which reads the registry. So for a package with a badly named tool, the `McpHooks` description callback throws too, and so does the package's own MCP server listing. That is the fail-loud behaviour chosen in D-015. The callbacks still never throw for an unknown package (criterion 11).
- The exception answers 500 rather than the default 409, like `UnexpectedResultException`: the request did nothing wrong.

## Group 5 (retry)

### Found

- Clean tree. Tasks 5.1 to 5.3 were already done and ticked in `8df2415` (D-014 namespacing from `e0c82b4`, D-015 `InvalidPackageToolNameException`). Nothing was left to build.

### Files

- This note only. No code changed.

### Tests

- Spot checks, not the full suite (the gate runs it): `tests/Feature/Integration` 81 passed (340 assertions), and Pint `--test` passed on `src/` and `tests/`.

### Deviations and readings

- None beyond those in the "Group 5" section above.

## Rework round 1

### Fixed

- Blocker (gate): `openapi.json` was stale. The workbench's Keen tools are now namespaced (D-014), so the tool enum reads `keen__list-audit-entries-tool`, `keen__show-audit-entry-tool`, `keen__record-audit-event-tool` and `keen__list-audited-packages-tool`. Ran `composer client:generate`, which re-exported `openapi.json` and regenerated `client/src/schema.d.ts` (typecheck passed).
- Follow-on: the Atrium build hashes `client/src`, so the new client made `dist/atrium` stale (`AtriumModuleTest` "was built from the sources as they are now"). Rebuilt it with `npm --prefix atrium run build` (`pnpm` is not installed here; the script is the same `vite build`). Only `dist/atrium/build.json`'s source hash changed; the bundles came out the same.

### Files

- `openapi.json`, `client/src/schema.d.ts`, `dist/atrium/build.json`, this note.

### Tests

- `composer test:unit`: 1036 passed (3788 assertions).
