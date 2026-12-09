Risk: high

## What changed
- Dependencies: `composer.json` now requires Keystone `^3.0` and Keen `^3.0` (Keen moves out of `require-dev`), with branch alias `3.0.x-dev`. Cortex is a breaking v3.0.0 release.
- Pulling suite packages: a new `Integration` domain (`PackageIntegrations`, `PackageIntegration`) registers every `PackageRegistry` package's MCP server and tools with Cortex's registries. This uses the per-package `{key}.cortex.{enabled,server,tags,tools}` config. It also installs the `McpHooks` callbacks that serve published instructions and descriptions. `ToolRegistry::register()` now accepts tool instances. `Cortex::packages()` exposes the API.
- Agent tool calls: `AgentToolCalls` listens to laravel/ai tool events, enters and leaves the `cortex` surface per `tool_invocation_id`, and runs the new `RecordAgentToolCallAction`, which writes a Keen audit entry.
- Run auditing: the virtual and concrete agent run events implement Keen's `Auditable`. Audit labels are registered for the override and version models.
- History: `ListCortexHistoryTool` is removed and Keen serves history. Cortex keeps its rule through `Keen::authorizeHistory('cortex', ...)`.
- Docs, tests and generated files: README, UPGRADE, CHANGELOG, Boost skill, AGENTS.md, config banner, openapi and client schema are updated. `KeenInCiTest` is deleted. New fixtures and tests are added, including an arch test against legacy references.

## Why
Spec "Cortex v3". Before this change, each suite package had to call `registerCortex()` to reach agents, and history and audit depended on Keystone types that Keystone v3 removes. Cortex now pulls packages itself through Keystone's generic hooks and audits through Keen, which it requires.

Decisions that shaped it:
- D-001 and D-002: pull is on by default, switched off per package with `{key}.cortex.enabled`.
- D-003: only tools in `ToolRegistry` get the surface and an audit entry.
- D-004: hook-added tools (such as Keen's history tool) are offered, hence instance support.
- D-005: `keen.ignore` controls volume.
- D-006: failed runs are not audited.
- D-007: the new `Integration` domain.
- D-008: `/cortex/history` stays in openapi.
- D-009: audit write failures are reported and swallowed.
- D-010: surface frames are tracked by id.
- D-011: flat token-usage keys.
- D-012: no migration of old history.
- D-013: group 1 was accepted with three tests failing until later groups landed.

## Look at
- `src/Domains/Tool/Services/AgentToolCalls.php:73`: the surface frame bookkeeping (`invoking`, `close`, `dropStale`). A mistake leaves `cortex` entered for the rest of the request, or leaves a nested call's surface wrong.
- `src/Domains/Integration/Services/PackageIntegrations.php:81`: `add()` idempotency, late registration into already-resolved registries, and name-collision handling with `skipped()`.
- `src/CortexServiceProvider.php:142`: `boot()` wiring for `Keen::authorizeHistory`, the audit labels and the removed history routes.
- `src/Domains/Tool/Services/ToolRegistry.php`: instance registration, the McpTool wrap, and re-reading hook-added tools on access.
- `composer.json`: the new hard dependency on Keen and the Keystone 3 requirement.

## Tested
- Criteria 1-3 (dependencies, no legacy references, no class_exists skips): `ComposerTest`, `Arch/NoLegacyReferencesTest`, `ArchTest`.
- Criteria 4-10 (pulling, config, collisions, late registration, hooks, instances): `Integration/PullPackagesTest`, `ToolRegistryTest`, with the Acme, Beta and Hooked fixtures.
- Criteria 11-12 (instruction and description overrides): `Integration/IntegrationOverridesTest`.
- Criteria 13-15 and 18 (surface, denial, tool-call audit, off switch): `AgentToolCallsTest`.
- Criteria 16 and 18 (run audit): `AgentRunAuditTest`.
- Criterion 17 (labels): `AuditLabelsTest`.
- Criteria 19-21 (history): `HistoryTest`, `CortexAbilitiesTest`, `SuiteConfigTest`.
- Criterion 22 (public API): `Integration/PackageIntegrationTest`.
- Criteria 23-24 and 26-27 (docs): `DocsTest`.
- Criterion 25: `OpenApiTest`.
- Criterion 28: the round 2 gate passed (`composer test` with PHPStan, Pint, 100% type coverage and Pest 998 passed; `ringside check` passed).

## Risks
- The change breaks the public API: new hard dependency on Keen, `ListCortexHistoryTool` removed, and a Keystone 3 requirement. That is why the risk is high.
- Packages that never called `registerCortex()` (for example Troupe) are offered to agents on upgrade unless `{key}.cortex.enabled` is false.
- Cortex now writes one Keen entry per agent tool call, which can add many rows. Control it with `keen.ignore` or `cortex.audit.enabled`.
- Applications must run Keen's migrations first. Write failures are reported and swallowed (D-009), so a missing table silently loses audit entries.
- If laravel/ai never fires a closing event, the surface stays `cortex` until the request ends. The stale frame is only dropped on the next `InvokingTool`.
- CI is red until Keystone 3.0.0 and Keen 3.0.0 are tagged. The local build used path repositories.
- History criteria 19-21 rely on Keen v3 names (`cortex.history.index`, `Keen::authorizeHistory`) that were not final in the spec, so recheck them against Keen's release.
- Standards departures are recorded in `docs/agent/standards-feedback.md` (Keen in `require`, no `class_exists()` guards).
- No review findings are left (nits: 0). The packages this breaks: none.
