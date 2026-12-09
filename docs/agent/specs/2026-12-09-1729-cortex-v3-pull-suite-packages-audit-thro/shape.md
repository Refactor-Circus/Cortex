# Cortex v3: pull suite packages, audit through Keen — Shaping Notes

Ticket: [Refactor-Circus/Cortex#23](https://github.com/Refactor-Circus/Cortex/issues/23)

## Scope

A breaking major release, **v3.0.0**, that follows Keystone v3 (Refactor-Circus/Keystone#20, spec `2026-12-09-1718-keystone-v3-keep-only-generic-helpers`) and Keen v3.

- **Into Cortex, from Keystone** (user decision 3): what `Keystone\Cortex\CortexIntegration` did from inside every package now runs from Cortex's own provider. Cortex *pulls*: it walks `PackageRegistry::each()` and, for every package with an MCP server whose `cortex.enabled` is on, registers the server in `McpServerRegistry` and its tools in `ToolRegistry`, serves published instructions and tool descriptions through Keystone's `McpHooks::instructions()` / `description()`, and enters the `cortex` surface around agent tool calls (Keystone's MCP requests now run as `Surface::entered() ?? 'mcp'`). No package requires Cortex or calls `registerCortex()`.
- **Keen support** (user decision 4): `refactor-circus/keen ^3.0` moves from `require-dev` to `require`. Cortex audits its own agent runs and agent tool calls through Keen's audit API (`RefactorCircus\Keen\Audit\Contracts\Auditable` events, `RefactorCircus\Keen\Audit\AuditHooks` labels). Cortex's history (`/cortex/history` and its MCP history tool) is served by Keen like every package's; the history rule moves from `Package::authorizeHistory()` to `Keen::authorizeHistory('cortex', fn)`. Keen never requires Cortex (decision 6).
- **Docs and release**: `UPGRADE.md` (consumer mapping: drop `registerCortex()`, rewrite `tests/Cortex/CortexTest.php`, config keys), CHANGELOG `[Unreleased]` for v3.0.0, README, Boost skill, AGENTS.md, local `domains.md` standard.

Out: Keystone v3 and Keen v3 themselves, migrating consumers (they stay on Keystone `^2.1` / Cortex `^2.1`), tagging.

## Decisions

Binding (user, 2026-12-09, shared brief):

- D1. Audit and history move to Keen; Keen serves every registered package's history itself (route `{prefix}/history` per package, history MCP tool on each package server through `McpHooks::tools()`).
- D3. `CortexIntegration` moves to Cortex; Cortex pulls from `PackageRegistry` while `{key}.cortex.enabled` is on; no package has to require Cortex.
- D4. Cortex requires Keen and audits its own agent runs and tool invocations; Cortex's history is served by Keen.
- D5. Release order: Keystone 3.0 → Keen 3.0 → Cortex 3.0. Until tagged, Cortex's job builds against the Keystone and Keen job worktrees through a hand-written, gitignored `composer.local.json` (path repositories with a `3.0.x-dev` version), as Spotlight did.
- D6. `architecture/dependencies` is being rewritten: require the sibling packages you integrate with, turn unwanted parts off in config, no `class_exists()`/`active()` guards for suite packages. Cited for requiring Keen and for dropping the `class_exists()` checks.
- Keen v3 fixed names: `RefactorCircus\Keen\Audit\AuditHooks`, `Audit\Contracts\Auditable`, `Audit\Contracts\AuditTrail`, `Keen\Contracts\UnauditedActionEvent`; `Keen::authorizeHistory('cortex', fn)`.

Taken while shaping (unattended; open for spec review, see spec "Risks and open questions"):

- S1. **Where the per-package switch lives**: each package's own config (`{key}.cortex.{enabled,server,tools,tags}`, read with `Package::flag()`/`configKey()`), exactly the keys packages already ship; absent means on. Not a `cortex.packages.{key}` map in Cortex's config.
- S2. **New `Integration` domain** (`src/Domains/Integration/`) holds the pull: `Support\PackageIntegration` (per package; the old `CortexIntegration` surface minus `class_exists()`), `Services\PackageIntegrations` (exposed as `Cortex::packages()`), and `IntegrationServiceProvider` wiring `PackageRegistry::each()` and the two `McpHooks`. Agent-call recording (surface + audit) lives in the `Tool` domain.
- S3. **Which agent tool calls count**: calls to a tool registered in Cortex's `ToolRegistry` (package tools, configured tools, runtime registrations). Only those enter `cortex` and are audited; other laravel/ai tool calls in the application are left alone.
- S4. **Tools other packages hook onto a server** (`McpHooks::toolsFor($package)`, e.g. Keen's history tool) are offered to agents too, as `CortexIntegration::allTools()` offered the history tool while the package audited. `ToolRegistry::register()` accepts a tool instance for them.
- S5. **Cortex's own package**: its server stays registered as `cortex` and its instructions/descriptions stay overridable, but none of its management tools are offered to agents (unchanged).
- S6. **Audit content**: run and tool-call entries never store prompt input, responses or tool argument values; tool calls store argument *keys* only.
- S7. **Tool-call volume**: no new config key; hosts drop tool-call entries with Keen's `keen.ignore` (event class) or all of Cortex's with `cortex.audit.enabled`.

## Context

- No product docs in `docs/agent/product/` constrain this.
- Keystone v3 spec defines the hooks used here: `McpHooks` (tools / instructions / description, `toolsFor` / `instructionsFor` / `descriptionFor`), `Package::tools()`, `routePrefix()`, `routeMiddleware()`, `PackageRegistry::each()`, `Surface::entered()`, `Mcp\Requests\Request::persist()` running as `entered() ?? 'mcp'`, `Testing\McpTools::call()` accepting a tool instance, `ConfigShape::SECTIONS` without `audit`/`cortex`.
- The Keen v3 spec is written in parallel; this spec relies only on the fixed names above plus "Keen adds `{prefix}/history` (route `{key}.history.index`) and a history tool to every package that audits, and reads `{key}.audit.enabled`".
- Consumers calling `registerCortex()` today: Foundry, Guardian, Impex, Keen, PennantPlus, Polycart, RingMaster, Roster, Showroom. `tests/Cortex/CortexTest.php` in Impex, PennantPlus, Polycart, Roster, Showroom; `tests/Feature/Mcp/WithoutCortexTest.php` in PennantPlus. Troupe has a server but no `registerCortex()`; under the pull it is registered unless it turns `troupe.cortex.enabled` off. Atrium and Spotlight have no server.
- Keystone's `CortexIntegration` still carries a `McpServer` → `ConcreteServer` domain fallback for pre-rename Cortex releases; inside Cortex it is unnecessary.

## Standards

- architecture/dependencies — requiring Keen and dropping the `class_exists()` guards depart from the current text, per the rewrite (D6).
- architecture/domain-modules + local cortex/domains — new `Integration` domain and its provider in `DomainServiceProvider::$providers`; the local list of domains and top-level classes changes.
- architecture/service-providers — `CortexServiceProvider` loses `loadHistoryRoutes()` and `authorizeHistory()`; hooks registered from `boot()`.
- architecture/container-bindings — `PackageIntegrations` singleton (code state), registries stay singletons.
- architecture/configuration — per-package keys read with cast + default; the `audit` banner changes.
- architecture/public-api — major release; `Cortex::packages()` and the widened `ToolRegistry::register()` are new public API; removals listed in UPGRADE.
- actions/actions-events + local cortex/actions — `RecordAgentToolCallAction` with its event pair; run events become `Auditable`.
- data/data-objects — `RecordAgentToolCallData`.
- local cortex/mcp-tools — `CortexServer::TOOLS` loses the history tool.
- testing/arch-tests, local testing/test-layers — arch rules for removed Keystone namespaces; fixture package tests.
