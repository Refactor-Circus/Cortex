Risk: high

## What changed
- Dependencies: `composer.json` requires Keystone `^3.0` and Keen `^3.0` (Keen moves out of `require-dev`), with branch alias `3.0.x-dev`. This is the breaking v3.0.0 release.
- Pulling suite packages: a new `Integration` domain (`PackageIntegrations`, `PackageIntegration`) registers every `PackageRegistry` package's MCP server and tools in Cortex's registries, reading each package's `{key}.cortex.{enabled,server,tags,tools}` config. It installs the `McpHooks` callbacks that serve published instructions and descriptions. `Cortex::packages()` exposes the API. `ToolRegistry::register()` accepts tool instances.
- Namespaced tools (D-014, D-015): pulled tools are registered as `{key}__{tool}`, so same-named tools in two packages no longer collide. A name over 64 characters or with other characters throws a `CortexException`. A new `RenamedTool` wrapper and `InvalidPackageToolNameException` support this.
- Agent tool calls: `AgentToolCalls` listens to laravel/ai tool events, enters and leaves the `cortex` surface per `tool_invocation_id`, and runs the new `RecordAgentToolCallAction`, which writes a Keen audit entry.
- Run auditing: the virtual and concrete agent run events implement Keen's `Auditable`. Audit labels are registered for the override and version models.
- History: `ListCortexHistoryTool` is removed and Keen serves history. Cortex keeps its rule through `Keen::authorizeHistory('cortex', ...)`.
- Docs, tests and generated files: README, UPGRADE, CHANGELOG, Boost skill, AGENTS.md, config banner, openapi and client schema are updated. `KeenInCiTest` is deleted. New fixtures and tests are added, including an arch test against legacy references.

## Why
Before this change each suite package had to call `registerCortex()` to reach agents, and history and audit depended on Keystone types that Keystone v3 removes. Cortex now pulls packages itself through Keystone's generic hooks and audits through Keen, which it requires.

Decisions that shaped it:
- D-001, D-002: pull is on by default, switched off per package with `{key}.cortex.enabled`.
- D-003: only tools in `ToolRegistry` get the surface and an audit entry.
- D-004: hook-added tools (such as Keen's history tool) are offered, hence instance support.
- D-005: `keen.ignore` controls volume.
- D-006: failed runs are not audited.
- D-007: the new `Integration` domain.
- D-008: `/cortex/history` stays in openapi.
- D-009 to D-012: audit write failures are reported and swallowed, surface frames are tracked by id, flat token-usage keys, no migration of old history.
- D-013: group 1 was accepted with three tests failing until later groups landed.
- D-014, D-015: namespaced pull names, and fail loud on an invalid name.

## Look at
- `src/Domains/Tool/Services/AgentToolCalls.php:72`: surface frame bookkeeping (`invoking`, `close`, `dropStale`). A mistake leaves `cortex` entered for the rest of the request, or gives a nested call the wrong surface.
- `src/Domains/Integration/Services/PackageIntegrations.php:108`: `add()` idempotency, late registration into already-resolved registries, `{key}__{tool}` naming and collision handling with `skipped()`.
- `src/CortexServiceProvider.php:142`: `boot()` wiring for `Keen::authorizeHistory`, the audit labels and the removed history routes.
- `src/Domains/Tool/Services/ToolRegistry.php`: instance registration, the McpTool wrap, and re-reading hook-added tools on access.
- `composer.json`: the new hard dependency on Keen and the Keystone 3 requirement.

## Tested
- Criteria 1-3 (dependencies, no legacy references, no class_exists skips): `ComposerTest`, `Arch/NoLegacyReferencesTest`, `ArchTest`.
- Criteria 4-10 (pulling, config, collisions, late registration, hooks, instances): `Integration/PullPackagesTest`, `ToolRegistryTest`, with the Acme, Beta and Hooked fixtures.
- Criteria 11-12 (instruction and description overrides): `Integration/IntegrationOverridesTest`, `ToolBaseTest`.
- Criteria 13-15 and 18 (surface, denial, tool-call audit, off switch): `AgentToolCallsTest`.
- Criteria 16 and 18 (run audit): `AgentRunAuditTest`.
- Criterion 17 (labels): `AuditLabelsTest`.
- Criteria 19-21 (history): `HistoryTest`, `CortexAbilitiesTest`, `SuiteConfigTest`.
- Criterion 22 (public API): `Integration/PackageIntegrationTest`.
- Criteria 23-24 and 26-27 (docs): `DocsTest`.
- Criterion 25: `OpenApiTest`.
- Criterion 34 (namespaced tools): `Integration/NamespacedToolsTest`.
- Criterion 28: the round 2 gate passed (`composer test`: PHPStan, Pint, 100% type coverage, Pest 1036 passed; `ringside check` passed).

## Risks
- Public API break: new hard dependency on Keen, `ListCortexHistoryTool` removed, Keystone 3 requirement. That is why the risk is high.
- Agents now see pulled tools as `{key}__{tool}`; anything relying on bare names for pulled tools must change. An invalid name throws when the tool is pulled.
- Packages that never called `registerCortex()` (for example Troupe) are offered to agents on upgrade unless `{key}.cortex.enabled` is false.
- One Keen entry per agent tool call adds many rows in long agent loops. Control it with `keen.ignore` or `cortex.audit.enabled`.
- Applications must run Keen's migrations first. Write failures are reported and swallowed (D-009), so a missing table silently loses audit entries.
- If laravel/ai never fires a closing event, the surface stays `cortex` until the request ends. The stale frame is dropped only on the next `InvokingTool`.
- CI is red until Keystone 3.0.0 and Keen 3.0.0 are tagged. The local build used path repositories.
- History criteria 19-21 rely on Keen v3 names (`cortex.history.index`, `Keen::authorizeHistory`) that were not final in the spec; recheck them against Keen's release.
- Standards departures are recorded in `docs/agent/standards-feedback.md` (Keen in `require`, no `class_exists()` guards).
- No review findings are left (nits: 0). Packages this breaks: none of Impex, PennantPlus, Polycart, Roster, Showroom or Troupe is broken by this diff; they migrate separately.
